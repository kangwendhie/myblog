<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;

if (is_post()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add') {
        $source = normalize_redirect_path((string) ($_POST['source'] ?? ''));
        $targetIn = trim((string) ($_POST['target'] ?? ''));
        $code = (int) ($_POST['status_code'] ?? 301) === 302 ? 302 : 301;
        $isAbs = (bool) preg_match('#^https?://#i', $targetIn);
        $targetNorm = $isAbs ? $targetIn : normalize_redirect_path($targetIn);
        // URL penuh ke situs ini sendiri disimpan sebagai path agar ikut mode permalink.
        if ($isAbs && strcasecmp((string) parse_url($targetIn, PHP_URL_HOST), (string) parse_url(site_origin(), PHP_URL_HOST)) === 0) {
            $targetNorm = normalize_redirect_path($targetIn);
            $isAbs = false;
        }

        $error = null;
        if ($source === '') {
            $error = 'URL lama wajib diisi dan tidak boleh beranda.';
        } elseif ($targetIn === '') {
            $error = 'URL tujuan wajib diisi.';
        } elseif (preg_match('#^\s*(javascript|data|vbscript):#i', $targetIn)) {
            $error = 'URL tujuan tidak valid.';
        } elseif (!$isAbs && $targetNorm === $source) {
            $error = 'URL lama dan tujuan tidak boleh sama.';
        } elseif (q_val("SELECT id FROM {posts} WHERE slug = ? AND status = 'published'", [$source])) {
            $error = 'URL lama masih dipakai tulisan/halaman yang terbit, sehingga pengalihan tidak akan pernah berjalan.';
        }
        if ($error) {
            flash($error, 'error');
        } else {
            // Jika tujuan adalah slug tulisan/kategori, simpan sebagai ID agar tetap benar walau slug-nya diubah nanti.
            $to = ['target' => $isAbs ? $targetIn : ($targetNorm === '' ? '/' : $targetNorm)];
            if (!$isAbs && $targetNorm !== '') {
                if ($pid = q_val('SELECT id FROM {posts} WHERE slug = ?', [$targetNorm])) {
                    $to = ['post_id' => (int) $pid];
                } elseif (preg_match('#^(category|tag)/([^/]+)$#', $targetNorm, $m)
                    && ($tid = q_val('SELECT id FROM {terms} WHERE type = ? AND slug = ?', [$m[1], $m[2]]))) {
                    $to = ['term_id' => (int) $tid];
                }
            }
            save_redirect($source, $to, $code);
            flash('Pengalihan /' . $source . ' disimpan.');
        }
    } elseif ($action === 'delete') {
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        if ($ids) {
            q('DELETE FROM {redirects} WHERE id IN (' . implode(',', $ids) . ')');
            flash(count($ids) . ' pengalihan dihapus.');
        }
    }
    redirect(admin_url('redirects'));
}

$search = trim((string) ($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = 'WHERE r.source LIKE ? OR r.target LIKE ? OR p.slug LIKE ? OR p.title LIKE ?';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $params = [$like, $like, $like, $like];
}
$from = 'FROM {redirects} r LEFT JOIN {posts} p ON p.id = r.post_id LEFT JOIN {terms} t ON t.id = r.term_id';
$total = (int) q_val("SELECT COUNT(*) $from $where", $params);
$pg = paginate($total, 30, (int) ($_GET['pg'] ?? 1));
$rows = q_all("SELECT r.*, p.title AS post_title, p.type AS post_type, t.name AS term_name, t.type AS term_type
    $from $where ORDER BY r.created_at DESC, r.id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['limit'], $pg['offset']]));
$totalHits = (int) q_val('SELECT COALESCE(SUM(hits), 0) FROM {redirects}');

