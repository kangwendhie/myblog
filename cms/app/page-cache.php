<?php
/**
 * MyBlog CMS — cache halaman penuh.
 *
 * Pengunjung anonim (tanpa cookie sesi) menerima HTML yang sudah jadi dari
 * storage/cache/pages/ TANPA koneksi database dan tanpa sesi PHP.
 * Pengguna yang login / baru berkomentar selalu melihat halaman langsung.
 *
 * File ini sengaja tidak bergantung pada database agar bisa dipakai sebelum
 * bootstrap. Konfigurasinya disimpan di storage/cache/page-cache.json.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_PC_DIR = MB_ROOT . '/storage/cache/pages';
const MB_PC_CONFIG = MB_ROOT . '/storage/cache/page-cache.json';
const MB_PC_VIEWS = MB_ROOT . '/storage/cache/views.log';
const MB_PC_SESSION_COOKIE = 'mbsess';
/** Parameter pelacak yang diabaikan saat membuat kunci cache. */
const MB_PC_IGNORED_PARAMS = ['fbclid', 'gclid', 'dclid', 'msclkid', 'ref', 'igshid', 'mc_cid', 'mc_eid'];

/** @return array{enabled: bool, ttl: int} */
function mb_pc_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $raw = is_file(MB_PC_CONFIG) ? json_decode((string) @file_get_contents(MB_PC_CONFIG), true) : null;
        $cfg = [
            'enabled' => is_array($raw) && !empty($raw['enabled']),
            'ttl'     => is_array($raw) ? max(60, min(3600, (int) ($raw['ttl'] ?? 600))) : 600,
        ];
    }
    return $cfg;
}

function mb_pc_config_write(bool $enabled, int $ttl): bool
{
    $dir = dirname(MB_PC_CONFIG);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return @file_put_contents(MB_PC_CONFIG, json_encode(['enabled' => $enabled, 'ttl' => max(60, min(3600, $ttl))]), LOCK_EX) !== false;
}

/** Kunci cache untuk permintaan ini, atau null jika tidak boleh di-cache. */
function mb_pc_key(): ?string
{
    if (!mb_pc_config()['enabled'] || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        return null;
    }
    if (isset($_COOKIE[MB_PC_SESSION_COOKIE])) {
        return null; // login / pernah berkomentar -> halaman personal
    }
    $query = [];
    foreach ($_GET as $k => $v) {
        $k = (string) $k;
        if (str_starts_with($k, 'utm_') || in_array($k, MB_PC_IGNORED_PARAMS, true)) {
            continue;
        }
        if ($k === 'page' && is_string($v) && ctype_digit($v)) {
            $query[$k] = $v;
            continue;
        }
        return null; // pencarian, pratinjau, dll. tidak di-cache
    }
    ksort($query);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = strtolower(preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '');
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return md5(($https ? 'https' : 'http') . '|' . $host . '|' . $path . '|' . http_build_query($query));
}

function mb_pc_file(string $key): string
{
    return MB_PC_DIR . '/' . substr($key, 0, 2) . '/' . $key . '.html';
}

/** Dipanggil paling awal di index.php: sajikan dari cache bila ada (lalu exit). */
function mb_page_cache_try_serve(): void
{
    $key = mb_pc_key();
    if ($key === null) {
        return;
    }
    define('MB_PC_KEY', $key);
    $file = mb_pc_file($key);
    $mtime = @filemtime($file);
    if ($mtime === false || $mtime + mb_pc_config()['ttl'] < time()) {
        header('X-Cache: MISS');
        return;
    }
    $data = @file_get_contents($file);
    if ($data === false || ($nl = strpos($data, "\n")) === false) {
        return;
    }
    $meta = json_decode(substr($data, 0, $nl), true) ?: [];
    if (!empty($meta['post_id'])) {
        mb_count_view((int) $meta['post_id']);
    }
    $etag = '"' . md5($key . $mtime) . '"';
    header('Content-Type: ' . ($meta['type'] ?? 'text/html; charset=utf-8'));
    header('X-Cache: HIT');
    header('Cache-Control: no-cache');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo substr($data, $nl + 1);
    }
    exit;
}

