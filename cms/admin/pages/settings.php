<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;

$tab = in_array($_GET['tab'] ?? '', ['general', 'appearance', 'menu', 'reading', 'email', 'advanced', 'performance', 'system'], true) ? (string) $_GET['tab'] : 'general';

$fields = [
    'general'    => ['site_title', 'site_tagline', 'site_description', 'site_url', 'timezone', 'site_language'],
    'appearance' => ['accent_color', 'default_theme_mode', 'logo_media_id', 'favicon_media_id', 'footer_text',
        'social_facebook', 'social_instagram', 'social_x', 'social_youtube', 'social_tiktok', 'social_linkedin', 'social_github'],
    'menu'       => ['menu'],
    'reading'    => ['posts_per_page', 'show_hero', 'comments_enabled', 'comments_moderation'],
    'email'      => ['mail_driver', 'mail_from_email', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass'],
    'advanced'   => ['permalink_mode', 'max_upload_mb', 'header_code', 'footer_code'],
];
$checkboxes = ['show_hero', 'comments_enabled', 'comments_moderation'];

if (is_post() && $tab === 'performance') {
    if (($_POST['action'] ?? '') === 'purge') {
        $n = mb_page_cache_purge();
        flash("Cache dibersihkan ($n halaman).");
    } else {
        $ttl = (int) ($_POST['cache_ttl'] ?? 600);
        $ttl = in_array($ttl, [300, 600, 1800, 3600], true) ? $ttl : 600;
        if (mb_pc_config_write(isset($_POST['cache_enabled']), $ttl)) {
            flash('Pengaturan performa disimpan.');
        } else {
            flash('Gagal menulis storage/cache/page-cache.json. Periksa izin folder storage/.', 'error');
        }
    }
    redirect(admin_url('settings', ['tab' => 'performance']));
}

if (is_post() && $tab === 'email' && ($_POST['action'] ?? '') === 'test') {
    $to = trim((string) ($_POST['test_to'] ?? '')) ?: (string) $me['email'];
    [$ok, $err] = send_mail($to, 'Email uji — ' . setting('site_title', 'MyBlog'),
        "Halo!\n\nIni email uji dari " . setting('site_title', 'MyBlog') . ". Jika Anda menerimanya, pengaturan email sudah benar.\n",
        mail_layout('Email uji', '<p>Halo!</p><p>Ini email uji dari <strong>' . e((string) setting('site_title', 'MyBlog'))
            . '</strong>. Jika Anda menerimanya, pengaturan email sudah benar. 🎉</p>'));
    flash($ok ? "Email uji terkirim ke $to. Periksa kotak masuk (dan folder Spam)." : 'Gagal mengirim: ' . $err, $ok ? 'success' : 'error');
    redirect(admin_url('settings', ['tab' => 'email']));
}

if (is_post() && isset($fields[$tab])) {
    $errors = [];
    foreach ($fields[$tab] as $f) {
        $v = in_array($f, $checkboxes, true) ? (isset($_POST[$f]) ? '1' : '0') : trim((string) ($_POST[$f] ?? ''));
        switch ($f) {
            case 'site_title':
                if ($v === '') {
                    $errors[] = 'Judul situs wajib diisi.';
                    continue 2;
                }
                $v = mb_substr(strip_tags($v), 0, 120);
                break;
            case 'site_tagline':
            case 'site_description':
            case 'footer_text':
                $v = mb_substr(strip_tags($v), 0, 500);
                break;
            case 'site_url':
                $v = rtrim($v, '/');
                if ($v !== '' && !preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+$#', $v)) {
                    $errors[] = 'Alamat situs harus berupa domain saja, mis. https://blog.domainanda.com (tanpa path; subfolder diatur otomatis).';
                    continue 2;
                }
                break;
            case 'mail_driver':
                $v = $v === 'smtp' ? 'smtp' : 'mail';
                break;
            case 'mail_from_email':
                if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Email pengirim tidak valid.';
                    continue 2;
                }
                break;
            case 'mail_from_name':
            case 'smtp_user':
                $v = mb_substr(str_replace(["\r", "\n"], '', $v), 0, 190);
                break;
            case 'smtp_host':
                $v = preg_replace('/[^A-Za-z0-9.\-]/', '', $v) ?? '';
                break;
            case 'smtp_port':
                $v = (string) max(1, min(65535, (int) $v ?: 587));
                break;
            case 'smtp_secure':
                $v = in_array($v, ['tls', 'ssl', 'none'], true) ? $v : 'tls';
                break;
            case 'smtp_pass':
                $raw = (string) ($_POST['smtp_pass'] ?? '');
                if (isset($_POST['smtp_pass_clear'])) {
                    $v = '';
                } elseif ($raw === '') {
                    continue 2; // kosong = tidak diubah
                } else {
                    $v = mb_encrypt_secret($raw);
                }
                break;
            case 'timezone':
                $v = in_array($v, timezone_identifiers_list(), true) ? $v : 'Asia/Jakarta';
                break;
            case 'site_language':
                $v = preg_match('/^[a-z]{2}(-[A-Z]{2})?$/', $v) ? $v : 'id';
                break;
            case 'accent_color':
                $v = preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : '#4f46e5';
                break;
            case 'default_theme_mode':
                $v = in_array($v, ['auto', 'light', 'dark'], true) ? $v : 'auto';
                break;
            case 'logo_media_id':
            case 'favicon_media_id':
                $v = (string) max(0, (int) $v);
                break;
            case 'posts_per_page':
                $v = (string) max(1, min(50, (int) $v));
                break;
            case 'max_upload_mb':
                $v = (string) max(1, min(256, (int) $v));
                break;
            case 'permalink_mode':
                $v = $v === 'pathinfo' ? 'pathinfo' : 'pretty';
                break;
            case 'menu':
                $items = json_decode($v, true);
                $clean = [];
                foreach (is_array($items) ? $items : [] as $it) {
                    $label = mb_substr(trim(strip_tags((string) ($it['label'] ?? ''))), 0, 60);
                    $link = trim((string) ($it['url'] ?? ''));
                    if ($label === '' || $link === '' || preg_match('#^\s*(javascript|data|vbscript):#i', $link)) {
                        continue;
                    }
                    $clean[] = ['label' => $label, 'url' => mb_substr($link, 0, 500), 'new_tab' => !empty($it['new_tab'])];
                }
                $v = json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                break;
            default:
                if (str_starts_with($f, 'social_') && $v !== '' && !preg_match('#^https?://#i', $v)) {
                    $errors[] = 'Tautan sosial harus diawali https://';
                    continue 2;
                }
        }
        update_setting($f, (string) $v);
    }
    foreach ($errors as $er) {
        flash($er, 'error');
    }
    if (!$errors) {
        flash('Pengaturan disimpan.');
    }
    redirect(admin_url('settings', ['tab' => $tab]));
}

