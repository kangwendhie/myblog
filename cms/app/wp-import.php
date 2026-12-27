<?php
/**
 * MyBlog CMS — impor dari WordPress (berkas WXR: Alat → Ekspor).
 *
 * Berjalan bertahap (satu langkah beberapa detik) agar tidak terkena batas
 * waktu server; kemajuannya disimpan di storage/import/<id>.json.
 *   tahap "posts"  : tulisan, halaman, kategori, tag, komentar, pengalihan
 *   tahap "images" : unduh gambar (atau ambil dari storage/import/uploads/)
 *   tahap "links"  : ganti alamat gambar & tautan internal di isi tulisan
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_IMPORT_DIR = MB_ROOT . '/storage/import';
const MB_IMPORT_STEP_SECONDS = 6;
const MB_IMPORT_MAX_IMAGE = 25 * 1024 * 1024;

/* ---------------- Membaca WXR ---------------- */

/** Iterasi <item> sebagai SimpleXMLElement tanpa memuat seluruh berkas. */
function wxr_items(string $file, int $skip = 0): Generator
{
    $r = new XMLReader();
    if (!@$r->open($file, null, LIBXML_NONET)) {
        throw new RuntimeException('Berkas XML tidak dapat dibuka.');
    }
    $prev = libxml_use_internal_errors(true);
    libxml_clear_errors();
    try {
        $i = 0;
        $ok = $r->read();
        while ($ok) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->depth === 2 && $r->localName === 'item') {
                if ($i >= $skip) {
                    $x = simplexml_load_string($r->readOuterXml(), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
                    if ($x !== false) {
                        yield $i => $x;
                    }
                }
                $i++;
                $ok = $r->next();
            } else {
                $ok = $r->read();
            }
        }
        foreach (libxml_get_errors() as $err) {
            if ($err->level === LIBXML_ERR_FATAL) {
                throw new RuntimeException('Berkas XML rusak atau terpotong di baris ' . $err->line . ': ' . trim($err->message) . '. Coba ekspor ulang dari WordPress.');
            }
        }
    } finally {
        $r->close();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
    }
}

