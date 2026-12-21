<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;

$tax = ($_GET['tax'] ?? 'category') === 'tag' ? 'tag' : 'category';
$label = $tax === 'tag' ? 'Tag' : 'Kategori';
$editId = (int) ($_GET['edit'] ?? 0);

if (is_post()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save') {
        $tid = (int) ($_POST['id'] ?? 0);
        $name = mb_substr(trim(strip_tags((string) ($_POST['name'] ?? ''))), 0, 120);
        $desc = mb_substr(trim(strip_tags((string) ($_POST['description'] ?? ''))), 0, 1000);
        if ($name === '') {
            flash('Nama wajib diisi.', 'error');
        } else {
            $slug = unique_term_slug(trim((string) ($_POST['slug'] ?? '')) ?: $name, $tax, $tid);
            $prefix = $tax === 'category' ? 'category/' : 'tag/';
            if ($tid) {
                $oldTerm = q_one('SELECT * FROM {terms} WHERE id = ? AND type = ?', [$tid, $tax]);
                q('UPDATE {terms} SET name = ?, slug = ?, description = ? WHERE id = ? AND type = ?', [$name, $slug, $desc, $tid, $tax]);
                if ($oldTerm && $oldTerm['slug'] !== $slug) {
                    record_term_slug_change($oldTerm, $slug);
                    flash($label . ' diperbarui. URL lama (/' . $prefix . $oldTerm['slug'] . ') otomatis dialihkan.');
                } else {
                    flash($label . ' diperbarui.');
                }
                release_redirect_source($prefix . $slug);
            } else {
                db_insert('terms', ['type' => $tax, 'name' => $name, 'slug' => $slug, 'description' => $desc]);
                release_redirect_source($prefix . $slug);
                flash($label . ' ditambahkan.');
            }
        }
    } elseif ($action === 'delete') {
        $tid = (int) ($_POST['id'] ?? 0);
        $count = (int) q_val("SELECT COUNT(*) FROM {terms} WHERE type = 'category'");
        if ($tax === 'category' && $count <= 1) {
            flash('Minimal harus ada satu kategori.', 'error');
        } else {
            q('DELETE FROM {post_terms} WHERE term_id = ?', [$tid]);
            q('DELETE FROM {redirects} WHERE term_id = ?', [$tid]);
            q('DELETE FROM {terms} WHERE id = ? AND type = ?', [$tid, $tax]);
            flash($label . ' dihapus.');
        }
    }
    redirect(admin_url('terms', ['tax' => $tax]));
}

$terms = q_all('SELECT t.*, (SELECT COUNT(*) FROM {post_terms} pt WHERE pt.term_id = t.id) AS n FROM {terms} t WHERE t.type = ? ORDER BY t.name', [$tax]);
$edit = $editId ? q_one('SELECT * FROM {terms} WHERE id = ? AND type = ?', [$editId, $tax]) : null;

admin_header($label, $tax === 'tag' ? 'tags' : 'categories');
?>
<div class="grid-side">
  <section class="panel">
    <div class="panel-head"><h3><?= $edit ? 'Edit ' . strtolower($label) : 'Tambah ' . strtolower($label) ?></h3></div>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <label class="field"><span>Nama</span><input type="text" name="name" required value="<?= e($edit['name'] ?? '') ?>"></label>
      <label class="field"><span>Slug <small class="muted">(opsional)</small></span><input type="text" name="slug" value="<?= e($edit['slug'] ?? '') ?>"></label>
      <label class="field"><span>Deskripsi</span><textarea name="description" rows="3"><?= e($edit['description'] ?? '') ?></textarea></label>
      <div class="row-gap">
        <button class="btn" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah ' . strtolower($label) ?></button>
        <?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(admin_url('terms', ['tax' => $tax])) ?>">Batal</a><?php endif; ?>
      </div>
    </form>
  </section>

  <section class="panel panel-flush">
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nama</th><th class="hide-sm">Slug</th><th>Tulisan</th><th></th></tr></thead>
      <tbody>
      <?php if (!$terms): ?><tr><td colspan="4" class="empty-cell">Belum ada <?= strtolower($label) ?>.</td></tr><?php endif; ?>
      <?php foreach ($terms as $t): ?>
        <tr>
          <td><a class="row-title" href="<?= e(admin_url('terms', ['tax' => $tax, 'edit' => $t['id']])) ?>"><?= e($t['name']) ?></a>
            <?php if ($t['description']): ?><div class="muted small"><?= e(str_limit((string) $t['description'], 80)) ?></div><?php endif; ?></td>
          <td class="hide-sm"><code><?= e($t['slug']) ?></code></td>
          <td><a href="<?= e(admin_url('posts', [$tax === 'category' ? 'cat' : 'tag' => $t['id']])) ?>"><?= (int) $t['n'] ?></a></td>
          <td class="col-actions">
            <a class="btn btn-ghost btn-xs" href="<?= e(term_url($t)) ?>" target="_blank" rel="noopener">Lihat</a>
            <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('terms', ['tax' => $tax, 'edit' => $t['id']])) ?>">Edit</a>
            <form method="post" class="inline" data-confirm="Hapus <?= e(strtolower($label)) ?> &quot;<?= e($t['name']) ?>&quot;? Tulisan tidak ikut terhapus.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
              <button class="btn btn-ghost btn-xs danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
</div>
<?php admin_footer();
