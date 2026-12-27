<?php
/**
 * MyBlog CMS — bootstrap.
 * Dimuat oleh index.php (frontend) dan admin/index.php.
 */
declare(strict_types=1);

if (!defined('MB_ROOT')) {
    define('MB_ROOT', dirname(__DIR__));
}
const MB_VERSION = '1.5.0';

if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    exit('MyBlog CMS membutuhkan PHP 8.0 atau lebih baru. Versi Anda: ' . PHP_VERSION);
}

$mbConfigFile = MB_ROOT . '/app/config.php';
if (!is_file($mbConfigFile)) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($base, '/admin')) {
        $base = substr($base, 0, -6);
    }
    header('Location: ' . $base . '/install/');
    exit;
}
$GLOBALS['MB_CONFIG'] = require $mbConfigFile;

$mbDebug = !empty($GLOBALS['MB_CONFIG']['debug']);
error_reporting(E_ALL);
ini_set('display_errors', $mbDebug ? '1' : '0');
ini_set('log_errors', '1');
if (is_dir(MB_ROOT . '/storage/logs') && is_writable(MB_ROOT . '/storage/logs')) {
    ini_set('error_log', MB_ROOT . '/storage/logs/php-error.log');
}

require MB_ROOT . '/app/functions.php';
require MB_ROOT . '/app/auth.php';
require MB_ROOT . '/app/content.php';
require MB_ROOT . '/app/media.php';
require MB_ROOT . '/app/migrations.php';
require MB_ROOT . '/app/redirects.php';
require MB_ROOT . '/app/mail.php';
require MB_ROOT . '/app/password-reset.php';
require MB_ROOT . '/app/revisions.php';
require MB_ROOT . '/app/backup.php';
require_once MB_ROOT . '/app/page-cache.php';

set_exception_handler(static function (Throwable $e) use ($mbDebug): void {
    error_log('[MyBlog] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $detail = $mbDebug ? '<pre style="white-space:pre-wrap">' . htmlspecialchars((string) $e) . '</pre>' : '';
    echo '<!doctype html><meta charset="utf-8"><title>Terjadi kesalahan</title>'
        . '<div style="font-family:system-ui;max-width:640px;margin:80px auto;padding:24px">'
        . '<h1>Terjadi kesalahan</h1><p>Maaf, terjadi kesalahan pada server. Silakan coba lagi nanti.</p>'
        . $detail . '</div>';
});

try {
    db();
} catch (PDOException $e) {
    http_response_code(503);
    error_log('[MyBlog] DB: ' . $e->getMessage());
    exit('<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;max-width:640px;margin:80px auto">'
        . '<h1>Tidak dapat terhubung ke database</h1><p>Periksa pengaturan di <code>app/config.php</code> '
        . 'dan pastikan layanan MySQL/MariaDB berjalan.</p></div>');
}

mb_maybe_migrate();

$mbTz = (string) setting('timezone', 'Asia/Jakarta');
date_default_timezone_set(in_array($mbTz, timezone_identifiers_list(), true) ? $mbTz : 'Asia/Jakarta');

mb_flush_views();

// Sesi hanya untuk panel admin dan pengunjung yang sudah punya sesi
// (login / pernah berkomentar). Pengunjung lain tidak mendapat cookie
// sehingga halamannya bisa di-cache.
if (defined('MB_ADMIN') || isset($_COOKIE['mbsess'])) {
    mb_start_session();
}
