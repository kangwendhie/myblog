<?php
/**
 * MyBlog CMS — pengalihan URL.
 *
 * - Otomatis: saat slug tulisan/halaman/kategori/tag yang sudah publik diubah,
 *   slug lama dicatat dan diarahkan (301) ke URL barunya. Karena yang disimpan
 *   adalah ID konten (bukan URL tujuan), perubahan slug berkali-kali tidak
 *   menghasilkan rantai pengalihan.
 * - Manual: dari menu Pengalihan di admin (mis. URL lama dari WordPress).
 *
 * Pengalihan hanya diperiksa saat halaman tidak ditemukan, sehingga tidak
 * menambah query pada halaman normal dan konten yang hidup selalu menang.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

/** Normalisasi path: tanpa domain, base path, index.php, query, dan garis miring tepi. */
function normalize_redirect_path(string $path): string
{
    $path = trim($path);
    if (preg_match('#^https?://#i', $path)) {
        $path = (string) parse_url($path, PHP_URL_PATH);
    }
    $path = (string) (explode('?', $path, 2)[0]);
    $path = explode('#', $path, 2)[0];
    $path = rawurldecode($path);
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    }
    $path = preg_replace('#^/?index\.php(/|$)#', '', ltrim($path, '/')) ?? '';
    return mb_substr(trim($path, '/'), 0, 191);
}

/** Catat slug lama tulisan/halaman yang baru saja diganti. */
function record_post_slug_change(array $oldPost, string $newSlug): void
{
    $old = (string) $oldPost['slug'];
    $wasPublic = $oldPost['status'] === 'published' && strtotime((string) $oldPost['published_at']) <= time();
    if ($old === '' || $old === $newSlug || !$wasPublic) {
        return;
    }
    save_redirect($old, ['post_id' => (int) $oldPost['id']]);
}

/** Catat slug lama kategori/tag yang baru saja diganti. */
function record_term_slug_change(array $oldTerm, string $newSlug): void
{
    if ($oldTerm['slug'] === $newSlug) {
        return;
    }
    $prefix = $oldTerm['type'] === 'category' ? 'category/' : 'tag/';
    save_redirect($prefix . $oldTerm['slug'], ['term_id' => (int) $oldTerm['id']]);
}

/**
 * Simpan/timpa pengalihan untuk sebuah path sumber.
 * $to: ['post_id' => int] | ['term_id' => int] | ['target' => string]
 */
function save_redirect(string $source, array $to, int $code = 301): void
{
    $source = normalize_redirect_path($source);
    if ($source === '') {
        return;
    }
    q('INSERT INTO {redirects} (source, post_id, term_id, target, status_code, created_at) VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE post_id = VALUES(post_id), term_id = VALUES(term_id), target = VALUES(target),
        status_code = VALUES(status_code)', [
        $source,
        isset($to['post_id']) ? (int) $to['post_id'] : null,
        isset($to['term_id']) ? (int) $to['term_id'] : null,
        isset($to['target']) ? (string) $to['target'] : null,
        $code === 302 ? 302 : 301,
        now(),
    ]);
}

/** Slug yang kini dipakai konten hidup tidak boleh lagi dialihkan. */
function release_redirect_source(string $source): void
{
    q('DELETE FROM {redirects} WHERE source = ?', [normalize_redirect_path($source)]);
}

/** URL tujuan sebuah baris pengalihan, atau null jika tujuannya sudah tidak ada. */
function redirect_destination(array $r): ?string
{
    if ($r['post_id']) {
        $p = q_one("SELECT slug, status, published_at FROM {posts} WHERE id = ?", [(int) $r['post_id']]);
        if (!$p || $p['status'] !== 'published' || strtotime((string) $p['published_at']) > time()) {
            return null;
        }
        return route_url($p['slug']);
    }
    if ($r['term_id']) {
        $t = q_one('SELECT * FROM {terms} WHERE id = ?', [(int) $r['term_id']]);
        return $t ? term_url($t) : null;
    }
    $target = trim((string) $r['target']);
    if ($target === '' || preg_match('#^\s*(javascript|data|vbscript):#i', $target)) {
        return null;
    }
    if (preg_match('#^https?://#i', $target)) {
        return $target;
    }
    return $target === '/' ? route_url('') : route_url($target);
}

/** Dipanggil sebelum menampilkan 404: alihkan jika path cocok. */
function try_redirect(string $route): void
{
    $source = normalize_redirect_path($route);
    if ($source === '') {
        return;
    }
    $r = q_one('SELECT * FROM {redirects} WHERE source = ?', [$source]);
    $pageSuffix = '';
    // Arsip berhalaman: category/lama/page/3 -> category/baru/page/3
    if (!$r && preg_match('#^(.+)/page/(\d+)$#', $source, $m)) {
        $r = q_one('SELECT * FROM {redirects} WHERE source = ?', [$m[1]]);
        if ($r && !$r['post_id']) {
            $pageSuffix = '/page/' . $m[2];
        }
    }
    if (!$r) {
        return;
    }
    $dest = redirect_destination($r);
    if ($dest !== null && $pageSuffix !== '' && !preg_match('#^https?://#i', $dest)) {
        $dest = rtrim($dest, '/') . $pageSuffix;
    }
    if ($dest === null || normalize_redirect_path($dest) === $source) {
        return; // tujuan hilang atau berputar ke dirinya sendiri
    }
    q('UPDATE {redirects} SET hits = hits + 1, last_hit = ? WHERE id = ?', [now(), (int) $r['id']]);
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($qs !== '' && !str_contains($dest, '?')) {
        $dest .= '?' . $qs;
    }
    header('Cache-Control: no-cache');
    redirect($dest, (int) $r['status_code'] === 302 ? 302 : 301);
}
