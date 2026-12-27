<?php
/**
 * MyBlog CMS — fungsi inti (database, URL, keamanan, format).
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

/* ------------------------------------------------------------------
 * Konfigurasi & database
 * ---------------------------------------------------------------- */

function mb_config(string $key, mixed $default = null): mixed
{
    return $GLOBALS['MB_CONFIG'][$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = mb_config('db', []);
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $c['host'] ?? 'localhost',
        (int) ($c['port'] ?? 3306),
        $c['name'] ?? ''
    );
    $pdo = new PDO($dsn, (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    return $pdo;
}

/** Nama tabel lengkap dengan prefix, contoh: tbl('posts') => `mb_posts` */
function tbl(string $name): string
{
    $prefix = (string) (mb_config('db')['prefix'] ?? 'mb_');
    return '`' . $prefix . preg_replace('/[^a-z_]/', '', $name) . '`';
}

/**
 * Jalankan query. Penanda {nama} diganti nama tabel berprefix.
 * Contoh: q("SELECT * FROM {posts} WHERE id = ?", [5])
 */
function q(string $sql, array $params = []): PDOStatement
{
    $sql = preg_replace_callback('/\{([a-z_]+)\}/', static fn ($m) => tbl($m[1]), $sql);
    $stmt = db()->prepare($sql);
    $i = 0;
    foreach ($params as $k => $v) {
        $param = is_int($k) ? ++$i : (str_starts_with((string) $k, ':') ? $k : ':' . $k);
        $type = match (true) {
            is_int($v)  => PDO::PARAM_INT,
            is_bool($v) => PDO::PARAM_BOOL,
            $v === null => PDO::PARAM_NULL,
            default     => PDO::PARAM_STR,
        };
        $stmt->bindValue($param, $v, $type);
    }
    $stmt->execute();
    return $stmt;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . tbl($table) . ' (`' . implode('`,`', $cols) . '`) VALUES ('
        . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function db_update(string $table, array $data, int $id): void
{
    if (!$data) {
        return;
    }
    $set = implode(',', array_map(static fn ($c) => "`$c` = ?", array_keys($data)));
    $params = array_values($data);
    $params[] = $id;
    q('UPDATE ' . tbl($table) . " SET $set WHERE id = ?", $params);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ------------------------------------------------------------------
 * Pengaturan situs
 * ---------------------------------------------------------------- */

function setting(string $name, mixed $default = null): mixed
{
    $all = settings_all();
    return array_key_exists($name, $all) && $all[$name] !== '' ? $all[$name] : $default;
}

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q_all('SELECT name, value FROM {settings}') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache;
}

function update_setting(string $name, string $value): void
{
    q('INSERT INTO {settings} (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
}

/* ------------------------------------------------------------------
 * URL
 * ---------------------------------------------------------------- */

function base_path(): string
{
    return rtrim((string) mb_config('base_path', ''), '/');
}

/** URL relatif-root untuk aset / admin. */
function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** URL halaman frontend; mengikuti mode permalink (pretty / index.php/...). */
function route_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    if ($path !== '' && setting('permalink_mode', 'pretty') === 'pathinfo') {
        return url('index.php/' . $path);
    }
    return url($path);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function site_origin(): string
{
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return (is_https() ? 'https' : 'http') . '://' . $host;
}

function abs_url(string $rootRelative): string
{
    if (preg_match('#^https?://#i', $rootRelative)) {
        return $rootRelative;
    }
    return site_origin() . $rootRelative;
}

function asset(string $path): string
{
    $file = MB_ROOT . '/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : MB_VERSION;
    return url($path) . '?v=' . $v;
}

function redirect(string $to, int $code = 302): void
{
    header('Location: ' . $to, true, $code);
    exit;
}

function current_path(): string
{
    return (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
}

/* ------------------------------------------------------------------
 * Keamanan
 * ---------------------------------------------------------------- */

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mb_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('mbsess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() === '' ? '/' : base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** Pastikan sesi berjalan (mis. sebelum menyimpan pesan flash). */
function mb_ensure_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        mb_start_session();
    }
}

function csrf_token(): string
{
    mb_ensure_session();
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Silakan kembali, muat ulang halaman, lalu coba lagi.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function flash(string $message, string $type = 'success'): void
{
    mb_ensure_session();
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/**
 * Pembersih HTML berbasis allowlist untuk isi tulisan.
 * Menghapus script, event handler (onclick dll), javascript: URL, dsb.
 */
function sanitize_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    $allowed = [
        'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'del' => [], 'ins' => [],
        'mark' => [], 'sub' => [], 'sup' => [], 'small' => [], 'abbr' => ['title'], 'kbd' => [],
        'ul' => [], 'ol' => ['start', 'reversed'], 'li' => [],
        'blockquote' => ['cite'], 'pre' => [], 'code' => [], 'q' => ['cite'], 'cite' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
        'figure' => [], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'caption' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
        'iframe' => ['src', 'width', 'height', 'allow', 'allowfullscreen', 'title', 'loading'],
        'video' => ['src', 'controls', 'poster', 'width', 'height'],
        'audio' => ['src', 'controls'], 'source' => ['src', 'type'],
        'details' => [], 'summary' => [],
    ];
    $global = ['class', 'style', 'id'];
    $dropWithContent = ['script', 'style', 'object', 'embed', 'form', 'input', 'button', 'select',
        'textarea', 'link', 'meta', 'base', 'frame', 'frameset', 'applet', 'svg', 'math', 'template', 'noscript'];
    $iframeHosts = ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        'www.google.com', 'maps.google.com', 'open.spotify.com', 'www.instagram.com'];

    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->documentElement;
    if (!$root) {
        return '';
    }

    $safeUrl = static function (string $u, bool $isImg = false): bool {
        $u = trim(html_entity_decode($u, ENT_QUOTES, 'UTF-8'));
        $u = preg_replace('/[\x00-\x20]+/', '', $u) ?? '';
        if ($u === '' || $u[0] === '/' || $u[0] === '#' || $u[0] === '?' || $u[0] === '.') {
            return true;
        }
        if (preg_match('#^(https?:|mailto:|tel:)#i', $u)) {
            return true;
        }
        if ($isImg && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $u)) {
            return true;
        }
        return !preg_match('#^[a-z][a-z0-9+.\-]*:#i', $u); // relatif tanpa skema
    };

    $walk = static function (DOMNode $node) use (&$walk, $allowed, $global, $dropWithContent, $iframeHosts, $safeUrl): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, $dropWithContent, true)) {
                $node->removeChild($child);
                continue;
            }
            if (!isset($allowed[$tag])) {
                $walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $val = $attr->nodeValue ?? '';
                $ok = in_array($name, $allowed[$tag], true) || in_array($name, $global, true);
                if ($ok && in_array($name, ['href', 'src', 'cite', 'poster'], true)) {
                    $ok = $safeUrl($val, $tag === 'img');
                }
                if ($ok && $name === 'style') {
                    $ok = (bool) preg_match('/^\s*(text-align\s*:\s*(left|right|center|justify)\s*;?\s*)$/i', $val);
                }
                if (!$ok) {
                    $child->removeAttribute($attr->nodeName);
                }
            }
            if ($tag === 'iframe') {
                $host = strtolower((string) parse_url($child->getAttribute('src'), PHP_URL_HOST));
                $scheme = strtolower((string) parse_url($child->getAttribute('src'), PHP_URL_SCHEME));
                if ($scheme !== 'https' || !in_array($host, $iframeHosts, true)) {
                    $node->removeChild($child);
                    continue;
                }
                $child->setAttribute('loading', 'lazy');
            }
            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $walk($child);
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return trim($out);
}

/* ------------------------------------------------------------------
 * Teks & format
 * ---------------------------------------------------------------- */

function slugify(string $text, string $fallback = 'item'): string
{
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    if (function_exists('transliterator_transliterate')) {
        $t = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
        $text = $t === false ? $text : $t;
    } else {
        $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $text = $conv === false ? $text : $conv;
    }
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    $text = substr($text, 0, 180);
    return $text !== '' ? rtrim($text, '-') : $fallback;
}

function plain_text(string $html): string
{
    $text = preg_replace('/<(br|\/p|\/h[1-6]|\/li|\/div)[^>]*>/i', ' ', $html) ?? $html;
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
}

function str_limit(string $text, int $chars = 160, string $end = '…'): string
{
    if (mb_strlen($text) <= $chars) {
        return $text;
    }
    $cut = mb_substr($text, 0, $chars);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $chars * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, " ,.;:") . $end;
}

