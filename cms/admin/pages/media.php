<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

if (is_post()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload') {
        $files = $_FILES['files'] ?? null;
        $ok = 0;
        $errs = [];
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $one = ['name' => $name, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
                try {
                    handle_upload($one, (int) $me['id']);
                    $ok++;
                } catch (RuntimeException $e) {
                    $errs[] = $name . ': ' . $e->getMessage();
                }
            }
        } else {
            $errs[] = 'Tidak ada file yang diterima. Periksa batas upload_max_filesize / post_max_size di PHP.';
        }
        if ($ok) {
            flash($ok . ' file berhasil diunggah.');
        }
        foreach ($errs as $er) {
            flash($er, 'error');
        }
    } elseif ($action === 'update') {
        $mid = (int) ($_POST['id'] ?? 0);
        $m = q_one('SELECT * FROM {media} WHERE id = ?', [$mid]);
        if ($m && (user_can('editor') || (int) $m['uploaded_by'] === (int) $me['id'])) {
            q('UPDATE {media} SET alt = ? WHERE id = ?', [mb_substr(trim(strip_tags((string) ($_POST['alt'] ?? ''))), 0, 190), $mid]);
            flash('Teks alternatif disimpan.');
        }
    } elseif ($action === 'delete') {
        $mid = (int) ($_POST['id'] ?? 0);
        $m = q_one('SELECT * FROM {media} WHERE id = ?', [$mid]);
        if ($m && (user_can('editor') || (int) $m['uploaded_by'] === (int) $me['id'])) {
            delete_media($mid);
            flash('Media dihapus.');
        } else {
            flash('Anda tidak dapat menghapus media ini.', 'error');
        }
    }
    redirect(admin_url('media'));
}

$search = trim((string) ($_GET['q'] ?? ''));
$params = [];
$where = '1=1';
if ($search !== '') {
    $where .= ' AND (m.filename LIKE ? OR m.alt LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $params = [$like, $like];
}
$total = (int) q_val("SELECT COUNT(*) FROM {media} m WHERE $where", $params);
$pg = paginate($total, 48, (int) ($_GET['pg'] ?? 1));
$items = q_all("SELECT m.*, u.display_name FROM {media} m LEFT JOIN {users} u ON u.id = m.uploaded_by WHERE $where
    ORDER BY m.created_at DESC, m.id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['limit'], $pg['offset']]));
$used = (int) q_val('SELECT COALESCE(SUM(size),0) FROM {media}');
$maxMb = (int) setting('max_upload_mb', 8);
$phpMax = ini_get('upload_max_filesize');

admin_header('Pustaka media', 'media');
?>
<form method="post" enctype="multipart/form-data" class="dropzone" data-dropzone>
  <?= csrf_field() ?><input type="hidden" name="action" value="upload">
  <?= icon('upload', 32) ?>
  <p><strong>Seret & lepas file ke sini</strong> atau <label class="link-btn">pilih file<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" hidden data-dz-input></label></p>
  <small class="muted">JPG, PNG, GIF, WEBP, PDF · maks <?= $maxMb ?> MB per file (batas PHP: <?= e($phpMax) ?>) · Total terpakai <?= e(human_size($used)) ?></small>
</form>

<div class="toolbar">
  <span class="muted"><?= $total ?> file</span>
  <form class="filters" method="get"><input type="hidden" name="p" value="media"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari media…"></form>
</div>

<?php if (!$items): ?>
  <div class="panel empty-cell">Belum ada media.</div>
<?php else: ?>
<div class="media-library">
  <?php foreach ($items as $m): $isImg = str_starts_with((string) $m['mime'], 'image/'); ?>
    <details class="media-item">
      <summary>
        <?php if ($isImg): ?><img src="<?= e(media_url($m, true)) ?>" alt="<?= e($m['alt']) ?>" loading="lazy"><?php else: ?><span class="file-ico">PDF</span><?php endif; ?>
      </summary>
      <div class="media-detail">
        <p class="media-name" title="<?= e($m['filename']) ?>"><?= e($m['filename']) ?></p>
        <p class="muted small"><?= $isImg ? (int) $m['width'] . '×' . (int) $m['height'] . ' · ' : '' ?><?= e(human_size((int) $m['size'])) ?> · <?= e(format_date($m['created_at'])) ?><br>oleh <?= e($m['display_name'] ?? '—') ?></p>
        <div class="copy-row"><input type="text" readonly value="<?= e(abs_url(media_url($m))) ?>" onclick="this.select()"><button type="button" class="btn btn-ghost btn-xs" data-copy-input>Salin</button></div>
        <form method="post" class="stack-sm">
          <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
          <input type="text" name="alt" value="<?= e($m['alt']) ?>" placeholder="Teks alternatif (alt)">
          <button class="btn btn-ghost btn-xs" type="submit">Simpan alt</button>
        </form>
        <div class="row-gap">
          <a class="btn btn-ghost btn-xs" href="<?= e(media_url($m)) ?>" target="_blank" rel="noopener">Buka</a>
          <form method="post" class="inline" data-confirm="Hapus file ini secara permanen?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <button class="btn btn-ghost btn-xs danger" type="submit">Hapus</button>
          </form>
        </div>
      </div>
    </details>
  <?php endforeach; ?>
</div>
<?= admin_pagination($pg, array_filter(['p' => 'media', 'q' => $search ?: null])) ?>
<?php endif; ?>
<?php admin_footer();