$s = settings_all(true);
$val = static fn (string $k, string $d = '') => (string) ($s[$k] ?? $d);
$mediaThumb = static function (int $id): ?string {
    $m = $id ? q_one('SELECT * FROM {media} WHERE id = ?', [$id]) : null;
    return $m ? media_url($m, true) : null;
};
$tabs = ['general' => 'Umum', 'appearance' => 'Tampilan', 'menu' => 'Menu', 'reading' => 'Membaca & komentar', 'email' => 'Email', 'advanced' => 'Lanjutan', 'performance' => 'Performa', 'system' => 'Info sistem'];

admin_header('Pengaturan', 'settings');
?>
<nav class="tabs tabs-lg">
  <?php foreach ($tabs as $k => $l): ?><a href="<?= e(admin_url('settings', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'performance'): ?>
  <?php
  $pc = mb_pc_config();
  $pcs = mb_page_cache_stats();
  $pending = mb_pending_image_count();
  $webpOk = extension_loaded('gd') && mb_webp_supported();
  $cacheWritable = is_dir(MB_ROOT . '/storage') && is_writable(MB_ROOT . '/storage');
  ?>
  <div class="grid-2">
    <section class="panel">
      <div class="panel-head"><h3>Cache halaman</h3></div>
      <p class="muted small">Pengunjung yang tidak login menerima halaman HTML siap saji tanpa query database,
        sehingga situs tetap cepat walau ramai. Cache dibersihkan otomatis setiap kali Anda menyimpan sesuatu di panel admin
        dan saat komentar baru terbit. Tulisan terjadwal muncul paling lambat setelah masa simpan berakhir.</p>
      <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <label class="check span-2"><input type="checkbox" name="cache_enabled" value="1" <?= $pc['enabled'] ? 'checked' : '' ?>> Aktifkan cache halaman</label>
        <label class="field"><span>Masa simpan</span>
          <select name="cache_ttl">
            <?php foreach ([300 => '5 menit', 600 => '10 menit', 1800 => '30 menit', 3600 => '1 jam'] as $sec => $label): ?>
              <option value="<?= $sec ?>" <?= $pc['ttl'] === $sec ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select></label>
        <div></div>
        <div class="span-2"><button class="btn" type="submit">Simpan</button></div>
      </form>
      <table class="kv" style="margin-top:20px">
        <tr><th>Status</th><td><?= $pc['enabled'] ? badge('Aktif', 'success') : badge('Nonaktif', 'warning') ?></td></tr>
        <tr><th>Halaman tersimpan</th><td><?= (int) $pcs['files'] ?> (<?= e(human_size($pcs['bytes'])) ?>)</td></tr>
        <tr><th>Folder storage/ dapat ditulis</th><td><?= $cacheWritable ? 'Ya' : badge('TIDAK', 'warning') ?></td></tr>
      </table>
      <form method="post" class="form-actions">
        <?= csrf_field() ?><input type="hidden" name="action" value="purge">
        <button class="btn btn-ghost" type="submit">Bersihkan cache sekarang</button>
      </form>
    </section>
    <section class="panel">
      <div class="panel-head"><h3>Gambar responsif &amp; WebP</h3></div>
      <p class="muted small">Setiap gambar yang diunggah dibuatkan beberapa ukuran (720px, 1200px, asli) dan salinan WebP
        yang lebih ringan. Browser memilih ukuran yang paling pas dengan layar pengunjung, juga untuk gambar di dalam isi tulisan.</p>
      <table class="kv">
        <tr><th>Dukungan WebP (GD)</th><td><?= $webpOk ? badge('Tersedia', 'success') : badge('Tidak tersedia', 'warning') ?></td></tr>
        <tr><th>Gambar lama belum dioptimalkan</th><td data-optimize-count><?= $pending ?></td></tr>
      </table>
      <?php if (!$webpOk): ?>
        <p class="muted small">Tanpa WebP, ukuran responsif tetap dibuat dalam format aslinya. Aktifkan GD dengan dukungan WebP di aaPanel: App Store → PHP 8.x → Setting → Install extensions.</p>
      <?php endif; ?>
      <div class="form-actions">
        <button class="btn btn-ghost" type="button" data-optimize <?= $pending ? '' : 'disabled' ?>>Optimalkan gambar lama</button>
        <span class="muted small" data-optimize-status></span>
      </div>
    </section>
  </div>