function reading_time(string $html): int
{
    $words = count(preg_split('/\s+/u', plain_text($html), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    return max(1, (int) ceil($words / 200));
}

function format_date(?string $datetime, bool $withTime = false): string
{
    if (!$datetime) {
        return '';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'];
    $out = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    return $withTime ? $out . ', ' . date('H:i', $ts) : $out;
}

function time_ago(?string $datetime): string
{
    $ts = $datetime ? strtotime($datetime) : false;
    if ($ts === false) {
        return '';
    }
    $diff = time() - $ts;
    return match (true) {
        $diff < 60       => 'baru saja',
        $diff < 3600     => floor($diff / 60) . ' menit lalu',
        $diff < 86400    => floor($diff / 3600) . ' jam lalu',
        $diff < 604800   => floor($diff / 86400) . ' hari lalu',
        default          => format_date($datetime),
    };
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $i = mb_strtoupper(mb_substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $i .= mb_strtoupper(mb_substr(end($parts), 0, 1));
    }
    return $i;
}

/** Warna HSL stabil dari string (untuk avatar & placeholder gambar). */
function color_from(string $seed): int
{
    return (int) (hexdec(substr(md5($seed), 0, 4)) % 360);
}

function gravatar(string $email, int $size = 80): string
{
    return 'https://www.gravatar.com/avatar/' . md5(strtolower(trim($email))) . '?s=' . $size . '&d=identicon';
}

/**
 * Hitung paginasi.
 * @return array{page:int,pages:int,offset:int,limit:int,total:int}
 */
function paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'limit' => $perPage, 'total' => $total];
}

function human_size(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $size = (float) $bytes;
    while ($size >= 1024 && $i < count($units) - 1) {
        $size /= 1024;
        $i++;
    }
    return round($size, $i ? 1 : 0) . ' ' . $units[$i];
}

/** "50M" (php.ini) -> byte; 0 = tanpa batas. */
function ini_bytes(string $v): int
{
    $v = trim($v);
    $n = (int) $v;
    return $n * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($v, -1))] ?? 1);
}

function json_response(mixed $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function social_links(): array
{
    $out = [];
    foreach (['facebook', 'instagram', 'x', 'youtube', 'tiktok', 'linkedin', 'github'] as $k) {
        $v = (string) setting('social_' . $k, '');
        if ($v !== '' && preg_match('#^https?://#i', $v)) {
            $out[$k] = $v;
        }
    }
    return $out;
}

function nav_menu(): array
{
    $items = json_decode((string) setting('menu', '[]'), true);
    if (!is_array($items)) {
        return [];
    }
    $out = [];
    foreach ($items as $it) {
        if (!empty($it['label']) && isset($it['url'])) {
            $u = (string) $it['url'];
            if (!preg_match('#^(https?:)?//#i', $u) && !str_starts_with($u, '#') && !str_starts_with($u, 'mailto:')) {
                $u = route_url($u);
            }
            if (preg_match('#^\s*javascript:#i', $u)) {
                continue;
            }
            $out[] = ['label' => (string) $it['label'], 'url' => $u, 'new_tab' => !empty($it['new_tab'])];
        }
    }
    return $out;
}
