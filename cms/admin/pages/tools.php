<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
require_once MB_ROOT . '/app/wp-import.php';

$tab = ($_GET['tab'] ?? '') === 'import' ? 'import' : 'backup';

if ($tab === 'backup' && ($_GET['download'] ?? '') !== '') {
    $f = backup_path((string) $_GET['download']);
    if (!$f) {
        flash('Berkas backup tidak ditemukan.', 'error');
        redirect(admin_url('tools'));
    }
    session_write_close();
    @set_time_limit(0);
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($f) . '"');
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}

if (is_post()) {
    $action = (string) ($_POST['action'] ?? '');
    $back = admin_url('tools', $tab === 'import' ? ['tab' => 'import'] : []);

    // Langkah impor (dipanggil berulang oleh admin.js).
    if ($action === 'import-step') {
        session_write_close(); // jangan mengunci tab admin lain
        try {
            json_response(['ok' => true] + import_progress(import_step((string) ($_POST['id'] ?? ''), (int) $me['id'])));
        } catch (Throwable $e) {
            error_log('[MyBlog] Impor: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan pada server.'], 422);
        }
    }

    try {
        switch ($action) {
            case 'create':
                $name = create_backup(!empty($_POST['uploads']));
                flash('Backup dibuat: ' . $name . '. Unduh dan simpan salinannya di luar server ini.');
                break;
            case 'delete':
                $f = backup_path((string) ($_POST['name'] ?? ''));
                if (!$f || !@unlink($f)) {
                    throw new RuntimeException('Backup tidak dapat dihapus.');
                }
                flash('Backup dihapus.');
                break;
            case 'upload':
                $up = $_FILES['file'] ?? [];
                if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(upload_error_message((int) ($up['error'] ?? UPLOAD_ERR_NO_FILE)));
                }
                if (!backup_manifest((string) $up['tmp_name'])) {
                    throw new RuntimeException('Berkas ini bukan backup MyBlog CMS yang valid.');
                }
                mb_storage_dir(MB_BACKUP_DIR);
                $name = 'unggahan-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.zip';
                if (!move_uploaded_file((string) $up['tmp_name'], MB_BACKUP_DIR . '/' . $name)) {
                    throw new RuntimeException('Gagal menyimpan berkas ke storage/backups.');
                }
                flash('Backup diunggah. Pilih Pulihkan pada daftar untuk memakainya.');
                break;
            case 'restore':
                if (strtoupper(trim((string) ($_POST['confirm'] ?? ''))) !== 'PULIHKAN') {
                    throw new RuntimeException('Ketik PULIHKAN untuk mengonfirmasi.');
                }
                $f = backup_path((string) ($_POST['name'] ?? ''));
                if (!$f) {
                    throw new RuntimeException('Berkas backup tidak ditemukan.');
                }
                $r = restore_backup($f);
                // Akun ikut diganti isi backup: masuk ulang dengan akun dari backup.
                unset($_SESSION['uid'], $_SESSION['upw']);
                session_regenerate_id(true);
                flash('Pemulihan selesai: ' . $r['rows'] . ' baris data dan ' . $r['files'] . ' berkas. Masuk dengan akun yang ada di backup.'
                    . ($r['smtp_reset'] ? ' Kata sandi SMTP perlu diisi ulang di Pengaturan → Email.' : ''));
                redirect(url('admin/?p=login'));
                // no break
            case 'import-upload':
                $up = $_FILES['file'] ?? [];
                if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(upload_error_message((int) ($up['error'] ?? UPLOAD_ERR_NO_FILE)));
                }
                $s = import_create((string) $up['tmp_name'], (string) $up['name']);
                redirect(admin_url('tools', ['tab' => 'import', 'id' => $s['id']]));
                // no break
            case 'import-dropped':
                $name = (string) ($_POST['name'] ?? '');
                if (!in_array($name, import_dropped_files(), true)) {
                    throw new RuntimeException('Berkas tidak ditemukan di storage/import.');
                }
                $s = import_create(MB_IMPORT_DIR . '/' . $name, $name);
                redirect(admin_url('tools', ['tab' => 'import', 'id' => $s['id']]));
                // no break
            case 'import-start':
                $s = import_load((string) ($_POST['id'] ?? ''));
                if ($s && $s['phase'] === 'ready') {
                    $s['opt'] = ['images' => !empty($_POST['images']), 'comments' => !empty($_POST['comments']), 'authors' => !empty($_POST['authors'])];
                    $s['phase'] = 'posts';
                    import_save($s);
                    redirect(admin_url('tools', ['tab' => 'import', 'id' => $s['id'], 'run' => 1]));
                }
                break;
            case 'import-retry':
                import_retry_images((string) ($_POST['id'] ?? ''));
                redirect(admin_url('tools', ['tab' => 'import', 'id' => (string) ($_POST['id'] ?? ''), 'run' => 1]));
                // no break
            case 'import-delete':
                import_delete((string) ($_POST['id'] ?? ''));
                flash('Catatan impor dihapus. Tulisan yang sudah masuk tetap ada.');
                break;
        }
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'error');
    }
    redirect($back);
}

