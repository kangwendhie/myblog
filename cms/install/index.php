<?php
/**
 * MyBlog CMS — Wizard instalasi.
 * Buka http://domain-anda/install/ setelah file diunggah.
 */
declare(strict_types=1);

define('MB_INSTALLER', true);
define('MB_ROOT', dirname(__DIR__));
const MB_MIN_PHP = '8.0.0';

ini_set('display_errors', '0');
error_reporting(E_ALL);
session_name('mbinstall');
session_start();

$configFile = MB_ROOT . '/app/config.php';
$basePath = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))), '/');
if ($basePath === '.') {
    $basePath = '';
}

function h(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/* ---------------- Pemeriksaan kebutuhan server ---------------- */
function requirements(): array
{
    $w = static fn (string $d) => is_dir(MB_ROOT . '/' . $d) && is_writable(MB_ROOT . '/' . $d);
    return [
        ['PHP ' . MB_MIN_PHP . ' atau lebih baru (terpasang: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, MB_MIN_PHP, '>='), true],
        ['Ekstensi PDO MySQL (pdo_mysql)', extension_loaded('pdo_mysql'), true],
        ['Ekstensi mbstring', extension_loaded('mbstring'), true],
        ['Ekstensi DOM / libxml (sanitasi HTML)', extension_loaded('dom') && class_exists('DOMDocument'), true],
        ['Ekstensi JSON', function_exists('json_encode'), true],
        ['Ekstensi GD (thumbnail gambar)', extension_loaded('gd'), false],
        ['Ekstensi zip (backup)', extension_loaded('zip'), false],
        ['Ekstensi intl (slug untuk huruf non-latin)', extension_loaded('intl'), false],
        ['Ekstensi exif (rotasi foto ponsel)', extension_loaded('exif'), false],
        ['Folder app/ dapat ditulis (untuk config.php)', $w('app'), true],
        ['Folder uploads/ dapat ditulis', $w('uploads'), true],
        ['Folder storage/ dapat ditulis', $w('storage'), true],
    ];
}

$step = $_GET['step'] ?? 'check';
$errors = [];
$old = $_POST;

if (is_file($configFile) && $step !== 'done') {
    $step = 'installed';
}

/* ---------------- Proses instalasi ---------------- */
if ($step === 'setup' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sesi kedaluwarsa, silakan kirim ulang formulir.';
    }
    $f = static fn (string $k, string $d = '') => trim((string) ($_POST[$k] ?? $d));
    $db = [
        'host'   => $f('db_host', 'localhost'),
        'port'   => (int) $f('db_port', '3306'),
        'name'   => $f('db_name'),
        'user'   => $f('db_user'),
        'pass'   => (string) ($_POST['db_pass'] ?? ''),
        'prefix' => $f('db_prefix', 'mb_'),
    ];
    $site = [
        'title'    => $f('site_title', 'MyBlog'),
        'tagline'  => $f('site_tagline'),
        'username' => $f('admin_user'),
        'email'    => $f('admin_email'),
        'name'     => $f('admin_name'),
        'password' => (string) ($_POST['admin_pass'] ?? ''),
        'password2'=> (string) ($_POST['admin_pass2'] ?? ''),
        'permalink'=> in_array($f('permalink_mode'), ['pretty', 'pathinfo'], true) ? $f('permalink_mode') : 'pretty',
        'sample'   => !empty($_POST['sample_content']),
    ];

    foreach (requirements() as [$label, $ok, $required]) {
        if ($required && !$ok) {
            $errors[] = 'Kebutuhan belum terpenuhi: ' . $label;
        }
    }
    if ($db['name'] === '' || $db['user'] === '') {
        $errors[] = 'Nama database dan pengguna database wajib diisi.';
    }
    if (!preg_match('/^[a-z][a-z0-9_]{0,19}$/', $db['prefix'])) {
        $errors[] = 'Prefix tabel hanya boleh huruf kecil, angka, dan garis bawah (contoh: mb_).';
    }
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,60}$/', $site['username'])) {
        $errors[] = 'Nama pengguna admin 3–60 karakter (huruf, angka, titik, minus, garis bawah).';
    }
    if (!filter_var($site['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email admin tidak valid.';
    }
    if (mb_strlen($site['password']) < 8) {
        $errors[] = 'Kata sandi admin minimal 8 karakter.';
    } elseif ($site['password'] !== $site['password2']) {
        $errors[] = 'Konfirmasi kata sandi tidak cocok.';
    }

    $pdo = null;
    if (!$errors) {
        $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        try {
            $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], $opts);
        } catch (PDOException $e) {
            // Database belum ada? coba buat (hanya jika user punya hak CREATE).
            if ((int) ($e->errorInfo[1] ?? 0) === 1049 || str_contains($e->getMessage(), '1049')) {
                try {
                    $tmp = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'], $opts);
                    $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $db['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], $opts);
                } catch (PDOException $e2) {
                    $errors[] = 'Database "' . $db['name'] . '" tidak ditemukan dan tidak dapat dibuat: ' . $e2->getMessage();
                }
            } else {
                $errors[] = 'Gagal terhubung ke database: ' . $e->getMessage();
            }
        }
    }

    if (!$errors && $pdo) {
        $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote(str_replace('_', '\\_', $db['prefix']) . 'settings'))->fetchColumn();
        if ($exists) {
            $errors[] = 'Tabel dengan prefix "' . $db['prefix'] . '" sudah ada di database ini. Gunakan prefix lain atau database kosong.';
        }
    }

    if (!$errors && $pdo) {
        try {
            $p = $db['prefix'];
            foreach (require __DIR__ . '/schema.php' as $sql) {
                $pdo->exec(str_replace('{p}', $p, $sql));
            }
            require_once MB_ROOT . '/app/page-cache.php';
            require MB_ROOT . '/app/migrations.php';
            foreach (mb_migrations() as $statements) {
                foreach ($statements as $step) {
                    mb_run_migration_step($pdo, $p, $step);
                }
            }
            date_default_timezone_set('Asia/Jakarta');
            $now = date('Y-m-d H:i:s');

            $st = $pdo->prepare("INSERT INTO `{$p}users` (username, email, password, display_name, role, bio, created_at) VALUES (?,?,?,?,?,?,?)");
            $st->execute([$site['username'], $site['email'], password_hash($site['password'], PASSWORD_DEFAULT),
                $site['name'] !== '' ? $site['name'] : $site['username'], 'admin', 'Penulis dan pengelola situs ini.', $now]);
            $adminId = (int) $pdo->lastInsertId();

            $pdo->prepare("INSERT INTO `{$p}terms` (type, name, slug, description) VALUES ('category','Umum','umum','Tulisan umum')")->execute();
            $catId = (int) $pdo->lastInsertId();

            $settings = [
                'site_title'          => $site['title'] !== '' ? $site['title'] : 'MyBlog',
                'site_tagline'        => $site['tagline'] !== '' ? $site['tagline'] : 'Cerita, ide, dan catatan terbaru',
                'site_description'    => 'Blog modern yang dibangun dengan MyBlog CMS.',
                'site_language'       => 'id',
                'timezone'            => 'Asia/Jakarta',
                'posts_per_page'      => '9',
                'permalink_mode'      => $site['permalink'],
                'accent_color'        => '#4f46e5',
                'show_hero'           => '1',
                'default_theme_mode'  => 'auto',
                'comments_enabled'    => '1',
                'comments_moderation' => '1',
                'max_upload_mb'       => '8',
                'footer_text'         => '© {year} ' . ($site['title'] !== '' ? $site['title'] : 'MyBlog') . '. Dibuat dengan MyBlog CMS.',
                'menu'                => json_encode([
                    ['label' => 'Beranda', 'url' => '/'],
                    ['label' => 'Tentang', 'url' => 'tentang'],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'site_url'            => ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' ? 'https' : 'http')
                    . '://' . preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')),
                'installed_at'        => $now,
                'db_version'          => (string) MB_DB_VERSION,
            ];
            $st = $pdo->prepare("INSERT INTO `{$p}settings` (name, value) VALUES (?, ?)");
            foreach ($settings as $k => $v) {
                $st->execute([$k, $v]);
            }

            if ($site['sample']) {
                $content = '<p>Selamat datang! Ini adalah tulisan pertama Anda di <strong>MyBlog CMS</strong>. '
                    . 'Edit atau hapus tulisan ini melalui dasbor admin, lalu mulailah menulis.</p>'
                    . '<h2>Apa yang bisa dilakukan?</h2><ul><li>Menulis tulisan dan halaman dengan editor visual</li>'
                    . '<li>Mengatur kategori, tag, dan gambar unggulan</li><li>Mengelola komentar dengan moderasi</li>'
                    . '<li>Mengubah warna aksen, logo, menu, dan tautan sosial</li></ul>'
                    . '<blockquote>Tulisan yang baik dimulai dari satu kalimat. Tulis kalimat itu sekarang.</blockquote>'
                    . '<p>Selamat menulis!</p>';
                $st = $pdo->prepare("INSERT INTO `{$p}posts` (type, title, slug, content, excerpt, status, author_id, allow_comments, is_featured, template, published_at, created_at, updated_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $st->execute(['post', 'Halo dunia! Selamat datang di MyBlog', 'halo-dunia', $content,
                    'Tulisan pertama Anda. Edit atau hapus, lalu mulailah menulis.', 'published', $adminId, 1, 1, 'default', $now, $now, $now]);
                $postId = (int) $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO `{$p}post_terms` (post_id, term_id) VALUES (?, ?)")->execute([$postId, $catId]);
                $pdo->prepare("INSERT INTO `{$p}comments` (post_id, author_name, author_email, content, status, created_at) VALUES (?,?,?,?,?,?)")
                    ->execute([$postId, 'Pembaca Pertama', 'pembaca@example.com', 'Selamat atas blog barunya! Ditunggu tulisan berikutnya.', 'approved', $now]);

                $st->execute(['page', 'Tentang', 'tentang',
                    '<p>Ini adalah halaman <strong>Tentang</strong>. Ceritakan siapa Anda, apa yang Anda tulis, dan bagaimana pembaca dapat menghubungi Anda.</p>',
                    '', 'published', $adminId, 0, 0, 'default', $now, $now, $now]);
            }

            $config = [
                'db'        => $db,
                'base_path' => $basePath,
                'app_key'   => bin2hex(random_bytes(32)),
                'debug'     => false,
            ];
            $php = "<?php\n// Dibuat otomatis oleh installer MyBlog CMS pada {$now}.\n// JANGAN bagikan file ini.\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents($configFile, $php, LOCK_EX) === false) {
                throw new RuntimeException('Tidak dapat menulis app/config.php. Pastikan folder app/ dapat ditulis oleh PHP (user www).');
            }
            @chmod($configFile, 0640);
            @file_put_contents(MB_ROOT . '/storage/installed.lock', $now);

            $_SESSION['installed_admin'] = $site['username'];
            header('Location: ?step=done');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Instalasi gagal: ' . $e->getMessage();
        }
    }
}

