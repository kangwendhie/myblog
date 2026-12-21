<?php
/**
 * MyBlog CMS — query konten (tulisan, halaman, kategori, tag, komentar).
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

/** Slug yang tidak boleh dipakai tulisan/halaman karena bentrok dengan rute. */
const MB_RESERVED_SLUGS = ['admin', 'install', 'uploads', 'themes', 'app', 'storage', 'category', 'tag',
    'author', 'search', 'feed', 'page', 'sitemap-xml', 'robots-txt', 'index-php', 'wp-admin', 'login'];

const MB_POST_SELECT = 'SELECT p.*, u.display_name AS author_name, u.username AS author_username,
    u.email AS author_email, u.bio AS author_bio, m.path AS img_path, m.thumb AS img_thumb, m.alt AS img_alt
    FROM {posts} p
    LEFT JOIN {users} u ON u.id = p.author_id
    LEFT JOIN {media} m ON m.id = p.featured_media_id';

/**
 * Ambil daftar tulisan/halaman.
 * $args: type, public(bool), status, category, tag, author, search, limit, offset, order, exclude(array), mine(user id)
 * @return array{items: array, total: int}
 */
function get_posts(array $args = []): array
{
    $where = ['p.type = ?'];
    $params = [$args['type'] ?? 'post'];

    if ($args['public'] ?? true) {
        $where[] = "p.status = 'published' AND p.published_at <= ?";
        $params[] = now();
    } elseif (!empty($args['status'])) {
        if ($args['status'] === 'scheduled') {
            $where[] = "p.status = 'published' AND p.published_at > ?";
            $params[] = now();
        } elseif ($args['status'] === 'published') {
            $where[] = "p.status = 'published' AND p.published_at <= ?";
            $params[] = now();
        } else {
            $where[] = 'p.status = ?';
            $params[] = $args['status'];
        }
    } else {
        $where[] = "p.status <> 'trash'";
    }
    foreach (['category', 'tag'] as $tax) {
        if (!empty($args[$tax])) {
            $where[] = 'EXISTS (SELECT 1 FROM {post_terms} pt WHERE pt.post_id = p.id AND pt.term_id = ?)';
            $params[] = (int) $args[$tax];
        }
    }
    if (!empty($args['author'])) {
        $where[] = 'p.author_id = ?';
        $params[] = (int) $args['author'];
    }
    if (!empty($args['search'])) {
        $where[] = '(p.title LIKE ? OR p.content LIKE ? OR p.excerpt LIKE ?)';
        $like = '%' . addcslashes((string) $args['search'], '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    if (!empty($args['exclude'])) {
        $ids = array_map('intval', (array) $args['exclude']);
        $where[] = 'p.id NOT IN (' . implode(',', $ids) . ')';
    }
    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $total = (int) q_val('SELECT COUNT(*) FROM {posts} p' . $whereSql, $params);

    $orders = [
        'newest' => 'p.published_at DESC, p.id DESC',
        'oldest' => 'p.published_at ASC, p.id ASC',
        'title'  => 'p.title ASC',
        'menu'   => 'p.menu_order ASC, p.title ASC',
        'popular'=> 'p.views DESC, p.published_at DESC',
        'updated'=> 'p.updated_at DESC',
        'random' => 'RAND()',
    ];
    $order = $orders[$args['order'] ?? 'newest'] ?? $orders['newest'];
    $limit = (int) ($args['limit'] ?? 10);
    $offset = (int) ($args['offset'] ?? 0);

    $items = q_all(MB_POST_SELECT . $whereSql . " ORDER BY $order LIMIT ? OFFSET ?", array_merge($params, [$limit, $offset]));
    attach_categories($items);
    return ['items' => $items, 'total' => $total];
}

function get_post(int $id): ?array
{
    return q_one(MB_POST_SELECT . ' WHERE p.id = ?', [$id]);
}

function get_public_post_by_slug(string $slug): ?array
{
    return q_one(MB_POST_SELECT . " WHERE p.slug = ? AND p.status = 'published' AND p.published_at <= ?", [$slug, now()]);
}

function is_scheduled(array $post): bool
{
    return $post['status'] === 'published' && strtotime((string) $post['published_at']) > time();
}

function status_label(array $post): array
{
    if (is_scheduled($post)) {
        return ['Terjadwal', 'info'];
    }
    return match ($post['status']) {
        'published' => ['Terbit', 'success'],
        'draft'     => ['Draf', 'muted'],
        'trash'     => ['Sampah', 'danger'],
        default     => [ucfirst((string) $post['status']), 'muted'],
    };
}

/** Tambahkan $post['categories'] ke setiap tulisan (1 query). */
function attach_categories(array &$posts): void
{
    if (!$posts) {
        return;
    }
    $ids = array_map(static fn ($p) => (int) $p['id'], $posts);
    $rows = q_all('SELECT pt.post_id, t.* FROM {post_terms} pt JOIN {terms} t ON t.id = pt.term_id
        WHERE t.type = \'category\' AND pt.post_id IN (' . implode(',', $ids) . ') ORDER BY t.name');
    $map = [];
    foreach ($rows as $r) {
        $map[(int) $r['post_id']][] = $r;
    }
    foreach ($posts as &$p) {
        $p['categories'] = $map[(int) $p['id']] ?? [];
    }
    unset($p);
}

function post_terms(int $postId, string $type): array
{
    return q_all('SELECT t.* FROM {terms} t JOIN {post_terms} pt ON pt.term_id = t.id
        WHERE pt.post_id = ? AND t.type = ? ORDER BY t.name', [$postId, $type]);
}

function set_post_terms(int $postId, array $termIds, string $type): void
{
    q('DELETE pt FROM {post_terms} pt JOIN {terms} t ON t.id = pt.term_id WHERE pt.post_id = ? AND t.type = ?', [$postId, $type]);
    foreach (array_unique(array_map('intval', $termIds)) as $tid) {
        if ($tid > 0) {
            q('INSERT IGNORE INTO {post_terms} (post_id, term_id) VALUES (?, ?)', [$postId, $tid]);
        }
    }
}

/** "php, tutorial, web" -> [id, id, id] (membuat tag baru bila belum ada). */
function tag_ids_from_string(string $csv): array
{
    $ids = [];
    foreach (explode(',', $csv) as $name) {
        $name = trim(strip_tags($name));
        if ($name === '') {
            continue;
        }
        $name = mb_substr($name, 0, 100);
        $slug = slugify($name, 'tag');
        $id = q_val("SELECT id FROM {terms} WHERE type = 'tag' AND slug = ?", [$slug]);
        if (!$id) {
            $id = db_insert('terms', ['type' => 'tag', 'name' => $name, 'slug' => $slug, 'description' => '']);
        }
        $ids[] = (int) $id;
    }
    return $ids;
}

function unique_post_slug(string $slug, int $exceptId = 0): string
{
    $base = slugify($slug, 'tulisan');
    if (in_array($base, MB_RESERVED_SLUGS, true)) {
        $base .= '-1';
    }
    $candidate = $base;
    $n = 2;
    while (q_val('SELECT id FROM {posts} WHERE slug = ? AND id <> ?', [$candidate, $exceptId])) {
        $candidate = $base . '-' . $n++;
    }
    return $candidate;
}

function unique_term_slug(string $slug, string $type, int $exceptId = 0): string
{
    $base = slugify($slug, $type);
    $candidate = $base;
    $n = 2;
    while (q_val('SELECT id FROM {terms} WHERE type = ? AND slug = ? AND id <> ?', [$type, $candidate, $exceptId])) {
        $candidate = $base . '-' . $n++;
    }
    return $candidate;
}

/** Daftar term beserta jumlah tulisan terbit. */
function get_terms(string $type, bool $hideEmpty = false): array
{
    $rows = q_all("SELECT t.*, (SELECT COUNT(*) FROM {post_terms} pt JOIN {posts} p ON p.id = pt.post_id
            WHERE pt.term_id = t.id AND p.status = 'published' AND p.published_at <= ?) AS post_count
        FROM {terms} t WHERE t.type = ? ORDER BY t.name", [now(), $type]);
    if ($hideEmpty) {
        $rows = array_values(array_filter($rows, static fn ($r) => (int) $r['post_count'] > 0));
    }
    return $rows;
}

function get_term_by_slug(string $type, string $slug): ?array
{
    return q_one('SELECT * FROM {terms} WHERE type = ? AND slug = ?', [$type, $slug]);
}

/* ------------------------------------------------------------------
 * Komentar
 * ---------------------------------------------------------------- */

/** Komentar disetujui, tersusun bertingkat (maks 2 level). */
function get_comment_tree(int $postId): array
{
    $rows = q_all("SELECT * FROM {comments} WHERE post_id = ? AND status = 'approved' ORDER BY created_at ASC", [$postId]);
    $byId = [];
    foreach ($rows as $r) {
        $r['children'] = [];
        $byId[(int) $r['id']] = $r;
    }
    $tree = [];
    foreach ($byId as $id => &$c) {
        $pid = (int) $c['parent_id'];
        if ($pid && isset($byId[$pid])) {
            $byId[$pid]['children'][] = &$c;
        } else {
            $tree[] = &$c;
        }
    }
    unset($c);
    return $tree;
}

function approved_comment_count(int $postId): int
{
    return (int) q_val("SELECT COUNT(*) FROM {comments} WHERE post_id = ? AND status = 'approved'", [$postId]);
}

/* ------------------------------------------------------------------
 * Gambar unggulan
 * ---------------------------------------------------------------- */

function post_image(array $post, string $size = 'thumb'): ?string
{
    $full = $post['img_path'] ?? null;
    $path = $size === 'thumb' ? (($post['img_thumb'] ?? '') ?: $full) : $full;
    return $path ? url('uploads/' . $path) : null;
}

function post_excerpt(array $post, int $chars = 160): string
{
    $ex = trim((string) ($post['excerpt'] ?? ''));
    return $ex !== '' ? $ex : str_limit(plain_text((string) $post['content']), $chars);
}

function post_url(array $post): string
{
    return route_url($post['slug']);
}

function term_url(array $term): string
{
    return route_url(($term['type'] === 'category' ? 'category/' : 'tag/') . $term['slug']);
}

function author_url(string $username): string
{
    return route_url('author/' . rawurlencode($username));
}