<?php elseif ($tab === 'system'): ?>
  <?php
  $ext = ['pdo_mysql', 'mbstring', 'dom', 'gd', 'intl', 'exif', 'fileinfo', 'opcache' => 'Zend OPcache'];
  $dbv = (string) q_val('SELECT VERSION()');
  $rows = [
      'Versi MyBlog CMS' => MB_VERSION,
      'Versi PHP' => PHP_VERSION . ' (' . PHP_SAPI . ')',
      'Database' => $dbv,
      'Server' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? '-'),
      'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
      'post_max_size' => (string) ini_get('post_max_size'),
      'memory_limit' => (string) ini_get('memory_limit'),
      'max_execution_time' => ini_get('max_execution_time') . ' detik',
      'Zona waktu' => date_default_timezone_get() . ' (' . date('d M Y H:i') . ')',
      'Folder uploads dapat ditulis' => is_writable(MB_ROOT . '/uploads') ? 'Ya' : 'TIDAK',
      'Folder install/ masih ada' => is_dir(MB_ROOT . '/install') ? 'Ya — sebaiknya dihapus!' : 'Tidak (aman)',
      'Base path' => base_path() === '' ? '/' : base_path(),
  ];
  ?>
  <div class="grid-2">
    <section class="panel">
      <div class="panel-head"><h3>Lingkungan server</h3></div>
      <table class="kv"><?php foreach ($rows as $k => $v): ?><tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach; ?></table>
    </section>
    <section class="panel">
      <div class="panel-head"><h3>Ekstensi PHP</h3></div>
      <table class="kv">
        <?php foreach ($ext as $k => $name): $n = is_int($k) ? $name : $k; $loaded = extension_loaded(is_int($k) ? $name : $name); ?>
          <tr><th><?= e($n) ?></th><td><?= $loaded ? badge('Aktif', 'success') : badge('Tidak ada', 'warning') ?></td></tr>
        <?php endforeach; ?>
      </table>
      <p class="muted small">Ekstensi dipasang di aaPanel: App Store → PHP 8.x → Setting → Install extensions.</p>
    </section>
  </div>
