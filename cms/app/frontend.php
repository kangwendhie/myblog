<?php
/**
 * MyBlog CMS — router & controller halaman publik.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

function request_route(): string
{
    $path = (string) ($_SERVER['PATH_INFO'] ?? '');
    if ($path === '') {
        $path = current_path();
        $base = base_path();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, 10);
        }
    }
    return trim(rawurldecode($path), '/');
}

function theme_dir(): string
{
    $theme = preg_replace('/[^a-z0-9_\-]/', '', (string) setting('theme', 'default')) ?: 'default';
    $dir = MB_ROOT . '/themes/' . $theme;
    return is_dir($dir) ? $dir : MB_ROOT . '/themes/default';
}

function theme_url(string $file): string
{
    $rel = substr(theme_dir(), strlen(MB_ROOT)) . '/' . ltrim($file, '/');
    return asset($rel);
}

/** Tampilkan template tema di dalam header & footer. */
function render(string $template, array $vars = [], int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $vars['meta'] = array_merge([
        'title'       => '',
        'description' => (string) setting('site_description', ''),
        'image'       => null,
        'type'        => 'website',
        'canonical'   => null,
        'noindex'     => false,
    ], $vars['meta'] ?? []);
    $vars['template'] = $template;
    (static function (string $__dir, array $__vars): void {
        extract($__vars, EXTR_SKIP);
        include $__dir . '/partials/header.php';
        include $__dir . '/templates/' . $template . '.php';
        include $__dir . '/partials/footer.php';
    })(theme_dir(), $vars);
}

function mb_dispatch(): void
{
    $capturing = mb_page_cache_begin();
    mb_route(request_route());
    mb_page_cache_end($capturing, $GLOBALS['MB_PC_META'] ?? []);
}

function mb_route(string $route): void
{
    $seg = $route === '' ? [] : explode('/', $route);

    // Paginasi: .../page/2
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $n = count($seg);
    if ($n >= 2 && $seg[$n - 2] === 'page' && ctype_digit($seg[$n - 1])) {
        $page = max(1, (int) $seg[$n - 1]);
        $seg = array_slice($seg, 0, $n - 2);
    }

    $first = $seg[0] ?? '';
    switch (true) {
        case $first === '':
            page_home($page);
            return;
        case $first === 'category' && count($seg) === 2:
        case $first === 'tag' && count($seg) === 2:
            page_term($first, $seg[1], $page);
            return;
        case $first === 'author' && count($seg) === 2:
            page_author($seg[1], $page);
            return;
        case $first === 'search' && count($seg) === 1:
            page_search($page);
            return;
        case $first === 'feed' && count($seg) === 1:
            page_feed();
            return;
        case $route === 'sitemap.xml':
            page_sitemap();
            return;
        case $route === 'robots.txt':
            page_robots();
            return;
        case count($seg) === 1:
            page_single($first);
            return;
    }
    page_404();
}

function per_page(): int
{
    return max(1, min(50, (int) setting('posts_per_page', 9)));
}

