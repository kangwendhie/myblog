<?php
/**
 * MyBlog CMS — front controller.
 * Semua permintaan halaman publik diarahkan ke file ini oleh URL rewrite.
 */
declare(strict_types=1);

define('MB_ROOT', __DIR__);

// Dipakai installer untuk mendeteksi apakah URL rewrite sudah aktif.
if (str_ends_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/mb-rewrite-check')) {
    header('Content-Type: text/plain');
    header('Cache-Control: no-store');
    exit('MB_REWRITE_OK');
}

// Cache halaman: pengunjung anonim dilayani dari file HTML tanpa database.
require MB_ROOT . '/app/page-cache.php';
mb_page_cache_try_serve();

require MB_ROOT . '/app/bootstrap.php';
require MB_ROOT . '/app/frontend.php';

mb_dispatch();