$reqs = requirements();
$reqOk = !array_filter($reqs, static fn ($r) => $r[2] && !$r[1]);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Instalasi MyBlog CMS</title>
<style>
:root{--a:#4f46e5;--bg:#f5f6fb;--card:#fff;--tx:#1e2235;--mu:#6b7190;--bd:#e4e6f0;--ok:#16a34a;--bad:#dc2626;--warn:#d97706}
*{box-sizing:border-box}body{margin:0;font:15px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--tx)}
.wrap{max-width:760px;margin:48px auto;padding:0 20px}
.brand{display:flex;align-items:center;gap:12px;margin-bottom:24px}
.logo{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,var(--a),#ec4899);display:grid;place-items:center;color:#fff;font-weight:800;font-size:20px}
.brand h1{font-size:22px;margin:0}.brand small{color:var(--mu)}
.card{background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:28px;box-shadow:0 10px 30px -18px rgba(30,34,53,.25);margin-bottom:20px}
h2{margin:0 0 6px;font-size:19px}p.lead{color:var(--mu);margin:0 0 20px}
.steps{display:flex;gap:8px;margin-bottom:20px}.steps span{flex:1;height:5px;border-radius:9px;background:var(--bd)}.steps span.on{background:var(--a)}
table{width:100%;border-collapse:collapse}td{padding:9px 4px;border-bottom:1px solid var(--bd)}td:last-child{text-align:right;font-weight:600;white-space:nowrap}
.ok{color:var(--ok)}.bad{color:var(--bad)}.warn{color:var(--warn)}
fieldset{border:0;padding:0;margin:0 0 22px}legend{font-weight:700;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:var(--mu);margin-bottom:12px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}@media(max-width:600px){.grid{grid-template-columns:1fr}}
label{display:block;font-weight:600;font-size:14px;margin-bottom:5px}label small{font-weight:400;color:var(--mu)}
input,select{width:100%;padding:11px 13px;border:1px solid var(--bd);border-radius:10px;font:inherit;background:#fff}
input:focus,select:focus{outline:2px solid color-mix(in srgb,var(--a) 35%,transparent);border-color:var(--a)}
.check{display:flex;gap:8px;align-items:center;font-weight:500}.check input{width:auto}
.btn{display:inline-flex;align-items:center;gap:8px;background:var(--a);color:#fff;border:0;padding:12px 22px;border-radius:10px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn[disabled]{opacity:.5;cursor:not-allowed}.btn.ghost{background:transparent;color:var(--a);border:1px solid var(--bd)}
.alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.alert.info{background:#eef2ff;color:#3730a3;border-color:#c7d2fe}.alert.success{background:#f0fdf4;color:#166534;border-color:#bbf7d0}
code{background:#eef0f7;padding:2px 6px;border-radius:6px;font-size:13px}
.muted{color:var(--mu);font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <div class="brand"><div class="logo">M</div><div><h1>MyBlog CMS</h1><small>Wizard instalasi · PHP 8 · MySQL/MariaDB</small></div></div>

<?php if ($step === 'installed'): ?>
  <div class="card">
    <h2>MyBlog sudah terpasang</h2>
    <p class="lead">File <code>app/config.php</code> sudah ada, sehingga installer dinonaktifkan demi keamanan.</p>
    <div class="alert info">Untuk instal ulang, hapus <code>app/config.php</code> dan tabel database terlebih dahulu. Disarankan menghapus folder <code>install/</code> setelah instalasi.</div>
    <a class="btn" href="<?= h($basePath) ?>/">Buka situs</a>
    <a class="btn ghost" href="<?= h($basePath) ?>/admin/">Masuk ke admin</a>
  </div>

<?php elseif ($step === 'done'): ?>
  <div class="steps"><span class="on"></span><span class="on"></span><span class="on"></span></div>
  <div class="card">
    <h2>🎉 Instalasi berhasil!</h2>
    <p class="lead">Situs Anda siap digunakan. Masuk dengan akun admin <strong><?= h($_SESSION['installed_admin'] ?? '') ?></strong>.</p>
    <div class="alert success"><strong>Langkah keamanan penting:</strong> hapus folder <code>install/</code> dari server (File Manager aaPanel → klik kanan → Delete).</div>
    <a class="btn" href="<?= h($basePath) ?>/admin/">Masuk ke dasbor</a>
    <a class="btn ghost" href="<?= h($basePath) ?>/">Lihat situs</a>
  </div>

<?php elseif ($step === 'setup'): ?>
  <div class="steps"><span class="on"></span><span class="on"></span><span></span></div>
  <form class="card" method="post" action="?step=setup" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
    <h2>Konfigurasi situs</h2>
    <p class="lead">Masukkan data database yang Anda buat di aaPanel (menu <em>Databases → Add database</em>).</p>
    <?php foreach ($errors as $err): ?><div class="alert"><?= h($err) ?></div><?php endforeach; ?>

    <fieldset>
      <legend>Database MySQL / MariaDB</legend>
      <div class="grid">
        <div><label>Nama database</label><input name="db_name" required value="<?= h($old['db_name'] ?? '') ?>" placeholder="myblog"></div>
        <div><label>Pengguna database</label><input name="db_user" required value="<?= h($old['db_user'] ?? '') ?>" placeholder="myblog"></div>
        <div><label>Kata sandi database</label><input name="db_pass" type="password" value="<?= h($old['db_pass'] ?? '') ?>"></div>
        <div><label>Host <small>(aaPanel: localhost)</small></label><input name="db_host" value="<?= h($old['db_host'] ?? 'localhost') ?>"></div>
        <div><label>Port</label><input name="db_port" value="<?= h($old['db_port'] ?? '3306') ?>" inputmode="numeric"></div>
        <div><label>Prefix tabel</label><input name="db_prefix" value="<?= h($old['db_prefix'] ?? 'mb_') ?>"></div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Informasi situs</legend>
      <div class="grid">
        <div><label>Judul situs</label><input name="site_title" required value="<?= h($old['site_title'] ?? 'MyBlog') ?>"></div>
        <div><label>Slogan</label><input name="site_tagline" value="<?= h($old['site_tagline'] ?? '') ?>" placeholder="Cerita, ide, dan catatan terbaru"></div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Akun administrator</legend>
      <div class="grid">
        <div><label>Nama pengguna</label><input name="admin_user" required value="<?= h($old['admin_user'] ?? '') ?>" placeholder="admin"></div>
        <div><label>Nama tampilan</label><input name="admin_name" value="<?= h($old['admin_name'] ?? '') ?>" placeholder="Nama Anda"></div>
        <div style="grid-column:1/-1"><label>Email</label><input name="admin_email" type="email" required value="<?= h($old['admin_email'] ?? '') ?>"></div>
        <div><label>Kata sandi <small>(min. 8 karakter)</small></label><input name="admin_pass" type="password" required minlength="8"></div>
        <div><label>Ulangi kata sandi</label><input name="admin_pass2" type="password" required minlength="8"></div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Permalink</legend>
      <label>Format URL</label>
      <select name="permalink_mode" id="permalink">
        <option value="pretty">Cantik — domain.com/judul-tulisan (butuh URL Rewrite)</option>
        <option value="pathinfo">Tanpa rewrite — domain.com/index.php/judul-tulisan</option>
      </select>
      <p class="muted" id="rwstatus">Memeriksa URL rewrite…</p>
      <label class="check"><input type="checkbox" name="sample_content" value="1" checked> Buat konten contoh (tulisan, halaman, komentar)</label>
    </fieldset>

    <button class="btn" type="submit">Pasang sekarang →</button>
  </form>
  <script>
  (function(){
    var s=document.getElementById('rwstatus'),sel=document.getElementById('permalink');
    var preset=<?= json_encode($old['permalink_mode'] ?? '') ?>;
    if(preset){sel.value=preset;}
    fetch(<?= json_encode($basePath . '/mb-rewrite-check') ?>,{cache:'no-store'}).then(function(r){return r.text()}).then(function(t){
      if(t.trim()==='MB_REWRITE_OK'){s.innerHTML='✅ URL rewrite aktif. Permalink cantik dapat digunakan.';s.className='muted ok';if(!preset)sel.value='pretty';}
      else throw 0;
    }).catch(function(){s.innerHTML='⚠️ URL rewrite belum aktif. Atur di aaPanel: <em>Website → Conf → URL rewrite</em> (lihat README), atau pilih mode tanpa rewrite.';s.className='muted warn';if(!preset)sel.value='pathinfo';});
  })();
  </script>

<?php else: ?>
  <div class="steps"><span class="on"></span><span></span><span></span></div>
  <div class="card">
    <h2>Pemeriksaan server</h2>
    <p class="lead">Memastikan server aaPanel Anda siap menjalankan MyBlog CMS.</p>
    <table>
      <?php foreach ($reqs as [$label, $ok, $required]): ?>
        <tr><td><?= h($label) ?><?= $required ? '' : ' <span class="muted">(opsional)</span>' ?></td>
          <td class="<?= $ok ? 'ok' : ($required ? 'bad' : 'warn') ?>"><?= $ok ? '✓ OK' : ($required ? '✗ Gagal' : '! Tidak ada') ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php if (!$reqOk): ?>
      <div class="alert" style="margin-top:18px">
        Perbaiki item yang gagal terlebih dahulu. Di aaPanel: <em>App Store → PHP 8.x → Setting → Install extensions</em> untuk ekstensi,
        dan jalankan <code>chown -R www:www /www/wwwroot/domain-anda</code> untuk izin folder.
      </div>
    <?php endif; ?>
    <p style="margin-top:20px">
      <?php if ($reqOk): ?><a class="btn" href="?step=setup">Lanjutkan →</a>
      <?php else: ?><a class="btn" href="?">Periksa ulang</a><?php endif; ?>
    </p>
  </div>
<?php endif; ?>
  <p class="muted" style="text-align:center">MyBlog CMS · Dirancang untuk aaPanel (Nginx/Apache) &amp; PHP 8</p>
</div>
</body>
</html>