function page_home(int $page): void
{
    $hero = null;
    $exclude = [];
    if ($page === 1 && setting('show_hero', '1') === '1') {
        $hero = q_one(MB_POST_SELECT . " WHERE p.type = 'post' AND p.status = 'published' AND p.published_at <= ?
            ORDER BY p.is_featured DESC, p.published_at DESC LIMIT 1", [now()]);
        if ($hero) {
            $tmp = [$hero];
            attach_categories($tmp);
            $hero = $tmp[0];
            $exclude[] = (int) $hero['id'];
        }
    }
    $total = (int) get_posts(['limit' => 0, 'exclude' => $exclude])['total'];
    $pg = paginate($total, per_page(), $page);
    if ($page > $pg['pages']) {
        page_404(); // halaman di luar jangkauan (juga mencegah cache tak terbatas)
        return;
    }
    $posts = get_posts(['limit' => $pg['limit'], 'offset' => $pg['offset'], 'exclude' => $exclude])['items'];

    $tagline = (string) setting('site_tagline', '');
    render('home', [
        'hero'  => $hero,
        'posts' => $posts,
        'pg'    => $pg,
        'pageBase' => '',
        'popular' => $page === 1 ? get_posts(['limit' => 4, 'order' => 'popular', 'exclude' => $exclude])['items'] : [],
        'meta'  => [
            'title'     => $page > 1 ? 'Halaman ' . $page : '',
            'canonical' => abs_url($page > 1 ? route_url('page/' . $page) : route_url('')),
            'description' => (string) setting('site_description', $tagline),
        ],
    ]);
}

function page_term(string $type, string $slug, int $page): void
{
    $term = get_term_by_slug($type === 'category' ? 'category' : 'tag', $slug);
    if (!$term) {
        page_404();
        return;
    }
    $key = $type === 'category' ? 'category' : 'tag';
    $total = get_posts([$key => $term['id'], 'limit' => 0])['total'];
    $pg = paginate($total, per_page(), $page);
    if ($page > $pg['pages']) {
        page_404(); // halaman di luar jangkauan (juga mencegah cache tak terbatas)
        return;
    }
    $posts = get_posts([$key => $term['id'], 'limit' => $pg['limit'], 'offset' => $pg['offset']])['items'];
    render('archive', [
        'kicker'  => $type === 'category' ? 'Kategori' : 'Tag',
        'heading' => $type === 'category' ? $term['name'] : '#' . $term['name'],
        'intro'   => (string) $term['description'],
        'posts'   => $posts,
        'pg'      => $pg,
        'pageBase'=> $type . '/' . $term['slug'],
        'meta'    => [
            'title'       => $term['name'],
            'description' => $term['description'] ?: ($type === 'category' ? 'Kategori ' : 'Tag ') . $term['name'],
            'canonical'   => abs_url(route_url($type . '/' . $term['slug'])),
        ],
    ]);
}

function page_author(string $username, int $page): void
{
    $author = q_one('SELECT id, username, display_name, bio, email, website FROM {users} WHERE username = ?', [$username]);
    if (!$author) {
        page_404();
        return;
    }
    $total = get_posts(['author' => $author['id'], 'limit' => 0])['total'];
    $pg = paginate($total, per_page(), $page);
    if ($page > $pg['pages']) {
        page_404(); // halaman di luar jangkauan (juga mencegah cache tak terbatas)
        return;
    }
    $posts = get_posts(['author' => $author['id'], 'limit' => $pg['limit'], 'offset' => $pg['offset']])['items'];
    render('archive', [
        'kicker'  => 'Penulis',
        'heading' => $author['display_name'],
        'intro'   => (string) $author['bio'],
        'author'  => $author,
        'posts'   => $posts,
        'pg'      => $pg,
        'pageBase'=> 'author/' . rawurlencode($author['username']),
        'meta'    => ['title' => $author['display_name'], 'description' => (string) ($author['bio'] ?: 'Tulisan oleh ' . $author['display_name'])],
    ]);
}

function page_search(int $page): void
{
    $term = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
    $posts = [];
    $pg = paginate(0, per_page(), 1);
    if ($term !== '') {
        $total = get_posts(['search' => $term, 'limit' => 0])['total'];
        $pg = paginate($total, per_page(), $page);
        $posts = get_posts(['search' => $term, 'limit' => $pg['limit'], 'offset' => $pg['offset']])['items'];
    }
    render('search', [
        'q'     => $term,
        'posts' => $posts,
        'pg'    => $pg,
        'pageBase' => 'search',
        'pageQuery' => $term !== '' ? '?q=' . rawurlencode($term) : '',
        'meta'  => ['title' => $term !== '' ? 'Hasil pencarian: ' . $term : 'Cari', 'noindex' => true],
    ]);
}

function page_single(string $slug): void
{
    $post = get_public_post_by_slug($slug);
    if (!$post) {
        // Pratinjau draf untuk pengguna yang login.
        $user = current_user();
        if ($user && isset($_GET['preview'])) {
            $post = q_one(MB_POST_SELECT . ' WHERE p.slug = ?', [$slug]);
            if ($post && !can_edit_post($post, $user)) {
                $post = null;
            }
        }
        if (!$post) {
            page_404();
            return;
        }
    }

    if (is_post() && ($_POST['action'] ?? '') === 'comment') {
        handle_comment_submit($post);
        return;
    }

    // Hitung kunjungan (sekali per hari per pengunjung; juga saat dari cache).
    if ($post['status'] === 'published' && !is_scheduled($post)) {
        mb_count_view((int) $post['id']);
        $GLOBALS['MB_PC_META'] = ['post_id' => (int) $post['id']];
    }

    $isPage = $post['type'] === 'page';
    $categories = $isPage ? [] : post_terms((int) $post['id'], 'category');
    $tags = $isPage ? [] : post_terms((int) $post['id'], 'tag');

    $related = [];
    if (!$isPage) {
        if ($categories) {
            $related = get_posts(['category' => $categories[0]['id'], 'exclude' => [(int) $post['id']], 'limit' => 3])['items'];
        }
        if (count($related) < 3) {
            $more = get_posts(['exclude' => array_merge([(int) $post['id']], array_column($related, 'id')), 'limit' => 3 - count($related)])['items'];
            $related = array_merge($related, $more);
        }
    }
    $prev = $next = null;
    if (!$isPage) {
        $prev = q_one("SELECT title, slug FROM {posts} WHERE type='post' AND status='published' AND published_at <= ? AND published_at < ? ORDER BY published_at DESC LIMIT 1", [now(), $post['published_at']]);
        $next = q_one("SELECT title, slug FROM {posts} WHERE type='post' AND status='published' AND published_at <= ? AND published_at > ? ORDER BY published_at ASC LIMIT 1", [now(), $post['published_at']]);
    }

    $commentsOpen = (int) $post['allow_comments'] === 1 && setting('comments_enabled', '1') === '1';

    render($isPage ? 'page' : 'single', [
        'post'       => $post,
        'categories' => $categories,
        'tags'       => $tags,
        'related'    => $related,
        'prev'       => $prev,
        'next'       => $next,
        'comments'   => get_comment_tree((int) $post['id']),
        'commentCount' => approved_comment_count((int) $post['id']),
        'commentsOpen' => $commentsOpen,
        'commentTs'  => comment_form_token(),
        'meta'       => [
            'title'       => $post['meta_title'] ?: $post['title'],
            'description' => $post['meta_description'] ?: post_excerpt($post, 155),
            'image'       => post_image($post, 'full') ? abs_url((string) post_image($post, 'full')) : null,
            'type'        => $isPage ? 'website' : 'article',
            'canonical'   => abs_url(post_url($post)),
            'noindex'     => $post['status'] !== 'published',
            'published'   => $post['published_at'],
            'modified'    => $post['updated_at'],
        ],
    ]);
}

/* ------------------------------------------------------------------
 * Komentar
 * ---------------------------------------------------------------- */

function comment_form_token(): string
{
    $ts = (string) time();
    return $ts . '.' . substr(hash_hmac('sha256', $ts, (string) mb_config('app_key', 'k')), 0, 20);
}

function comment_token_valid(string $token): bool
{
    [$ts, $sig] = array_pad(explode('.', $token, 2), 2, '');
    if (!ctype_digit($ts) || !hash_equals(substr(hash_hmac('sha256', $ts, (string) mb_config('app_key', 'k')), 0, 20), $sig)) {
        return false;
    }
    $age = time() - (int) $ts;
    return $age >= 3 && $age <= 86400; // bot biasanya mengirim < 3 detik
}

function handle_comment_submit(array $post): void
{
    $back = post_url($post) . '#comments';
    // Pengunjung anonim tidak memiliki sesi (halaman dari cache), jadi
    // perlindungannya memakai token waktu + honeypot + batas per IP.
    if (session_status() === PHP_SESSION_ACTIVE && current_user()) {
        verify_csrf();
    }
    if ((int) $post['allow_comments'] !== 1 || setting('comments_enabled', '1') !== '1') {
        flash('Komentar ditutup untuk tulisan ini.', 'error');
        redirect($back);
    }
    // Honeypot & token waktu.
    if (($_POST['website_hp'] ?? '') !== '' || !comment_token_valid((string) ($_POST['ts'] ?? ''))) {
        flash('Komentar tidak dapat diproses. Silakan coba lagi.', 'error');
        redirect($back);
    }
    $lastByIp = (string) q_val('SELECT MAX(created_at) FROM {comments} WHERE ip = ?', [client_ip()]);
    if (time() - (int) ($_SESSION['last_comment'] ?? 0) < 20
        || ($lastByIp !== '' && time() - (int) strtotime($lastByIp) < 20)) {
        flash('Mohon tunggu sebentar sebelum mengirim komentar lagi.', 'error');
        redirect($back);
    }

    $user = current_user();
    $name = $user ? $user['display_name'] : mb_substr(trim(strip_tags((string) ($_POST['name'] ?? ''))), 0, 120);
    $email = $user ? $user['email'] : trim((string) ($_POST['email'] ?? ''));
    $site = trim((string) ($_POST['url'] ?? ''));
    $content = trim((string) ($_POST['content'] ?? ''));
    $parent = (int) ($_POST['parent_id'] ?? 0);

    $err = null;
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Nama dan email yang valid wajib diisi.';
    } elseif (mb_strlen($content) < 2 || mb_strlen($content) > 5000) {
        $err = 'Komentar harus 2–5000 karakter.';
    }
    if ($site !== '' && !preg_match('#^https?://#i', $site)) {
        $site = '';
    }
    if ($parent && !q_val('SELECT id FROM {comments} WHERE id = ? AND post_id = ?', [$parent, (int) $post['id']])) {
        $parent = 0;
    }
    if ($err) {
        flash($err, 'error');
        mb_ensure_session();
        $_SESSION['comment_old'] = ['name' => $name, 'email' => $email, 'url' => $site, 'content' => $content];
        redirect($back);
    }

    if ($user && user_can('editor', $user)) {
        $status = 'approved';
    } elseif (setting('comments_moderation', '1') !== '1') {
        $status = 'approved';
    } else {
        $prevApproved = q_val("SELECT COUNT(*) FROM {comments} WHERE author_email = ? AND status = 'approved'", [$email]);
        $status = ($prevApproved > 0 || $user) ? 'approved' : 'pending';
    }
    if (preg_match_all('#https?://#i', $content) > 2) {
        $status = 'pending';
    }

    db_insert('comments', [
        'post_id'      => (int) $post['id'],
        'parent_id'    => $parent,
        'user_id'      => $user ? (int) $user['id'] : null,
        'author_name'  => $name,
        'author_email' => $email,
        'author_url'   => $site !== '' ? mb_substr($site, 0, 255) : null,
        'content'      => $content,
        'status'       => $status,
        'ip'           => client_ip(),
        'user_agent'   => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        'created_at'   => now(),
    ]);
    mb_ensure_session();
    $_SESSION['last_comment'] = time();
    $_SESSION['comment_author'] = ['name' => $name, 'email' => $email, 'url' => $site];
    unset($_SESSION['comment_old']);
    if ($status === 'approved') {
        mb_page_cache_purge();
    }
    flash($status === 'approved' ? 'Terima kasih! Komentar Anda telah terbit.' : 'Terima kasih! Komentar Anda menunggu moderasi.');
    redirect($back);
}