<?php else: ?>
<form method="post" class="panel settings-form" data-unsaved>
  <?= csrf_field() ?>
  <?php if ($tab === 'general'): ?>
    <div class="form-grid">
      <label class="field"><span>Judul situs</span><input type="text" name="site_title" required value="<?= e($val('site_title')) ?>"></label>
      <label class="field"><span>Slogan</span><input type="text" name="site_tagline" value="<?= e($val('site_tagline')) ?>"></label>
      <label class="field span-2"><span>Deskripsi situs <small class="muted">(untuk SEO & footer)</small></span><textarea name="site_description" rows="3"><?= e($val('site_description')) ?></textarea></label>
      <label class="field span-2"><span>Alamat situs (URL)</span>
        <input type="url" name="site_url" value="<?= e($val('site_url')) ?>" placeholder="<?= e(site_origin()) ?>">
        <small class="muted">Dipakai untuk tautan di email (mis. reset kata sandi). Isi domain saja, contoh: https://blog.domainanda.com</small></label>
      <label class="field"><span>Zona waktu</span>
        <select name="timezone">
          <?php foreach (['Asia/Jakarta' => 'WIB — Asia/Jakarta', 'Asia/Makassar' => 'WITA — Asia/Makassar', 'Asia/Jayapura' => 'WIT — Asia/Jayapura'] as $tz => $tl): ?>
            <option value="<?= e($tz) ?>" <?= $val('timezone') === $tz ? 'selected' : '' ?>><?= e($tl) ?></option>
          <?php endforeach; ?>
          <optgroup label="Lainnya">
            <?php foreach (timezone_identifiers_list() as $tz): if (in_array($tz, ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'], true)) { continue; } ?>
              <option value="<?= e($tz) ?>" <?= $val('timezone') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
            <?php endforeach; ?>
          </optgroup>
        </select></label>
      <label class="field"><span>Kode bahasa</span><input type="text" name="site_language" value="<?= e($val('site_language', 'id')) ?>" placeholder="id"></label>
    </div>

  <?php elseif ($tab === 'appearance'): ?>
    <div class="form-grid">
      <label class="field"><span>Warna aksen</span>
        <span class="color-row"><input type="color" value="<?= e($val('accent_color', '#4f46e5')) ?>" data-color-sync="accent_color"><input type="text" name="accent_color" value="<?= e($val('accent_color', '#4f46e5')) ?>" pattern="#[0-9a-fA-F]{6}"></span>
        <span class="swatches"><?php foreach (['#4f46e5', '#2563eb', '#0891b2', '#059669', '#ca8a04', '#ea580c', '#dc2626', '#db2777', '#7c3aed', '#111827'] as $c): ?><button type="button" style="background:<?= $c ?>" data-swatch="<?= $c ?>" aria-label="<?= $c ?>"></button><?php endforeach; ?></span></label>
      <label class="field"><span>Mode tampilan bawaan</span>
        <select name="default_theme_mode">
          <option value="auto" <?= $val('default_theme_mode') === 'auto' ? 'selected' : '' ?>>Otomatis (ikuti perangkat)</option>
          <option value="light" <?= $val('default_theme_mode') === 'light' ? 'selected' : '' ?>>Terang</option>
          <option value="dark" <?= $val('default_theme_mode') === 'dark' ? 'selected' : '' ?>>Gelap</option>
        </select></label>
      <?php foreach (['logo_media_id' => 'Logo', 'favicon_media_id' => 'Favicon'] as $k => $l): $thumb = $mediaThumb((int) $val($k, '0')); ?>
        <div class="field"><span><?= $l ?></span>
          <div class="featured featured-sm" data-featured>
            <input type="hidden" name="<?= $k ?>" value="<?= (int) $val($k, '0') ?>" data-featured-input>
            <button type="button" class="featured-pick" data-featured-pick><?php if ($thumb): ?><img src="<?= e($thumb) ?>" alt=""><?php else: ?><span><?= icon('media', 22) ?><br>Pilih <?= strtolower($l) ?></span><?php endif; ?></button>
            <button type="button" class="link-btn danger" data-featured-remove <?= $thumb ? '' : 'hidden' ?>>Hapus</button>
          </div></div>
      <?php endforeach; ?>
      <label class="field span-2"><span>Teks footer <small class="muted">— gunakan {year} untuk tahun berjalan</small></span><input type="text" name="footer_text" value="<?= e($val('footer_text')) ?>"></label>
      <h3 class="span-2 form-sub">Tautan media sosial</h3>
      <?php foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X / Twitter', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn', 'github' => 'GitHub'] as $k => $l): ?>
        <label class="field"><span><?= e($l) ?></span><input type="url" name="social_<?= $k ?>" value="<?= e($val('social_' . $k)) ?>" placeholder="https://"></label>
      <?php endforeach; ?>
    </div>

  <?php elseif ($tab === 'menu'): ?>
    <p class="muted">Atur menu navigasi utama. Untuk halaman internal cukup tulis slug (contoh: <code>tentang</code>, <code>category/umum</code>) atau <code>/</code> untuk beranda.</p>
    <input type="hidden" name="menu" value="<?= e($val('menu', '[]')) ?>" data-menu-input>
    <div class="menu-editor" data-menu-editor></div>
    <div class="row-gap mt">
      <button type="button" class="btn btn-ghost btn-sm" data-menu-add><?= icon('plus') ?> Tambah item</button>
      <select data-menu-quick class="btn-sm">
        <option value="">+ Tambah dari halaman/kategori…</option>
        <?php foreach (get_posts(['type' => 'page', 'limit' => 100, 'order' => 'menu'])['items'] as $pgItem): ?>
          <option value="<?= e($pgItem['slug']) ?>" data-label="<?= e($pgItem['title']) ?>">Halaman: <?= e($pgItem['title']) ?></option>
        <?php endforeach; ?>
        <?php foreach (get_terms('category') as $c): ?>
          <option value="category/<?= e($c['slug']) ?>" data-label="<?= e($c['name']) ?>">Kategori: <?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

  <?php elseif ($tab === 'reading'): ?>
    <div class="form-grid">
      <label class="field"><span>Jumlah tulisan per halaman</span><input type="number" name="posts_per_page" min="1" max="50" value="<?= e($val('posts_per_page', '9')) ?>"></label>
      <div></div>
      <label class="check span-2"><input type="checkbox" name="show_hero" value="1" <?= $val('show_hero', '1') === '1' ? 'checked' : '' ?>> Tampilkan tulisan unggulan besar (hero) di beranda</label>
      <h3 class="span-2 form-sub">Komentar</h3>
      <label class="check span-2"><input type="checkbox" name="comments_enabled" value="1" <?= $val('comments_enabled', '1') === '1' ? 'checked' : '' ?>> Aktifkan komentar di seluruh situs</label>
      <label class="check span-2"><input type="checkbox" name="comments_moderation" value="1" <?= $val('comments_moderation', '1') === '1' ? 'checked' : '' ?>> Komentar harus disetujui dahulu (kecuali dari pengirim yang pernah disetujui)</label>
    </div>

  <?php elseif ($tab === 'email'): ?>
    <?php $smtp = $val('mail_driver', 'mail') === 'smtp'; [$defFrom] = mail_from(); ?>
    <p class="muted">Email dipakai untuk tautan reset kata sandi. Banyak VPS tidak dapat mengirim email langsung
      (port 25 diblokir atau masuk spam), jadi <strong>SMTP</strong> sangat disarankan — misalnya Gmail (dengan <em>App Password</em>),
      Zoho Mail, Brevo, atau email dari penyedia domain Anda.</p>
    <div class="form-grid form-grid-top">
      <label class="field"><span>Metode pengiriman</span>
        <select name="mail_driver" data-mail-driver>
          <option value="smtp" <?= $smtp ? 'selected' : '' ?>>SMTP (disarankan)</option>
          <option value="mail" <?= $smtp ? '' : 'selected' ?>>Fungsi mail() PHP / sendmail server</option>
        </select></label>
      <div></div>
      <label class="field"><span>Email pengirim</span><input type="email" name="mail_from_email" value="<?= e($val('mail_from_email')) ?>" placeholder="<?= e($defFrom) ?>">
        <small class="muted">Untuk SMTP, biasanya harus sama dengan akun SMTP.</small></label>
      <label class="field"><span>Nama pengirim</span><input type="text" name="mail_from_name" value="<?= e($val('mail_from_name')) ?>" placeholder="<?= e($val('site_title', 'MyBlog')) ?>"></label>
      <fieldset class="span-2 form-grid form-grid-top smtp-fields" data-smtp-fields <?= $smtp ? '' : 'hidden' ?>>
        <label class="field"><span>Host SMTP</span><input type="text" name="smtp_host" value="<?= e($val('smtp_host')) ?>" placeholder="smtp.gmail.com" autocomplete="off"></label>
        <div class="form-grid" style="grid-template-columns:1fr 1fr;gap:12px">
          <label class="field"><span>Keamanan</span>
            <select name="smtp_secure">
              <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'Tanpa enkripsi'] as $k => $l): ?>
                <option value="<?= $k ?>" <?= $val('smtp_secure', 'tls') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select></label>
          <label class="field"><span>Port</span><input type="number" name="smtp_port" min="1" max="65535" value="<?= e($val('smtp_port', '587')) ?>"></label>
        </div>
        <label class="field"><span>Nama pengguna SMTP</span><input type="text" name="smtp_user" value="<?= e($val('smtp_user')) ?>" autocomplete="off" placeholder="anda@gmail.com"></label>
        <div class="field"><label for="smtp_pass">Kata sandi SMTP</label>
          <input type="password" id="smtp_pass" name="smtp_pass" value="" autocomplete="new-password" placeholder="<?= $val('smtp_pass') !== '' ? '•••••••• (tersimpan — kosongkan jika tidak diubah)' : '' ?>">
          <?php if ($val('smtp_pass') !== ''): ?><label class="check small"><input type="checkbox" name="smtp_pass_clear" value="1"> Hapus kata sandi tersimpan</label><?php endif; ?>
          <small class="muted">Disimpan terenkripsi. Untuk Gmail gunakan <em>App Password</em> (Akun Google → Keamanan → Sandi aplikasi).</small></div>
      </fieldset>
    </div>

  <?php elseif ($tab === 'advanced'): ?>
    <div class="form-grid">
      <label class="field span-2"><span>Struktur permalink</span>
        <select name="permalink_mode">
          <option value="pretty" <?= $val('permalink_mode') === 'pretty' ? 'selected' : '' ?>>Cantik — <?= e(site_origin() . url('judul-tulisan')) ?></option>
          <option value="pathinfo" <?= $val('permalink_mode') === 'pathinfo' ? 'selected' : '' ?>>Tanpa rewrite — <?= e(site_origin() . url('index.php/judul-tulisan')) ?></option>
        </select>
        <small class="muted">Mode “Cantik” membutuhkan aturan URL Rewrite di aaPanel (lihat README).</small></label>
      <label class="field"><span>Batas ukuran unggah (MB)</span><input type="number" name="max_upload_mb" min="1" max="256" value="<?= e($val('max_upload_mb', '8')) ?>">
        <small class="muted">Juga dibatasi PHP: upload_max_filesize = <?= e(ini_get('upload_max_filesize')) ?></small></label>
      <div></div>
      <label class="field span-2"><span>Kode di &lt;head&gt; <small class="muted">— Google Analytics, verifikasi Search Console, dsb.</small></span>
        <textarea name="header_code" rows="5" class="code" spellcheck="false"><?= e($val('header_code')) ?></textarea></label>
      <label class="field span-2"><span>Kode sebelum &lt;/body&gt;</span>
        <textarea name="footer_code" rows="5" class="code" spellcheck="false"><?= e($val('footer_code')) ?></textarea></label>
    </div>
  <?php endif; ?>
  <div class="form-actions"><button class="btn" type="submit">Simpan pengaturan</button></div>
</form>
<?php if ($tab === 'email'): ?>
  <form method="post" class="panel" style="margin-top:20px">
    <?= csrf_field() ?><input type="hidden" name="action" value="test">
    <div class="panel-head"><h3>Kirim email uji</h3></div>
    <p class="muted small">Simpan pengaturan di atas terlebih dahulu, lalu kirim email uji untuk memastikan email reset kata sandi bisa sampai.</p>
    <div class="inline-form">
      <input type="email" name="test_to" value="<?= e((string) $me['email']) ?>" required>
      <button class="btn btn-ghost" type="submit">Kirim email uji</button>
    </div>
  </form>
<?php endif; ?>
<?php endif; ?>
<?= media_modal() ?>
<?php admin_footer();