/** Ringkasan berkas untuk pratinjau; sekaligus memeriksa seluruh XML. */
function wxr_scan(string $file): array
{
    $head = (string) file_get_contents($file, false, null, 0, 8192);
    if (!str_contains($head, '<rss') || !str_contains($head, 'wordpress.org/export/')) {
        throw new RuntimeException('Ini bukan berkas ekspor WordPress (WXR). Di WordPress buka Alat → Ekspor → Semua konten, lalu ekstrak bila hasilnya .zip.');
    }
    $info = ['title' => '', 'url' => '', 'authors' => [], 'categories' => [], 'items' => 0,
        'post' => 0, 'page' => 0, 'attachment' => 0, 'comments' => 0, 'other' => 0];

    // Bagian kepala <channel> (penulis, kategori) sebelum <item> pertama.
    $r = new XMLReader();
    $r->open($file, null, LIBXML_NONET);
    $prev = libxml_use_internal_errors(true);
    $ok = $r->read();
    while ($ok) {
        if ($r->nodeType === XMLReader::ELEMENT && $r->depth === 2) {
            if ($r->localName === 'item') {
                break;
            }
            if ($r->name === 'title') {
                $info['title'] = trim($r->readString());
            } elseif ($r->name === 'wp:base_blog_url' || ($r->name === 'link' && $info['url'] === '')) {
                $info['url'] = rtrim(trim($r->readString()), '/');
            } elseif (in_array($r->name, ['wp:author', 'wp:category'], true)) {
                $x = simplexml_load_string($r->readOuterXml(), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
                $w = $x !== false ? $x->children('wp', true) : null; // elemen tanpa anak non-wp dianggap falsy
                if ($w !== null && $r->name === 'wp:author') {
                    $login = trim((string) $w->author_login);
                    $info['authors'][$login] = ['name' => trim((string) $w->author_display_name) ?: $login, 'email' => trim((string) $w->author_email)];
                } elseif ($w !== null) {
                    $info['categories'][rawurldecode((string) $w->category_nicename)] = rawurldecode((string) $w->category_parent);
                }
            }
            $ok = $r->next();
        } else {
            $ok = $r->read();
        }
    }
    $r->close();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    foreach (wxr_items($file) as $x) {
        $w = $x->children('wp', true);
        $type = (string) $w->post_type;
        $info['items']++;
        $info[in_array($type, ['post', 'page', 'attachment'], true) ? $type : 'other']++;
        if ($type === 'post' || $type === 'page') {
            $info['comments'] += count($w->comment);
        }
    }
    return $info;
}

/* ---------------- Status impor ---------------- */

function import_file(string $id, string $ext): ?string
{
    return preg_match('/^[a-f0-9]{16}$/', $id) ? MB_IMPORT_DIR . '/' . $id . '.' . $ext : null;
}

function import_load(string $id): ?array
{
    $f = import_file($id, 'json');
    $s = $f && is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($s) ? $s : null;
}

function import_save(array $s): void
{
    $f = (string) import_file($s['id'], 'json');
    $json = json_encode($s, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false || @file_put_contents($f . '.tmp', $json) !== strlen($json) || !@rename($f . '.tmp', $f)) {
        throw new RuntimeException('Tidak dapat menyimpan kemajuan impor. Periksa izin folder dan ruang disk.');
    }
}

/** Daftarkan berkas XML baru. Berkas dipindahkan ke storage/import/<id>.xml */
function import_create(string $src, string $name): array
{
    foreach (['xmlreader', 'simplexml'] as $x) {
        if (!extension_loaded($x)) {
            throw new RuntimeException('Ekstensi PHP "' . $x . '" belum aktif.');
        }
    }
    mb_storage_dir(MB_IMPORT_DIR);
    @set_time_limit(0);
    $info = wxr_scan($src);
    if (!$info['post'] && !$info['page']) {
        throw new RuntimeException('Tidak ada tulisan atau halaman di berkas ini.');
    }
    $id = bin2hex(random_bytes(8));
    $dest = (string) import_file($id, 'xml');
    if (!(is_uploaded_file($src) ? move_uploaded_file($src, $dest) : rename($src, $dest))) {
        throw new RuntimeException('Gagal memindahkan berkas ke storage/import.');
    }
    $s = ['id' => $id, 'name' => mb_substr($name, 0, 150), 'created_at' => now(), 'info' => $info, 'phase' => 'ready', 'pos' => 0,
        'opt' => [], 'posts' => [], 'old' => [], 'paths' => [], 'users' => [], 'images' => [], 'att' => [], 'thumbs' => [],
        'stat' => ['posts' => 0, 'pages' => 0, 'comments' => 0, 'skipped' => 0, 'images' => 0, 'failed' => 0, 'redirects' => 0], 'failed' => []];
    import_save($s);
    return $s;
}

function import_delete(string $id): void
{
    foreach (['json', 'xml', 'lock', 'json.tmp'] as $ext) {
        $f = import_file($id, $ext);
        if ($f) {
            @unlink($f);
        }
    }
}

/** @return array<int, array> impor yang belum dihapus */
function import_list(): array
{
    $out = [];
    foreach (glob(MB_IMPORT_DIR . '/*.json') ?: [] as $f) {
        $s = import_load(basename($f, '.json'));
        if ($s) {
            $out[] = $s;
        }
    }
    usort($out, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
    return $out;
}

/** Berkas .xml yang ditaruh manual di storage/import/ (untuk ekspor besar). */
function import_dropped_files(): array
{
    $files = array_filter(glob(MB_IMPORT_DIR . '/*.xml') ?: [], static fn ($f) => is_file($f) && !is_link($f)
        && !import_load(basename($f, '.xml')));
    return array_values(array_map('basename', $files));
}

/* ---------------- Menjalankan langkah ---------------- */

/** Jalankan satu langkah (~6 detik). Mengembalikan status terbaru. */
function import_step(string $id, int $userId): array
{
    $lock = import_load($id) ? fopen((string) import_file($id, 'lock'), 'c') : false;
    if (!$lock) {
        throw new RuntimeException('Impor tidak ditemukan.');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Impor ini sedang berjalan di jendela lain.');
    }
    @set_time_limit(120);
    ignore_user_abort(true);
    $s = import_load($id);
    if ($s === null) {
        throw new RuntimeException('Impor tidak ditemukan.');
    }
    $until = microtime(true) + MB_IMPORT_STEP_SECONDS;
    try {
        match ($s['phase']) {
            'posts'  => import_phase_posts($s, $userId, $until),
            'images' => import_phase_images($s, $userId, $until),
            'links'  => import_phase_links($s, $until),
            default  => null,
        };
    } finally {
        import_save($s); // kemajuan tetap tercatat walau ada galat
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    if ($s['phase'] === 'done') {
        @unlink((string) import_file($id, 'xml')); // berisi email komentator; tidak dibutuhkan lagi
    }
    return $s;
}

/** Ulangi gambar yang gagal (mis. setelah folder uploads lama disalin ke server). */
function import_retry_images(string $id): void
{
    $s = import_load($id);
    if ($s && $s['phase'] === 'done' && $s['stat']['failed']) {
        $s['phase'] = 'images';
        $s['pos'] = $s['stat']['failed'] = 0;
        $s['failed'] = $s['dead'] = [];
        import_save($s);
    }
}

function import_progress(array $s): array
{
    $total = match ($s['phase']) {
        'posts' => (int) $s['info']['items'],
        'images' => count($s['images']),
        'links' => count($s['posts']),
        default => 1,
    };
    return ['phase' => $s['phase'], 'pos' => $s['phase'] === 'done' ? 1 : min((int) $s['pos'], $total), 'total' => $total, 'stat' => $s['stat']];
}

function import_phase_posts(array &$s, int $userId, float $until): void
{
    foreach (wxr_items((string) import_file($s['id'], 'xml'), (int) $s['pos']) as $i => $x) {
        db()->beginTransaction();
        try {
            import_item($s, $x, $userId);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw new RuntimeException('Gagal mengimpor "' . str_limit((string) $x->title, 80) . '": ' . $e->getMessage(), 0, $e);
        }
        $s['pos'] = $i + 1;
        if (microtime(true) > $until) {
            return;
        }
    }
    $s['phase'] = $s['opt']['images'] ? 'images' : 'links';
    $s['pos'] = 0;
}

function import_date(string $d): ?string
{
    return preg_match('/^[1-9]\d{3}-\d\d-\d\d \d\d:\d\d:\d\d$/', $d) && strtotime($d) !== false ? $d : null;
}

function import_item(array &$s, SimpleXMLElement $x, int $userId): void
{
    $w = $x->children('wp', true);
    $type = (string) $w->post_type;
    $wpId = (int) $w->post_id;
    $meta = [];
    foreach ($w->postmeta as $pm) {
        $k = $pm->children('wp', true);
        $meta[(string) $k->meta_key] = (string) $k->meta_value;
    }
    if ($type === 'attachment') {
        $url = trim((string) $w->attachment_url);
        if ($url !== '') {
            $s['att'][$wpId] = import_original_url($url);
            $img = &$s['images'][import_original_url($url)];
            $img ??= ['alt' => '', 'media' => null]; // mungkin sudah tercatat dari isi tulisan
            $img['alt'] = mb_substr(plain_text($meta['_wp_attachment_image_alt'] ?? ''), 0, 190) ?: $img['alt'];
            unset($img);
        }
        return;
    }
    $wpStatus = (string) $w->status;
    if (!in_array($type, ['post', 'page'], true) || in_array($wpStatus, ['trash', 'auto-draft', 'inherit'], true)) {
        return;
    }

    $title = mb_substr(trim(html_entity_decode(strip_tags((string) $x->title), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 255);
    $title = $title !== '' ? $title : MB_UNTITLED;
    $date = import_date((string) $w->post_date) ?? now();
    $oldSlug = rawurldecode((string) $w->post_name);
    $link = trim((string) $x->link);
    $path = normalize_redirect_path($link);

    // Sudah pernah diimpor? Jangan digandakan, dan jangan mengubah suntingan pengguna.
    $dup = q_one('SELECT id, slug FROM {posts} WHERE type = ? AND title = ? AND published_at = ? LIMIT 1', [$type, $title, $date]);
    if ($dup) {
        $s['stat']['skipped']++;
        if ($path !== '') {
            $s['paths'][$path] = (int) $dup['id'];
        }
        return;
    }

    // Tulisan pribadi & berkata sandi menjadi draf agar tidak terbuka untuk umum.
    $public = in_array($wpStatus, ['publish', 'future'], true) && (string) $w->post_password === '';
    $seoTitle = $meta['_yoast_wpseo_title'] ?? $meta['rank_math_title'] ?? '';
    $seoDesc = $meta['_yoast_wpseo_metadesc'] ?? $meta['rank_math_description'] ?? '';
    $content = import_content((string) $x->children('content', true)->encoded);
    $slug = unique_post_slug($oldSlug !== '' ? $oldSlug : $title);
    $pid = db_insert('posts', [
        'type' => $type, 'title' => $title, 'slug' => $slug, 'content' => $content,
        'excerpt' => mb_substr(plain_text((string) $x->children('excerpt', true)->encoded), 0, 1000),
        'status' => $public ? 'published' : 'draft',
        'author_id' => import_author($s, trim((string) $x->children('dc', true)->creator), $userId),
        'meta_title' => str_contains($seoTitle, '%') ? '' : mb_substr(strip_tags($seoTitle), 0, 255),
        'meta_description' => str_contains($seoDesc, '%%') ? '' : mb_substr(strip_tags($seoDesc), 0, 320),
        'allow_comments' => (string) $w->comment_status === 'open' ? 1 : 0,
        'is_featured' => $type === 'post' && (string) $w->is_sticky === '1' ? 1 : 0,
        'menu_order' => (int) $w->menu_order,
        'published_at' => $date, 'created_at' => $date,
        'updated_at' => import_date((string) $w->post_modified) ?? $date,
    ]);
    $s['posts'][] = $pid;
    $s['stat'][$type === 'page' ? 'pages' : 'posts']++;
    if (!empty($meta['_thumbnail_id'])) {
        $s['thumbs'][$pid] = (int) $meta['_thumbnail_id'];
    }
    foreach (import_find_images($content) as $u) {
        $s['images'][$u] ??= ['alt' => '', 'media' => null];
    }

    if ($type === 'post') {
        $terms = ['category' => [], 'tag' => []];
        foreach ($x->category as $c) {
            $t = ['category' => 'category', 'post_tag' => 'tag'][(string) $c['domain']] ?? null;
            if ($t) {
                $terms[$t][] = import_term($s, $t, trim((string) $c), rawurldecode((string) $c['nicename']));
            }
        }
        $terms['category'] = $terms['category'] ?: array_filter([(int) q_val("SELECT id FROM {terms} WHERE type = 'category' ORDER BY id LIMIT 1")]);
        set_post_terms($pid, $terms['category'], 'category');
        set_post_terms($pid, $terms['tag'], 'tag');
    }

    if ($path !== '') {
        $s['paths'][$path] = $pid;
        if ($public && $path !== $slug) {
            save_redirect($path, ['post_id' => $pid]);
            $s['stat']['redirects']++;
        }
    }
    if ($s['opt']['comments']) {
        import_comments($s, $w->comment, $pid);
    }
}

function import_comments(array &$s, SimpleXMLElement $list, int $pid): void
{
    $map = $parents = [];
    foreach ($list as $c) {
        $c = $c->children('wp', true);
        $st = ['1' => 'approved', '0' => 'pending'][(string) $c->comment_approved] ?? null;
        $text = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", (string) $c->comment_content) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($st === null || $text === '' || !in_array((string) $c->comment_type, ['', 'comment'], true)) {
            continue; // spam, sampah, pingback
        }
        $url = trim((string) $c->comment_author_url);
        $email = trim((string) $c->comment_author_email);
        $cid = db_insert('comments', [
            'post_id' => $pid, 'author_name' => mb_substr(trim(strip_tags((string) $c->comment_author)) ?: 'Anonim', 0, 120),
            'author_email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 190) : '',
            'author_url' => preg_match('#^https?://#i', $url) ? mb_substr($url, 0, 255) : null,
            'content' => mb_strcut($text, 0, 60000), 'status' => $st, 'ip' => mb_substr((string) $c->comment_author_IP, 0, 45),
            'created_at' => import_date((string) $c->comment_date) ?? now(),
        ]);
        $map[(int) $c->comment_id] = $cid;
        $parents[$cid] = (int) $c->comment_parent;
        $s['stat']['comments']++;
    }
    foreach ($parents as $cid => $wpParent) {
        if ($wpParent && isset($map[$wpParent])) {
            db_update('comments', ['parent_id' => $map[$wpParent]], $cid);
        }
    }
}

function import_term(array &$s, string $type, string $name, string $nicename): int
{
    $name = mb_substr(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, 120);
    $slug = mb_substr(slugify($nicename !== '' ? $nicename : $name, $type), 0, 140);
    $id = (int) q_val('SELECT id FROM {terms} WHERE type = ? AND slug = ?', [$type, $slug]);
    if (!$id) {
        $id = db_insert('terms', ['type' => $type, 'name' => $name !== '' ? $name : $slug, 'slug' => $slug, 'description' => '']);
    }
    // Kategori bertingkat: /category/induk/anak/ -> /category/anak
    $parts = [];
    for ($p = $nicename; $type === 'category' && !empty($s['info']['categories'][$p]) && count($parts) < 10;) {
        array_unshift($parts, $p = $s['info']['categories'][$p]);
    }
    if ($parts) {
        save_redirect('category/' . implode('/', $parts) . '/' . $nicename, ['term_id' => $id]);
    }
    return $id;
}

/** Penulis: akun Anda, atau akun baru berperan Penulis (sandi acak). */
function import_author(array &$s, string $login, int $userId): int
{
    if (!$s['opt']['authors'] || $login === '') {
        return $userId;
    }
    if (isset($s['users'][$login])) {
        return (int) $s['users'][$login];
    }
    $a = $s['info']['authors'][$login] ?? ['name' => $login, 'email' => ''];
    $email = filter_var($a['email'], FILTER_VALIDATE_EMAIL) ? $a['email'] : '';
    $user = mb_substr(preg_replace('/[^a-z0-9._\-]/', '', strtolower($login)) ?: 'penulis', 0, 50);
    $id = (int) q_val('SELECT id FROM {users} WHERE email = ? OR username = ? LIMIT 1', [$email !== '' ? $email : '-', $user]);
    if (!$id) {
        $id = db_insert('users', [
            'username' => $user, 'email' => $email !== '' ? $email : $user . '@impor.invalid',
            'password' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            'display_name' => mb_substr(strip_tags($a['name']), 0, 120), 'role' => 'author', 'created_at' => now(),
        ]);
    }
    return $s['users'][$login] = $id;
}

/* ---------------- Isi tulisan ---------------- */

/** Ubah isi WordPress (blok Gutenberg / editor klasik / shortcode umum) menjadi HTML. */
function import_content(string $html): string
{
    $html = str_replace(["\r\n", "\r"], "\n", $html);
    $blocks = str_contains($html, '<!-- wp:');
    // Video: [embed]url[/embed] atau URL YouTube/Vimeo sendirian di satu baris.
    $html = preg_replace('#\[embed[^\]]*\]\s*(\S+?)\s*\[/embed\]#i', "\n$1\n", $html) ?? $html;
    $html = preg_replace_callback('#^[ \t]*(?:<p>)?\s*(https?://\S+?)\s*(?:</p>)?[ \t]*$#mi', static function (array $m): string {
        $u = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        if (preg_match('#(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/))([A-Za-z0-9_-]{11})#', $u, $v)) {
            return '<iframe src="https://www.youtube-nocookie.com/embed/' . $v[1] . '" title="Video YouTube" allowfullscreen></iframe>';
        }
        if (preg_match('#^https?://(?:www\.)?vimeo\.com/(\d+)#', $u, $v)) {
            return '<iframe src="https://player.vimeo.com/video/' . $v[1] . '" title="Video Vimeo" allowfullscreen></iframe>';
        }
        return $m[0];
    }, $html) ?? $html;
    $html = preg_replace_callback('#\[caption[^\]]*\](.*?)\[/caption\]#is', static function (array $m): string {
        preg_match('#^\s*(<a\b[^>]*>\s*<img[^>]*>\s*</a>|<img[^>]*>)(.*)$#is', $m[1], $p);
        return $p ? '<figure>' . $p[1] . (trim($p[2]) !== '' ? '<figcaption>' . trim($p[2]) . '</figcaption>' : '') . '</figure>' : $m[1];
    }, $html) ?? $html;
    if (!$blocks) {
        $html = import_autop($html);
    }
    return trim(sanitize_html($html));
}

/** Paragraf otomatis untuk isi editor klasik (baris kosong = paragraf baru). */
function import_autop(string $html): string
{
    $block = '(?:p|div|h[1-6]|ul|ol|li|table|thead|tbody|tfoot|tr|td|th|caption|blockquote|pre|figure|figcaption|iframe|hr|video|audio|details|summary|section|article|form)';
    $keep = [];
    $html = preg_replace_callback('#<(pre|script|style)\b.*?</\1>#is', static function (array $m) use (&$keep): string {
        $keep[] = $m[0];
        return "\n\n<pre>@@" . (count($keep) - 1) . "@@</pre>\n\n";
    }, $html) ?? $html;
    $html = preg_replace("#(<$block\\b[^>]*>)#i", "\n\n$1", $html) ?? $html;
    $html = preg_replace("#(</$block>|<hr\\b[^>]*>)#i", "$1\n\n", $html) ?? $html;
    $out = '';
    foreach (preg_split('/\n\s*\n/', $html) ?: [] as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        if (preg_match("#^</?$block\\b#i", $part)) {
            $out .= $part . "\n"; // teks setelah tag pembuka blok tetap di dalam blok itu
        } elseif (preg_match("#</$block>$#i", $part)) {
            $out .= $part . "\n";
        } else {
            $out .= '<p>' . nl2br($part, false) . "</p>\n";
        }
    }
    return preg_replace_callback('#<pre>@@(\d+)@@</pre>#', static fn (array $m): string => $keep[(int) $m[1]] ?? '', $out) ?? $out;
}

/* ---------------- Gambar ---------------- */

/** foto-300x200.jpg -> foto.jpg; juga membuang ?query dan proksi i0.wp.com. */
function import_original_url(string $url): string
{
    $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    $url = preg_replace('#^(https?:)?//i\d\.wp\.com/#i', 'https://', $url) ?? $url;
    $url = preg_replace('#^//#', 'https://', $url) ?? $url;
    $url = explode('#', explode('?', $url, 2)[0], 2)[0];
    return preg_replace('#-\d{2,5}x\d{2,5}(\.[a-z]{3,4})$#i', '$1', $url) ?? $url;
}

/** Alamat gambar WordPress (…/wp-content/uploads/…) di dalam HTML. */
function import_find_images(string $html): array
{
    preg_match_all('#(?:src|href)="((?:https?:)?//[^"]+/(?:wp-content/uploads|files)/[^"]+\.(?:jpe?g|png|gif|webp)(?:\?[^"]*)?)"#i', $html, $m);
    return array_values(array_unique(array_map('import_original_url', $m[1])));
}

function import_phase_images(array &$s, int $userId, float $until): void
{
    $urls = array_keys($s['images']);
    $mapFile = MB_IMPORT_DIR . '/media-map';
    $map = is_file($mapFile) ? (array) json_decode((string) file_get_contents($mapFile), true) : [];
    while ($s['pos'] < count($urls)) {
        $url = (string) $urls[$s['pos']];
        if ($s['images'][$url]['media']) { // sudah berhasil sebelum dicoba lagi
            $s['pos']++;
            continue;
        }
        // Pernah diunduh oleh impor sebelumnya: pakai media yang sama.
        $known = isset($map[$url]) ? q_one('SELECT id, path FROM {media} WHERE id = ?', [(int) $map[$url]]) : null;
        if ($known) {
            $s['images'][$url]['media'] = (int) $known['id'];
            $s['images'][$url]['path'] = $known['path'];
            $s['pos']++;
            continue;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $tmp = MB_IMPORT_DIR . '/' . $s['id'] . '.' . bin2hex(random_bytes(4)) . '.tmp';
        try {
            import_fetch($url, $tmp, ($s['dead'][$host] ?? 0) >= 3);
            $s['dead'][$host] = 0;
            $media = store_media_file($tmp, rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), $userId);
            if ($s['images'][$url]['alt'] !== '') {
                db_update('media', ['alt' => $s['images'][$url]['alt']], (int) $media['id']);
            }
            $s['images'][$url]['media'] = (int) $media['id'];
            $s['images'][$url]['path'] = $media['path'];
            $s['stat']['images']++;
            $map[$url] = (int) $media['id'];
            @file_put_contents($mapFile, json_encode($map, JSON_UNESCAPED_SLASHES), LOCK_EX);
        } catch (RuntimeException $e) {
            $s['stat']['failed']++;
            if ($e->getCode() === 1) {
                $s['dead'][$host] = ($s['dead'][$host] ?? 0) + 1; // server asal tidak menjawab
            }
            if (count($s['failed']) < 200) {
                $s['failed'][] = ['url' => $url, 'error' => $e->getMessage()];
            }
        } finally {
            @unlink($tmp);
        }
        $s['pos']++;
        if (microtime(true) > $until) {
            return;
        }
    }
    $s['phase'] = 'links';
    $s['pos'] = 0;
}

/** Ambil gambar dari storage/import/uploads/ bila ada, selain itu unduh. */
function import_fetch(string $url, string $dest, bool $localOnly = false): void
{
    $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
    if (preg_match('#/(?:wp-content/uploads|files)/(.+)$#', $path, $m)) {
        $root = realpath(MB_IMPORT_DIR . '/uploads');
        $local = $root ? realpath($root . '/' . $m[1]) : false;
        if ($local && str_starts_with($local, $root . '/') && is_file($local)) {
            if (!@copy($local, $dest)) {
                throw new RuntimeException('Gagal menyalin berkas lokal.');
            }
            return;
        }
    }
    if ($localOnly) {
        throw new RuntimeException('Dilewati: server asal berkali-kali tidak menjawab.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi curl belum aktif.');
    }
    // Nama berkas non-ASCII/spasi harus di-encode.
    $url = preg_replace_callback('/[^\x21-\x7E]/', static fn (array $c): string => rawurlencode($c[0]), $url) ?? $url;
    for ($hop = 0; $hop < 4; $hop++) {
        [$host, $port, $ip] = import_public_host($url);
        $fh = fopen($dest, 'wb');
        if (!$fh) {
            throw new RuntimeException('Folder storage/import tidak dapat ditulis.');
        }
        $size = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => ["$host:$port:$ip"], // alamat yang sudah diperiksa, cegah DNS rebinding
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MyBlogCMS-Import)',
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($fh, &$size): int {
                $size += strlen($chunk);
                return $size > MB_IMPORT_MAX_IMAGE ? 0 : (int) fwrite($fh, $chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $err = curl_error($ch);
        unset($ch);
        fclose($fh);
        if ($size > MB_IMPORT_MAX_IMAGE) {
            throw new RuntimeException('Berkas lebih besar dari ' . human_size(MB_IMPORT_MAX_IMAGE) . '.');
        }
        if ($ok === false) {
            throw new RuntimeException('Gagal mengunduh: ' . $err, 1);
        }
        if ($code >= 300 && $code < 400 && $next !== '') {
            $url = $next;
            continue;
        }
        if ($code !== 200) {
            throw new RuntimeException('Server asal menjawab HTTP ' . $code . '.');
        }
        return;
    }
    throw new RuntimeException('Terlalu banyak pengalihan.');
}

/**
 * Hanya izinkan host publik: berkas XML bisa berasal dari orang lain, dan
 * tidak boleh dipakai untuk menjangkau jaringan internal server.
 * @return array{0: string, 1: int, 2: string}
 */
function import_public_host(string $url): array
{
    $p = parse_url($url);
    $scheme = strtolower((string) ($p['scheme'] ?? ''));
    $host = trim((string) ($p['host'] ?? ''), '[]');
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        throw new RuntimeException('Alamat gambar tidak valid.');
    }
    $ips = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$host] : (gethostbynamel($host) ?: []);
    if (!$ips) {
        throw new RuntimeException('Domain ' . $host . ' tidak ditemukan.', 1);
    }
    foreach ($ips as $ip) {
        if (!mb_config('import_allow_private', false) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Alamat ' . $host . ' mengarah ke jaringan internal.');
        }
    }
    return [$host, (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80)), $ips[0]];
}

/* ---------------- Tautan ---------------- */

function import_phase_links(array &$s, float $until): void
{
    while ($s['pos'] < count($s['posts'])) {
        $pid = (int) $s['posts'][$s['pos']];
        $p = q_one('SELECT id, title, slug, content, excerpt, featured_media_id FROM {posts} WHERE id = ?', [$pid]);
        if ($p) {
            $new = ['content' => import_rewrite($s, $p['content'])];
            $img = $s['images'][$s['att'][$s['thumbs'][$pid] ?? 0] ?? '']['media'] ?? null;
            if ($img && !$p['featured_media_id']) {
                $new['featured_media_id'] = (int) $img;
            }
            db_update('posts', $new, $pid);
        }
        $s['pos']++;
        if (microtime(true) > $until) {
            return;
        }
    }
    $s['phase'] = 'done';
}

function import_rewrite(array $s, string $html): string
{
    $mediaUrl = static fn (string $orig): ?string => isset($s['images'][$orig]['path']) ? url('uploads/' . $s['images'][$orig]['path']) : null;
    $html = preg_replace_callback('#(?:<p>\s*)?\[gallery\b([^\]]*)\](?:\s*</p>)?#i', static function (array $m) use ($s, $mediaUrl): string {
        $out = '';
        // Tanpa daftar id, shortcode dibiarkan terlihat agar bisa diperbaiki manual.
        preg_match('/\bids="([\d,\s]+)"/', html_entity_decode($m[1], ENT_QUOTES), $ids);
        foreach (explode(',', $ids[1] ?? '') as $id) {
            $orig = $s['att'][(int) $id] ?? '';
            if ($orig !== '') { // yang gagal diunduh tetap memakai alamat lama agar bisa dicoba lagi
                $u = $mediaUrl($orig) ?? $orig;
                $out .= '<figure><img src="' . e($u) . '" alt="' . e($s['images'][$orig]['alt']) . '"></figure>';
            }
        }
        return $out !== '' ? $out : $m[0];
    }, $html) ?? $html;

    $hosts = array_map(static fn (string $h): string => preg_replace('/^www\./', '', strtolower($h)) ?? $h,
        array_filter([(string) parse_url((string) $s['info']['url'], PHP_URL_HOST)]));
    return preg_replace_callback('#\b(src|href|poster)="([^"]+)"#i', static function (array $m) use ($s, $mediaUrl, $hosts): string {
        $u = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        if ($new = $mediaUrl(import_original_url($u))) {
            return $m[1] . '="' . e($new) . '"';
        }
        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        if (strtolower($m[1]) === 'href' && $host && in_array($host, $hosts, true)) {
            $pid = $s['paths'][normalize_redirect_path($u)] ?? null;
            $slug = $pid ? q_val('SELECT slug FROM {posts} WHERE id = ?', [(int) $pid]) : null;
            if ($slug) {
                $frag = (string) parse_url($u, PHP_URL_FRAGMENT);
                return 'href="' . e(route_url((string) $slug) . ($frag !== '' ? '#' . $frag : '')) . '"';
            }
        }
        return $m[0];
    }, $html) ?? $html;
}
