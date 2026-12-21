<?php
/**
 * MyBlog CMS — pengiriman email.
 *
 * Dua cara:
 *  - "mail": fungsi mail() PHP (butuh sendmail/Postfix di server),
 *  - "smtp": klien SMTP bawaan (Gmail, Zoho, Brevo, Mailgun, SMTP hosting, dll.)
 *    dengan SSL (465) / STARTTLS (587) dan AUTH LOGIN.
 * Kata sandi SMTP disimpan terenkripsi dengan app_key.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

/** Enkripsi rahasia kecil (kata sandi SMTP) dengan app_key. */
function mb_encrypt_secret(string $plain): string
{
    if ($plain === '' || !function_exists('openssl_encrypt')) {
        return $plain;
    }
    $key = hash('sha256', 'smtp|' . mb_config('app_key', ''), true);
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $ct === false ? $plain : 'enc:' . base64_encode($iv . $tag . $ct);
}

function mb_decrypt_secret(string $stored): string
{
    if (!str_starts_with($stored, 'enc:') || !function_exists('openssl_decrypt')) {
        return $stored;
    }
    $raw = base64_decode(substr($stored, 4), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $key = hash('sha256', 'smtp|' . mb_config('app_key', ''), true);
    $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $pt === false ? '' : $pt;
}

/** Alamat asal URL situs yang tepercaya (bukan dari header Host). */
function canonical_origin(): string
{
    $saved = rtrim((string) setting('site_url', ''), '/');
    if (preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+$#', $saved)) {
        return $saved;
    }
    return site_origin();
}

function mail_from(): array
{
    $email = trim((string) setting('mail_from_email', ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $host = (string) parse_url(canonical_origin(), PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', $host) ?: 'localhost';
        $email = 'no-reply@' . $host;
    }
    $name = trim((string) setting('mail_from_name', '')) ?: (string) setting('site_title', 'MyBlog');
    return [$email, $name];
}

/** Header aman: buang CR/LF dan encode non-ASCII (RFC 2047). */
function mail_header_text(string $s): string
{
    $s = trim(str_replace(["\r", "\n"], ' ', $s));
    return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

function mail_address(string $email, string $name = ''): string
{
    $email = str_replace(["\r", "\n", '<', '>'], '', $email);
    if ($name === '') {
        return '<' . $email . '>';
    }
    $n = mail_header_text($name);
    if (!str_starts_with($n, '=?')) {
        $n = '"' . addcslashes($n, '"\\') . '"';
    }
    return $n . ' <' . $email . '>';
}

/**
 * Kirim email. $html opsional (dikirim multipart/alternative bersama teks biasa).
 * @return array{0: bool, 1: string}  [berhasil, pesan galat]
 */
function send_mail(string $to, string $subject, string $text, ?string $html = null): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Alamat email tujuan tidak valid.'];
    }
    [$fromEmail, $fromName] = mail_from();
    $host = (string) parse_url(canonical_origin(), PHP_URL_HOST) ?: 'localhost';
    $headers = [
        'Date: ' . date('r'),
        'From: ' . mail_address($fromEmail, $fromName),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
        'MIME-Version: 1.0',
        'X-Mailer: MyBlog CMS',
    ];
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if ($html !== null) {
        $b = 'mb-' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        $body = "--$b\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n"
            . chunk_split(base64_encode($text), 76, "\n")
            . "--$b\nContent-Type: text/html; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n"
            . chunk_split(base64_encode($html), 76, "\n")
            . "--$b--\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text), 76, "\n");
    }
    $subjectH = mail_header_text($subject);

    if (setting('mail_driver', 'mail') === 'smtp') {
        $data = 'To: ' . mail_address($to) . "\r\n" . 'Subject: ' . $subjectH . "\r\n"
            . implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $body);
        try {
            smtp_send($fromEmail, $to, $data);
            return [true, ''];
        } catch (RuntimeException $e) {
            error_log('[MyBlog] SMTP: ' . $e->getMessage());
            return [false, $e->getMessage()];
        }
    }

    if (!function_exists('mail')) {
        return [false, 'Fungsi mail() dinonaktifkan di server. Gunakan SMTP.'];
    }
    $ok = @mail($to, $subjectH, $body, implode("\r\n", $headers), '-f' . $fromEmail);
    if (!$ok) {
        $err = 'mail() gagal. Server mungkin tidak memiliki layanan email; gunakan SMTP.';
        error_log('[MyBlog] ' . $err);
        return [false, $err];
    }
    return [true, ''];
}

/** Konfigurasi SMTP dari pengaturan. */
function smtp_config(): array
{
    $secure = (string) setting('smtp_secure', 'tls');
    return [
        'host'   => trim((string) setting('smtp_host', '')),
        'port'   => (int) setting('smtp_port', $secure === 'ssl' ? 465 : 587),
        'secure' => in_array($secure, ['ssl', 'tls', 'none'], true) ? $secure : 'tls',
        'user'   => (string) setting('smtp_user', ''),
        'pass'   => mb_decrypt_secret((string) setting('smtp_pass', '')),
    ];
}

/** Kirim satu pesan mentah lewat SMTP. Melempar RuntimeException bila gagal. */
function smtp_send(string $from, string $to, string $data): void
{
    $c = smtp_config();
    if ($c['host'] === '') {
        throw new RuntimeException('Host SMTP belum diisi.');
    }
    $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $c['host']]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("Tidak dapat terhubung ke {$c['host']}:{$c['port']} ($errstr). Periksa host/port dan pastikan port keluar tidak diblokir penyedia server.");
    }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): array {
        $msg = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $msg .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ($msg === '') {
            throw new RuntimeException('Server SMTP tidak merespons (waktu habis). Periksa host, port, dan pilihan keamanan.');
        }
        return [(int) substr($msg, 0, 3), trim($msg)];
    };
    $cmd = static function (string $line, array $expect, string $label = '') use ($fp, $read): string {
        fwrite($fp, $line . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $expect, true)) {
            throw new RuntimeException('SMTP ' . ($label ?: strtok($line, ' ')) . ' ditolak: ' . $msg);
        }
        return $msg;
    };

    try {
        [$code, $msg] = $read();
        if ($code !== 220) {
            throw new RuntimeException('Sapaan SMTP tidak valid: ' . $msg);
        }
        $ehlo = (string) (parse_url(canonical_origin(), PHP_URL_HOST) ?: 'localhost');
        $caps = $cmd('EHLO ' . $ehlo, [250]);
        if ($c['secure'] === 'tls') {
            if (stripos($caps, 'STARTTLS') === false) {
                throw new RuntimeException('Server tidak mendukung STARTTLS. Coba keamanan SSL (port 465).');
            }
            $cmd('STARTTLS', [220]);
            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (!@stream_socket_enable_crypto($fp, true, $method)) {
                throw new RuntimeException('Gagal memulai TLS (sertifikat server tidak valid?).');
            }
            $caps = $cmd('EHLO ' . $ehlo, [250]);
        }
        if ($c['user'] !== '') {
            if (stripos($caps, 'AUTH') === false) {
                throw new RuntimeException('Server tidak menawarkan AUTH; periksa pilihan keamanan.');
            }
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($c['user']), [334], 'AUTH (nama pengguna)');
            $cmd(base64_encode($c['pass']), [235], 'AUTH (kata sandi)');
        }
        $cmd('MAIL FROM:<' . $from . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        // Dot-stuffing (RFC 5321 4.5.2)
        $data = preg_replace('/^\./m', '..', $data) ?? $data;
        $cmd($data . "\r\n.", [250], 'DATA');
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/** Bungkus isi email dengan tata letak HTML sederhana. */
function mail_layout(string $title, string $innerHtml): string
{
    $site = e((string) setting('site_title', 'MyBlog'));
    $accent = (string) setting('accent_color', '#4f46e5');
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#4f46e5';
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        . '<title>' . e($title) . '</title></head>'
        . '<body style="margin:0;background:#f4f4f7;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2937">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;background:#fff;border-radius:14px;padding:32px">'
        . '<tr><td style="font-size:18px;font-weight:700;color:' . $accent . ';padding-bottom:16px">' . $site . '</td></tr>'
        . '<tr><td style="font-size:15px;line-height:1.6">' . $innerHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function mail_button(string $href, string $label): string
{
    $accent = (string) setting('accent_color', '#4f46e5');
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#4f46e5';
    return '<p style="margin:24px 0"><a href="' . e($href) . '" style="background:' . $accent
        . ';color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:600;display:inline-block">'
        . e($label) . '</a></p>';
}