$limit = min(array_filter([ini_bytes((string) ini_get('upload_max_filesize')), ini_bytes((string) ini_get('post_max_size'))]) ?: [PHP_INT_MAX]);

admin_header('Backup & Impor', 'tools');
?>
<nav class="tabs tabs-lg">
  <a href="<?= e(admin_url('tools')) ?>" class="<?= $tab === 'backup' ? 'is-active' : '' ?>">Backup</a>
  <a href="<?= e(admin_url('tools', ['tab' => 'import'])) ?>" class="<?= $tab === 'import' ? 'is-active' : '' ?>">Impor WordPress</a>
</nav>
<?php if ($tab === 'backup'):
    $backups = list_backups();
    $upBytes = array_sum(array_map('filesize', backup_upload_files())); ?>
<div class="grid-side">
  <div>
    <section class="panel">
      <div class="panel-head"><h3>Buat backup</h3></div>
      <?php if (!class_exists('ZipArchive')): ?>
        <div class="alert alert-error">Ekstensi PHP <code>zip</code> belum aktif. Pasang di aaPanel: App Store → PHP 8.x → Setting → Install extensions.</div>
      <?php endif; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="check"><input type="checkbox" name="uploads" value="1" checked> Sertakan gambar & PDF (<?= e(human_size((int) $upBytes)) ?>)</label>
        <button class="btn" type="submit"><?= icon('archive') ?> Buat backup sekarang</button>
        <small class="muted">Berisi semua tulisan, komentar, pengguna, dan pengaturan. Simpan berkasnya di tempat aman karena memuat data pengguna.</small>
      </form>
    </section>
    <section class="panel mt">
      <div class="panel-head"><h3>Unggah backup</h3></div>
      <form method="post" class="stack" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="upload">
        <input type="file" name="file" accept=".zip" required aria-label="Berkas backup" data-max-bytes="<?= $limit ?>">
        <button class="btn btn-ghost" type="submit"><?= icon('upload') ?> Unggah</button>
        <small class="muted">Batas unggah server: <?= e(human_size($limit)) ?>. Berkas lebih besar bisa ditaruh di <code>storage/backups/</code> lewat File Manager aaPanel.</small>
      </form>
    </section>
    <section class="panel mt">
      <div class="panel-head"><h3>Backup terjadwal</h3></div>
      <p class="small">Di aaPanel buka <strong>Cron → Shell Script</strong>, pilih jadwal harian, lalu isi:</p>
      <pre class="cmd">php <?= e(MB_ROOT) ?>/app/backup-cli.php --keep=7</pre>
      <small class="muted">Menyimpan 7 backup otomatis terakhir. Tambahkan <code>--no-uploads</code> bila gambar dicadangkan terpisah.</small>
    </section>
  </div>
  <section class="panel panel-flush">
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Backup</th><th class="hide-sm">Isi</th><th>Tindakan</th></tr></thead>
      <tbody>
      <?php if (!$backups): ?><tr><td colspan="3" class="empty-cell">Belum ada backup.</td></tr><?php endif; ?>
      <?php foreach ($backups as $b): $m = $b['manifest']; ?>
        <tr>
          <td><strong><?= e(format_date(date('Y-m-d H:i:s', $b['time']))) ?> <?= e(date('H:i', $b['time'])) ?></strong>
            <div class="muted small"><?= e(human_size($b['size'])) ?> · <span class="break"><?= e($b['name']) ?></span></div></td>
          <td class="hide-sm small"><?php if ($m): ?><?= (int) ($m['tables']['posts'] ?? 0) ?> tulisan & halaman<br><span class="muted"><?= !empty($m['uploads']) ? (int) ($m['files'] ?? 0) . ' berkas media' : 'tanpa gambar' ?> · v<?= e((string) ($m['version'] ?? '?')) ?></span>
            <?php else: ?><?= badge('Tidak valid', 'warning') ?><?php endif; ?></td>
          <td>
            <div class="row-gap">
              <a class="btn btn-ghost btn-sm" href="<?= e(admin_url('tools', ['download' => $b['name']])) ?>"><?= icon('download', 15) ?> Unduh</a>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
                <button class="btn btn-ghost btn-sm danger" type="submit" onclick="return confirm('Hapus backup ini?')">Hapus</button></form>
            </div>
            <?php if ($m): ?>
            <details class="mt restore"><summary>Pulihkan…</summary>
              <form method="post" class="stack-sm mt">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="name" value="<?= e($b['name']) ?>">
                <span class="small">Seluruh tulisan, komentar, pengguna, dan pengaturan saat ini <strong>diganti</strong> isi backup. Data sekarang dicadangkan dulu secara otomatis. Hanya pulihkan berkas yang Anda percaya.</span>
                <input type="text" name="confirm" required autocomplete="off" placeholder="Ketik PULIHKAN" aria-label="Ketik PULIHKAN untuk mengonfirmasi">
                <button class="btn btn-sm" type="submit">Pulihkan backup ini</button>
              </form>
            </details>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
