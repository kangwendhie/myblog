<?php
/**
 * MyBlog CMS — autentikasi & peran pengguna.
 *
 * Peran:  admin  > editor > author
 *  - admin  : semua akses (pengaturan, pengguna)
 *  - editor : semua konten, komentar, kategori, media
 *  - author : menulis & mengelola tulisannya sendiri, unggah media
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_ROLES = ['author' => 1, 'editor' => 2, 'admin' => 3];
const MB_ROLE_LABELS = ['admin' => 'Administrator', 'editor' => 'Editor', 'author' => 'Penulis'];
const MB_MAX_LOGIN_ATTEMPTS = 5;
const MB_LOCKOUT_MINUTES = 15;

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = (int) ($_SESSION['uid'] ?? 0);
    $user = $id ? q_one('SELECT * FROM {users} WHERE id = ?', [$id]) : null;
    if ($user && !hash_equals((string) ($_SESSION['upw'] ?? ''), substr(hash('sha256', $user['password']), 0, 16))) {
        // Kata sandi berubah sejak login -> paksa login ulang.
        $user = null;
        unset($_SESSION['uid'], $_SESSION['upw']);
    }
    return $user;
}

function user_can(string $minRole, ?array $user = null): bool
{
    $user ??= current_user();
    if (!$user) {
        return false;
    }
    return (MB_ROLES[$user['role']] ?? 0) >= (MB_ROLES[$minRole] ?? 99);
}

function can_edit_post(array $post, ?array $user = null): bool
{
    $user ??= current_user();
    if (!$user) {
        return false;
    }
    return user_can('editor', $user) || (int) $post['author_id'] === (int) $user['id'];
}

function login_locked(string $ip): bool
{
    $since = date('Y-m-d H:i:s', time() - MB_LOCKOUT_MINUTES * 60);
    $n = (int) q_val('SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND attempted_at > ?', [$ip, $since]);
    return $n >= MB_MAX_LOGIN_ATTEMPTS;
}

function attempt_login(string $login, string $password): array
{
    $ip = client_ip();
    if (login_locked($ip)) {
        return [false, 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . MB_LOCKOUT_MINUTES . ' menit.'];
    }
    $user = q_one('SELECT * FROM {users} WHERE username = ? OR email = ? LIMIT 1', [$login, $login]);
    if (!$user || !password_verify($password, $user['password'])) {
        db_insert('login_attempts', ['ip' => $ip, 'attempted_at' => now()]);
        return [false, 'Nama pengguna atau kata sandi salah.'];
    }
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $user['password'] = password_hash($password, PASSWORD_DEFAULT);
        db_update('users', ['password' => $user['password']], (int) $user['id']);
    }
    q('DELETE FROM {login_attempts} WHERE ip = ?', [$ip]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['upw'] = substr(hash('sha256', $user['password']), 0, 16);
    db_update('users', ['last_login' => now()], (int) $user['id']);
    return [true, ''];
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Dipanggil setelah user mengganti kata sandinya sendiri agar sesi tetap valid. */
function refresh_session_password(string $hash): void
{
    $_SESSION['upw'] = substr(hash('sha256', $hash), 0, 16);
}

function require_login(string $minRole = 'author'): array
{
    $user = current_user();
    if (!$user) {
        $next = $_SERVER['REQUEST_URI'] ?? url('admin/');
        redirect(url('admin/?p=login&next=' . rawurlencode($next)));
    }
    if (!user_can($minRole, $user)) {
        http_response_code(403);
        exit('<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;max-width:560px;margin:80px auto">'
            . '<h1>Akses ditolak</h1><p>Akun Anda tidak memiliki izin untuk halaman ini.</p>'
            . '<p><a href="' . e(url('admin/')) . '">&larr; Kembali ke Dasbor</a></p></div>');
    }
    return $user;
}

function validate_password(string $pw): ?string
{
    if (mb_strlen($pw) < 8) {
        return 'Kata sandi minimal 8 karakter.';
    }
    return null;
}