/** Mulai menangkap output bila permintaan ini boleh di-cache. */
function mb_page_cache_begin(): bool
{
    if (!defined('MB_PC_KEY') || session_status() === PHP_SESSION_ACTIVE) {
        return false;
    }
    return ob_start();
}

/** Simpan output yang ditangkap (hanya respons 200 untuk pengunjung anonim). */
function mb_page_cache_end(bool $capturing, array $meta = []): void
{
    if (!$capturing) {
        return;
    }
    $body = (string) ob_get_contents();
    ob_end_flush();
    if (http_response_code() !== 200 || $body === '' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    foreach (headers_list() as $h) {
        if (stripos($h, 'Location:') === 0) {
            return;
        }
        if (stripos($h, 'Content-Type:') === 0) {
            $meta['type'] = trim(substr($h, 13));
        }
    }
    $file = mb_pc_file((string) MB_PC_KEY);
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, json_encode($meta) . "\n" . $body) !== false) {
        @rename($tmp, $file);
    } else {
        @unlink($tmp);
    }
}

/** Hapus seluruh cache halaman. */
function mb_page_cache_purge(): int
{
    if (!is_dir(MB_PC_DIR)) {
        return 0;
    }
    $n = 0;
    foreach (glob(MB_PC_DIR . '/*/*.{html,tmp}', GLOB_BRACE) ?: [] as $f) {
        if (@unlink($f)) {
            $n++;
        }
    }
    return $n;
}

/** @return array{files: int, bytes: int} */
function mb_page_cache_stats(): array
{
    $files = glob(MB_PC_DIR . '/*/*.html') ?: [];
    $bytes = 0;
    foreach ($files as $f) {
        $bytes += (int) @filesize($f);
    }
    return ['files' => count($files), 'bytes' => $bytes];
}

/* ------------------------------------------------------------------
 * Penghitung baca yang tetap jalan walau halaman dari cache.
 * Kunjungan dicatat ke file lalu dijumlahkan ke database oleh
 * mb_flush_views() pada permintaan berikutnya yang memakai database.
 * ---------------------------------------------------------------- */

function mb_is_bot(): bool
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|monitor|curl|wget|python|httpclient|headless|lighthouse/i', $ua);
}

function mb_count_view(int $postId): void
{
    if ($postId <= 0 || mb_is_bot()) {
        return;
    }
    $seen = array_filter(array_map('intval', explode('.', (string) ($_COOKIE['mb_v'] ?? ''))));
    if (in_array($postId, $seen, true)) {
        return;
    }
    $seen[] = $postId;
    $seen = array_slice($seen, -40);
    if (!headers_sent()) {
        setcookie('mb_v', implode('.', $seen), ['expires' => time() + 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
    @file_put_contents(MB_PC_VIEWS, $postId . "\n", FILE_APPEND | LOCK_EX);
}

/** Jumlahkan log kunjungan ke kolom posts.views (butuh database). */
function mb_flush_views(): void
{
    if (!is_file(MB_PC_VIEWS) || (int) @filesize(MB_PC_VIEWS) === 0) {
        return;
    }
    $work = MB_PC_VIEWS . '.' . bin2hex(random_bytes(4));
    if (!@rename(MB_PC_VIEWS, $work)) {
        return; // diproses permintaan lain
    }
    $counts = [];
    foreach (explode("\n", (string) @file_get_contents($work)) as $line) {
        $id = (int) $line;
        if ($id > 0) {
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
    }
    @unlink($work);
    foreach ($counts as $id => $n) {
        q('UPDATE {posts} SET views = views + ? WHERE id = ?', [$n, $id]);
    }
}
