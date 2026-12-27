<?php
/**
 * MyBlog CMS — panel admin (router).
 * URL: /admin/?p=halaman
 */
declare(strict_types=1);

define('MB_ROOT', dirname(__DIR__));
define('MB_ADMIN', true);
require MB_ROOT . '/app/bootstrap.php';
require __DIR__ . '/layout.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$page = preg_replace('/[^a-z\-]/', '', (string) ($_GET['p'] ?? 'dashboard')) ?: 'dashboard';

// Halaman tanpa login.
if (in_array($page, ['login', 'forgot', 'reset'], true)) {
    require __DIR__ . '/pages/' . $page . '.php';
    exit;
}
if ($page === 'logout') {
    if (is_post()) {
        verify_csrf();
        logout();
    }
    redirect(url('admin/?p=login'));
}

/** [file, peran minimum] */
$routes = [
    'dashboard'  => ['dashboard.php', 'author'],
    'posts'      => ['posts.php', 'author'],
    'post-edit'  => ['post-edit.php', 'author'],
    'autosave'   => ['autosave.php', 'author'],
    'revisions'  => ['revisions.php', 'author'],
    'terms'      => ['terms.php', 'editor'],
    'media'      => ['media.php', 'author'],
    'media-api'  => ['media-api.php', 'author'],
    'comments'   => ['comments.php', 'editor'],
    'users'      => ['users.php', 'admin'],
    'user-edit'  => ['user-edit.php', 'admin'],
    'profile'    => ['profile.php', 'author'],
    'settings'   => ['settings.php', 'admin'],
    'tools'      => ['tools.php', 'admin'],
    'redirects'  => ['redirects.php', 'editor'],
];

if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'dashboard';
}
[$file, $role] = $routes[$page];
$me = require_login($role);
if (is_post()) {
    // Unggahan melebihi post_max_size: PHP membuang seluruh isi form, termasuk token CSRF.
    if ($page === 'tools' && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Berkas melebihi batas unggah server (' . ini_get('post_max_size') . '). Unggah lewat File Manager, lihat petunjuk di halaman ini.', 'error');
        redirect(admin_url('tools', ['tab' => ($_GET['tab'] ?? '') === 'import' ? 'import' : 'backup']));
    }
    verify_csrf();
    // Setiap perubahan dari panel admin dapat memengaruhi halaman publik:
    // kosongkan cache halaman setelah permintaan selesai.
    if (!in_array($page, ['media-api', 'autosave'], true)) {
        register_shutdown_function('mb_page_cache_purge');
    }
}
require __DIR__ . '/pages/' . $file;