admin_header('Pengalihan URL', 'redirects');
?>
<div class="grid-side">
  <section class="panel">
    <div class="panel-head"><h3>Tambah pengalihan</h3></div>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <label class="field"><span>URL lama</span>
        <input type="text" name="source" required placeholder="2023/05/judul-lama atau https://domain/lama">
        <small class="muted">Path atau URL lengkap. Domain, garis miring, dan <code>?query</code> diabaikan.</small></label>
      <label class="field"><span>Tujuan</span>
        <input type="text" name="target" required placeholder="slug-tulisan, category/umum, / atau https://…">
        <small class="muted">Slug tulisan/kategori akan terus mengikuti walau slug-nya diubah lagi.</small></label>
      <label class="field"><span>Jenis</span>
        <select name="status_code">
          <option value="301">301 — Permanen (disarankan untuk SEO)</option>
          <option value="302">302 — Sementara</option>
        </select></label>
      <button class="btn" type="submit">Simpan pengalihan</button>
    </form>
    <div class="alert alert-info mt small">
      Saat Anda mengubah slug tulisan, halaman, kategori, atau tag yang sudah terbit, URL lamanya
      <strong>otomatis</strong> dicatat di sini sehingga tautan lama & peringkat Google tidak hilang.
    </div>
  </section>

  <div>
    <div class="toolbar">
      <span class="muted"><?= $total ?> pengalihan · <?= number_format($totalHits, 0, ',', '.') ?> kali dipakai</span>
      <form class="filters" method="get"><input type="hidden" name="p" value="redirects"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari URL…"></form>
    </div>
    <form method="post" class="panel panel-flush" data-bulk-form>
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <div class="bulk-bar"><button class="btn btn-ghost btn-sm danger" type="submit" onclick="return confirm('Hapus pengalihan terpilih?')">Hapus terpilih</button></div>
      <div class="table-wrap">
      <table class="table">
        <thead><tr><th class="col-check"><input type="checkbox" data-check-all aria-label="Pilih semua"></th><th>URL lama</th><th>Tujuan</th><th class="hide-sm">Dipakai</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="4" class="empty-cell">Belum ada pengalihan. Pengalihan akan muncul otomatis saat slug konten yang terbit diubah.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r):
            $dest = redirect_destination($r);
            if ($r['post_id']) {
                $label = $r['post_title'] !== null ? (($r['post_type'] === 'page' ? 'Halaman: ' : 'Tulisan: ') . $r['post_title']) : null;
            } elseif ($r['term_id']) {
                $label = $r['term_name'] !== null ? (($r['term_type'] === 'category' ? 'Kategori: ' : 'Tag: ') . $r['term_name']) : null;
            } else {
                $label = null;
            }
            $auto = $r['post_id'] || $r['term_id']; ?>
          <tr>
            <td class="col-check"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
            <td>
              <a class="row-title" href="<?= e(route_url($r['source'])) ?>" target="_blank" rel="noopener">/<?= e($r['source']) ?></a>
              <div class="muted small"><?= badge((string) $r['status_code'], (int) $r['status_code'] === 301 ? 'info' : 'muted') ?> <?= e(format_date($r['created_at'])) ?></div>
            </td>
            <td>
              <?php if ($dest === null): ?>
                <?= badge('Tujuan tidak tersedia', 'warning') ?>
                <div class="muted small"><?= $auto ? 'Konten dihapus, belum terbit, atau di sampah — pengunjung melihat 404.' : 'Tujuan tidak valid.' ?></div>
              <?php else: ?>
                <a href="<?= e($dest) ?>" target="_blank" rel="noopener"><?= e($dest) ?></a>
                <?php if ($label): ?><div class="muted small"><?= e($label) ?> · mengikuti slug terbaru</div><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="hide-sm"><?= number_format((int) $r['hits'], 0, ',', '.') ?>×<?php if ($r['last_hit']): ?><div class="muted small"><?= e(time_ago($r['last_hit'])) ?></div><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?= admin_pagination($pg, array_filter(['p' => 'redirects', 'q' => $search ?: null])) ?>
    </form>
  </div>
</div>
<?php admin_footer();
