<?php
/**
 * MyBlog CMS — reset kata sandi lewat email.
 *
 * Token acak 256-bit dikirim ke email pengguna; yang disimpan di database
 * hanya hash SHA-256-nya. Token berlaku 60 menit dan hanya sekali pakai.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_RESET_TTL_MINUTES = 60;
const MB_RESET_MAX_PER_HOUR = 5;   // per IP
const MB_RESET_RESEND_SECONDS = 120; // jeda kirim ulang per akun

function reset_token_hash(string $token): string
{
    return hash('sha256', $token);
}

/** Terlalu banyak permintaan reset dari IP ini? */
function reset_rate_limited(string $ip): bool
{
    $since = date('Y-m-d H:i:s', time() - 3600);
    return (int) q_val('SELECT COUNT(*) FROM {password_resets} WHERE ip = ? AND created_at > ?', [$ip, $since]) >= MB_RESET_MAX_PER_HOUR;
}

/** Buat token baru untuk user (token lama yang belum dipakai dihapus). */
function create_password_reset(array $user, string $ip): string
{
    $token = bin2hex(random_bytes(32));
    q('DELETE FROM {password_resets} WHERE user_id = ? AND used_at IS NULL', [(int) $user['id']]);
    db_insert('password_resets', [
        'user_id'    => (int) $user['id'],
        'token_hash' => reset_token_hash($token),
        'ip'         => $ip,
        'created_at' => now(),
        'expires_at' => date('Y-m-d H:i:s', time() + MB_RESET_TTL_MINUTES * 60),
    ]);
    return $token;
}

function password_reset_url(string $token): string
{
    return canonical_origin() . url('admin/?p=reset&token=' . $token);
}

/** Kirim email berisi tautan reset. @return array{0: bool, 1: string} */
function send_password_reset_email(array $user, string $token): array
{
    $site = (string) setting('site_title', 'MyBlog');
    $link = password_reset_url($token);
    $name = (string) ($user['display_name'] ?: $user['username']);
    $mins = MB_RESET_TTL_MINUTES;
    $text = "Halo {$name},\n\n"
        . "Kami menerima permintaan untuk mengatur ulang kata sandi akun \"{$user['username']}\" di {$site}.\n"
        . "Buka tautan berikut untuk membuat kata sandi baru (berlaku {$mins} menit, sekali pakai):\n\n"
        . "{$link}\n\n"
        . "Jika Anda tidak memintanya, abaikan email ini. Kata sandi Anda tidak berubah.\n";
    $html = mail_layout('Atur ulang kata sandi',
        '<p>Halo ' . e($name) . ',</p>'
        . '<p>Kami menerima permintaan untuk mengatur ulang kata sandi akun <strong>' . e($user['username']) . '</strong> di ' . e($site) . '.</p>'
        . mail_button($link, 'Buat kata sandi baru')
        . '<p style="font-size:13px;color:#6b7280">Tautan berlaku ' . $mins . ' menit dan hanya bisa dipakai sekali. '
        . 'Jika tombol tidak berfungsi, salin alamat ini ke browser:<br><span style="word-break:break-all">' . e($link) . '</span></p>'
        . '<p style="font-size:13px;color:#6b7280">Jika Anda tidak memintanya, abaikan email ini. Kata sandi Anda tidak berubah.</p>');
    return send_mail((string) $user['email'], "Atur ulang kata sandi — {$site}", $text, $html);
}

/**
 * Proses formulir "Lupa kata sandi". Selalu berhasil dari sudut pandang
 * pengunjung (tidak membocorkan apakah akun ada).
 * @return string|null pesan galat untuk ditampilkan (hanya untuk batas permintaan)
 */
function request_password_reset(string $login): ?string
{
    $ip = client_ip();
    q('DELETE FROM {password_resets} WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    if (reset_rate_limited($ip)) {
        return 'Terlalu banyak permintaan. Silakan coba lagi dalam satu jam.';
    }
    $login = trim($login);
    $user = $login === '' ? null : q_one('SELECT * FROM {users} WHERE username = ? OR email = ? LIMIT 1', [$login, $login]);
    if (!$user) {
        // Catat juga agar batas per IP berlaku untuk tebakan akun.
        db_insert('password_resets', ['user_id' => null, 'token_hash' => null, 'ip' => $ip, 'created_at' => now(), 'expires_at' => now()]);
        return null;
    }
    $recent = (string) q_val('SELECT MAX(created_at) FROM {password_resets} WHERE user_id = ?', [(int) $user['id']]);
    if ($recent !== '' && time() - (int) strtotime($recent) < MB_RESET_RESEND_SECONDS) {
        return null; // email sebelumnya baru saja dikirim
    }
    $token = create_password_reset($user, $ip);
    [$ok, $err] = send_password_reset_email($user, $token);
    if (!$ok) {
        error_log('[MyBlog] Email reset kata sandi gagal untuk user #' . $user['id'] . ': ' . $err);
    }
    return null;
}

/** Cari permintaan reset yang masih berlaku untuk token ini. */
function find_password_reset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return q_one('SELECT r.id AS reset_id, u.* FROM {password_resets} r JOIN {users} u ON u.id = r.user_id
        WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ? LIMIT 1', [reset_token_hash($token), now()]);
}

/** Setel kata sandi baru dan matikan token. Sesi lain user otomatis keluar. */
function complete_password_reset(array $reset, string $password): void
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    db_update('users', ['password' => $hash], (int) $reset['id']);
    q('UPDATE {password_resets} SET used_at = ? WHERE id = ?', [now(), (int) $reset['reset_id']]);
    q('DELETE FROM {password_resets} WHERE user_id = ? AND used_at IS NULL', [(int) $reset['id']]);
    q('DELETE FROM {login_attempts} WHERE ip = ?', [client_ip()]);
}