</div>
<?php else:
    $s = import_load((string) ($_GET['id'] ?? ''));
    if ($s): $i = $s['info']; $st = $s['stat']; ?>
<section class="panel import">
  <div class="panel-head"><h3><?= e($i['title'] !== '' ? $i['title'] : $s['name']) ?></h3><a href="<?= e(admin_url('tools', ['tab' => 'import'])) ?>">← Semua impor</a></div>
  <p class="muted"><?= e($i['url']) ?></p>
  <?php if ($s['phase'] === 'ready'): ?>
    <p>Ditemukan <strong><?= (int) $i['post'] ?></strong> tulisan, <strong><?= (int) $i['page'] ?></strong> halaman, <strong><?= (int) $i['attachment'] ?></strong> media, dan <strong><?= (int) $i['comments'] ?></strong> komentar.</p>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="import-start"><input type="hidden" name="id" value="<?= e($s['id']) ?>">
      <label class="check"><input type="checkbox" name="images" value="1" checked> Unduh gambar dari situs lama ke blog ini</label>
      <label class="check"><input type="checkbox" name="comments" value="1" checked> Impor komentar (tanpa spam)</label>
      <label class="check"><input type="checkbox" name="authors" value="1"> Buat akun Penulis untuk <?= count($i['authors']) ?> penulis lama</label>
      <small class="muted">Tanpa opsi terakhir, semua tulisan memakai nama Anda. Akun baru bersandi acak; penulis masuk lewat “Lupa kata sandi”.</small>
      <div class="row-gap"><button class="btn" type="submit">Mulai impor</button></div>
    </form>
  <?php else: $done = $s['phase'] === 'done'; $pr = import_progress($s); ?>
    <div data-import="<?= e($s['id']) ?>" data-url="<?= e(admin_url('tools', ['tab' => 'import'])) ?>" data-phase="<?= e($s['phase']) ?>" <?= isset($_GET['run']) && !$done ? 'data-autorun' : '' ?>>
      <?php if (!$done): ?>
        <progress max="<?= max(1, (int) $pr['total']) ?>" value="<?= (int) $pr['pos'] ?>"></progress>
        <p data-import-status role="status">Impor belum selesai.</p>
        <button class="btn" type="button" data-import-run>Lanjutkan impor</button>
        <p class="muted small mt">Biarkan halaman ini terbuka. Bila terputus, impor bisa dilanjutkan dari titik terakhir.</p>
      <?php else: ?>
        <div class="alert alert-success">Impor selesai.</div>
      <?php endif; ?>
      <ul class="small">
        <li><span data-st="posts"><?= (int) $st['posts'] ?></span> tulisan dan <span data-st="pages"><?= (int) $st['pages'] ?></span> halaman</li>
        <li><span data-st="comments"><?= (int) $st['comments'] ?></span> komentar</li>
        <li><span data-st="images"><?= (int) $st['images'] ?></span> gambar disimpan, <span data-st="failed"><?= (int) $st['failed'] ?></span> gagal</li>
        <li><span data-st="redirects"><?= (int) $st['redirects'] ?></span> URL lama dialihkan</li>
        <li><span data-st="skipped"><?= (int) $st['skipped'] ?></span> dilewati karena sudah ada</li>
      </ul>
      <?php if ($done && $s['failed']): ?>
        <details class="mt"><summary>Gambar yang gagal (<?= (int) $st['failed'] ?>)</summary>
          <ul class="small"><?php foreach ($s['failed'] as $f): ?><li class="break"><?= e($f['url']) ?> <span class="muted">— <?= e($f['error']) ?></span></li><?php endforeach; ?></ul></details>
        <p class="small">Tulisannya masih memakai alamat gambar lama. Salin folder <code>wp-content/uploads</code> dari WordPress ke <code>storage/import/uploads</code>, lalu coba lagi.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="import-retry"><input type="hidden" name="id" value="<?= e($s['id']) ?>">
          <button class="btn btn-ghost" type="submit">Coba lagi gambar yang gagal</button></form>
      <?php endif; ?>
      <?php if ($done): ?><p class="mt"><a class="btn" href="<?= e(admin_url('posts')) ?>">Lihat tulisan</a></p><?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php else: $list = import_list(); $dropped = import_dropped_files(); ?>