/* ------------------------------------------------------------------
 * Feed, sitemap, robots, 404
 * ---------------------------------------------------------------- */

function xml(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function page_feed(): void
{
    $posts = get_posts(['limit' => 20])['items'];
    header('Content-Type: application/rss+xml; charset=utf-8');
    $title = (string) setting('site_title', 'MyBlog');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel>';
    echo '<title>' . xml($title) . '</title><link>' . xml(abs_url(route_url(''))) . '</link>';
    echo '<atom:link href="' . xml(abs_url(route_url('feed'))) . '" rel="self" type="application/rss+xml"/>';
    echo '<description>' . xml((string) setting('site_tagline', '')) . '</description><language>id</language>';
    foreach ($posts as $p) {
        $link = abs_url(post_url($p));
        echo '<item><title>' . xml($p['title']) . '</title><link>' . xml($link) . '</link><guid isPermaLink="true">' . xml($link) . '</guid>';
        echo '<pubDate>' . date(DATE_RSS, (int) strtotime($p['published_at'])) . '</pubDate>';
        echo '<dc:creator xmlns:dc="http://purl.org/dc/elements/1.1/">' . xml((string) $p['author_name']) . '</dc:creator>';
        foreach ($p['categories'] as $c) {
            echo '<category>' . xml($c['name']) . '</category>';
        }
        echo '<description>' . xml(post_excerpt($p, 300)) . '</description>';
        echo '<content:encoded><![CDATA[' . str_replace(']]>', ']]&gt;', (string) $p['content']) . ']]></content:encoded></item>';
    }
    echo '</channel></rss>';
}

function page_sitemap(): void
{
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    echo '<url><loc>' . xml(abs_url(route_url(''))) . '</loc><changefreq>daily</changefreq><priority>1.0</priority></url>';
    $rows = q_all("SELECT slug, updated_at, type FROM {posts} WHERE status = 'published' AND published_at <= ? ORDER BY published_at DESC LIMIT 5000", [now()]);
    foreach ($rows as $r) {
        echo '<url><loc>' . xml(abs_url(route_url($r['slug']))) . '</loc><lastmod>' . date('c', (int) strtotime($r['updated_at'])) . '</lastmod>'
            . '<priority>' . ($r['type'] === 'page' ? '0.6' : '0.8') . '</priority></url>';
    }
    foreach (['category', 'tag'] as $type) {
        foreach (get_terms($type, true) as $t) {
            echo '<url><loc>' . xml(abs_url(term_url($t))) . '</loc><priority>0.4</priority></url>';
        }
    }
    echo '</urlset>';
}

function page_robots(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nDisallow: " . url('admin/') . "\nDisallow: " . url('install/') . "\nDisallow: " . route_url('search') . "\n\n";
    echo 'Sitemap: ' . abs_url(route_url('sitemap.xml')) . "\n";
}

function page_404(): void
{
    try_redirect(request_route());
    render('404', [
        'meta'   => ['title' => 'Halaman tidak ditemukan', 'noindex' => true],
        'latest' => get_posts(['limit' => 3])['items'],
    ], 404);
}

/* ------------------------------------------------------------------
 * Helper tampilan untuk tema
 * ---------------------------------------------------------------- */

function page_link(string $base, int $n, string $query = ''): string
{
    $path = $n > 1 ? trim($base . '/page/' . $n, '/') : $base;
    return route_url($path) . $query;
}

function pagination_html(array $pg, string $base, string $query = ''): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $cur = $pg['page'];
    $html = '<nav class="pagination" aria-label="Navigasi halaman">';
    if ($cur > 1) {
        $html .= '<a class="pg-btn" href="' . e(page_link($base, $cur - 1, $query)) . '" rel="prev">&larr; Sebelumnya</a>';
    }
    $html .= '<div class="pg-nums">';
    $last = 0;
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($i === 1 || $i === $pg['pages'] || abs($i - $cur) <= 1) {
            if ($last && $i - $last > 1) {
                $html .= '<span class="pg-gap">…</span>';
            }
            $html .= $i === $cur
                ? '<span class="pg-num is-current" aria-current="page">' . $i . '</span>'
                : '<a class="pg-num" href="' . e(page_link($base, $i, $query)) . '">' . $i . '</a>';
            $last = $i;
        }
    }
    $html .= '</div>';
    if ($cur < $pg['pages']) {
        $html .= '<a class="pg-btn" href="' . e(page_link($base, $cur + 1, $query)) . '" rel="next">Berikutnya &rarr;</a>';
    }
    return $html . '</nav>';
}

/** Placeholder gradien untuk tulisan tanpa gambar. */
function placeholder_style(array $post): string
{
    $h = color_from((string) $post['title']);
    return 'background:linear-gradient(135deg,hsl(' . $h . ' 70% 60%),hsl(' . (($h + 50) % 360) . ' 75% 45%))';
}

function site_logo_url(): ?string
{
    $id = (int) setting('logo_media_id', 0);
    if (!$id) {
        return null;
    }
    $m = q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
    return $m ? media_url($m) : null;
}

function footer_text(): string
{
    return str_replace('{year}', date('Y'), (string) setting('footer_text', '© {year} ' . setting('site_title', 'MyBlog')));
}