<div class="grid-side">
  <section class="panel">
    <div class="panel-head"><h3>Unggah berkas ekspor</h3></div>
    <form method="post" class="stack" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="import-upload">
      <input type="file" name="file" accept=".xml" required aria-label="Berkas ekspor WordPress" data-max-bytes="<?= $limit ?>">
      <button class="btn" type="submit"><?= icon('upload') ?> Unggah & periksa</button>
      <small class="muted">Batas unggah server: <?= e(human_size($limit)) ?>. Berkas lebih besar bisa ditaruh di <code>storage/import/</code> lewat File Manager aaPanel, lalu muat ulang halaman ini.</small>
    </form>
    <?php foreach ($dropped as $f): ?>
      <form method="post" class="mt row-gap"><?= csrf_field() ?><input type="hidden" name="action" value="import-dropped"><input type="hidden" name="name" value="<?= e($f) ?>">
        <span class="break"><?= e($f) ?></span><button class="btn btn-ghost btn-sm" type="submit">Periksa berkas ini</button></form>
    <?php endforeach; ?>
  </section>
  <div>
    <section class="panel">
      <div class="panel-head"><h3>Cara memindahkan dari WordPress</h3></div>
      <ol class="small">
        <li>Di WordPress buka <strong>Alat → Ekspor</strong>, pilih <strong>Semua konten</strong>, lalu unduh berkas <code>.xml</code>.</li>
        <li>Unggah di sini, periksa ringkasannya, lalu mulai impor. Belum ada yang diubah sampai Anda menekan <strong>Mulai impor</strong>.</li>
        <li>Biarkan situs lama tetap bisa diakses sampai gambar selesai diunduh.</li>
      </ol>
      <p class="small muted">URL lama otomatis dialihkan ke URL baru. Tulisan pribadi atau berkata sandi masuk sebagai draf. Menu, widget, tema, plugin, dan jenis konten khusus (misalnya produk WooCommerce) tidak ikut.</p>
    </section>
    <?php if ($list): ?>
    <section class="panel panel-flush mt"><div class="table-wrap"><table class="table">
      <thead><tr><th>Impor</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $s): ?>
        <tr><td><a class="row-title" href="<?= e(admin_url('tools', ['tab' => 'import', 'id' => $s['id']])) ?>"><?= e($s['info']['title'] ?: $s['name']) ?></a><div class="muted small"><?= e(format_date($s['created_at'])) ?></div></td>
          <td><?= $s['phase'] === 'done' ? badge('Selesai', 'success') : badge($s['phase'] === 'ready' ? 'Belum dimulai' : 'Belum selesai', 'warning') ?></td>
          <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="import-delete"><input type="hidden" name="id" value="<?= e($s['id']) ?>">
            <button class="btn btn-ghost btn-sm danger" type="submit" onclick="return confirm('Hapus catatan impor ini? Tulisan yang sudah masuk tidak dihapus.')">Hapus</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table></div></section>
    <?php endif; ?>
  </div>
</div>
<?php endif; endif;
admin_footer();
