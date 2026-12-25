<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

$type = ($_GET['type'] ?? 'post') === 'page' ? 'page' : 'post';
if ($type === 'page' && !user_can('editor')) {
    require_login('editor');
}
$label = $type === 'page' ? 'Halaman' : 'Tulisan';
$mine = user_can('editor') ? 0 : (int) $me['id'];

// Aksi massal / tunggal
if (is_post()) {
    $action = (string) ($_POST['bulk_action'] ?? '');
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $done = 0;
    foreach ($ids as $id) {
        $p = get_post($id);
        if (!$p || $p['type'] !== $type || !can_edit_post($p, $me)) {
            continue;
        }
        switch ($action) {
            case 'trash':
                db_update('posts', ['status' => 'trash', 'updated_at' => now()], $id);
                $done++;
                break;
            case 'restore':
            case 'draft':
                db_update('posts', ['status' => 'draft', 'updated_at' => now()], $id);
                $done++;
                break;
            case 'publish':
                db_update('posts', ['status' => 'published', 'updated_at' => now()], $id);
                $done++;
                break;
            case 'delete':
                if ($p['status'] === 'trash') {
                    q('DELETE FROM {post_terms} WHERE post_id = ?', [$id]);
                    q('DELETE FROM {comments} WHERE post_id = ?', [$id]);
                    q('DELETE FROM {redirects} WHERE post_id = ?', [$id]);
                    q('DELETE FROM {revisions} WHERE post_id = ?', [$id]);
                    q('DELETE FROM {posts} WHERE id = ?', [$id]);
                    $done++;
                }
                break;
        }
    }
    $msgs = ['trash' => 'dipindahkan ke sampah', 'restore' => 'dipulihkan sebagai draf', 'draft' => 'dijadikan draf',
        'publish' => 'diterbitkan', 'delete' => 'dihapus permanen'];
    if ($done) {
        flash($done . ' ' . strtolower($label) . ' ' . ($msgs[$action] ?? 'diperbarui') . '.');
    } else {
        flash('Tidak ada item yang diubah. Pilih item dan aksi terlebih dahulu.', 'error');
    }
    redirect($_SERVER['REQUEST_URI'] ?? admin_url('posts', ['type' => $type]));
}

$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));
$cat = (int) ($_GET['cat'] ?? 0);
$tag = (int) ($_GET['tag'] ?? 0);
$args = ['type' => $type, 'public' => false, 'status' => $status ?: null, 'search' => $search, 'category' => $cat, 'tag' => $tag, 'author' => $mine ?: null];
$total = get_posts($args + ['limit' => 0])['total'];
$pg = paginate($total, 20, (int) ($_GET['pg'] ?? 1));
$rows = get_posts($args + ['limit' => $pg['limit'], 'offset' => $pg['offset'], 'order' => $type === 'page' ? 'menu' : 'newest'])['items'];

$cnt = static function (?string $st) use ($type, $mine): int {
    $a = ['type' => $type, 'public' => false, 'status' => $st, 'limit' => 0, 'author' => $mine ?: null];
    return get_posts($a)['total'];
};
$tabs = ['' => ['Semua', $cnt(null)], 'published' => ['Terbit', $cnt('published')], 'draft' => ['Draf', $cnt('draft')],
    'scheduled' => ['Terjadwal', $cnt('scheduled')], 'trash' => ['Sampah', $cnt('trash')]];
$commentCounts = [];
if ($rows) {
    foreach (q_all('SELECT post_id, COUNT(*) n FROM {comments} WHERE post_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ') GROUP BY post_id') as $r) {
        $commentCounts[(int) $r['post_id']] = (int) $r['n'];
    }
}

admin_header($label, $type === 'page' ? 'pages' : 'posts',
    '<a class="btn btn-sm" href="' . e(admin_url('post-edit', ['type' => $type])) . '">' . icon('plus') . ' Tambah ' . strtolower($label) . '</a>');
?>
<div class="toolbar">
  <nav class="tabs">
    <?php foreach ($tabs as $k => [$tl, $n]): if ($k === 'trash' && !$n) { continue; } ?>
      <a href="<?= e(admin_url('posts', array_filter(['type' => $type === 'page' ? 'page' : null, 'status' => $k ?: null]))) ?>" class="<?= $status === $k ? 'is-active' : '' ?>"><?= e($tl) ?> <em><?= $n ?></em></a>
    <?php endforeach; ?>
  </nav>
  <form class="filters" method="get">
    <input type="hidden" name="p" value="posts">
    <?php if ($type === 'page'): ?><input type="hidden" name="type" value="page"><?php endif; ?>
    <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <?php if ($type === 'post'): ?>
      <select name="cat" onchange="this.form.submit()">
        <option value="0">Semua kategori</option>
        <?php foreach (get_terms('category') as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
    <?php endif; ?>
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari <?= strtolower($label) ?>…">
  </form>
</div>

<form method="post" class="panel panel-flush" data-bulk-form>
  <?= csrf_field() ?>
  <div class="bulk-bar">
    <select name="bulk_action">
      <option value="">Aksi massal</option>
      <?php if ($status === 'trash'): ?>
        <option value="restore">Pulihkan</option><option value="delete">Hapus permanen</option>
      <?php else: ?>
        <option value="publish">Terbitkan</option><option value="draft">Jadikan draf</option><option value="trash">Pindahkan ke sampah</option>
      <?php endif; ?>
    </select>
    <button class="btn btn-ghost btn-sm" type="submit" data-confirm-bulk>Terapkan</button>
  </div>
  <div class="table-wrap">
  <table class="table">
    <thead><tr>
      <th class="col-check"><input type="checkbox" data-check-all aria-label="Pilih semua"></th>
      <th>Judul</th>
      <?php if ($type === 'post'): ?><th class="hide-md">Kategori</th><?php endif; ?>
      <th class="hide-md">Penulis</th>
      <th class="hide-sm"><?= icon('comments', 14) ?></th>
      <th class="hide-sm"><?= icon('eye', 14) ?></th>
      <th>Tanggal</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="7" class="empty-cell">Tidak ada <?= strtolower($label) ?> ditemukan. <a href="<?= e(admin_url('post-edit', ['type' => $type])) ?>">Buat baru →</a></td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $r): [$sl, $st] = status_label($r); ?>
      <tr>
        <td class="col-check"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
        <td class="col-title">
          <div class="title-cell">
            <?php if ($r['img_thumb'] || $r['img_path']): ?><img src="<?= e(url('uploads/' . ($r['img_thumb'] ?: $r['img_path']))) ?>" alt="" class="thumb"><?php endif; ?>
            <div>
              <a class="row-title" href="<?= e(admin_url('post-edit', ['id' => $r['id']])) ?>"><?= e($r['title'] ?: '(tanpa judul)') ?></a>
              <?php if ($r['status'] !== 'published' || is_scheduled($r)): ?> <?= badge($sl, $st) ?><?php endif; ?>
              <?php if ((int) $r['is_featured']): ?> <?= badge('Unggulan', 'info') ?><?php endif; ?>
              <div class="row-actions">
                <a href="<?= e(admin_url('post-edit', ['id' => $r['id']])) ?>">Edit</a>
                <a href="<?= e(route_url($r['slug']) . ($r['status'] !== 'published' || is_scheduled($r) ? '?preview=1' : '')) ?>" target="_blank" rel="noopener"><?= $r['status'] === 'published' && !is_scheduled($r) ? 'Lihat' : 'Pratinjau' ?></a>
                <?php if ($r['status'] === 'trash'): ?>
                  <button type="submit" name="bulk_action" value="restore" formaction="" data-single="<?= (int) $r['id'] ?>">Pulihkan</button>
                  <button type="submit" name="bulk_action" value="delete" class="danger" data-single="<?= (int) $r['id'] ?>" data-confirm="Hapus permanen? Tindakan ini tidak dapat dibatalkan.">Hapus permanen</button>
                <?php else: ?>
                  <button type="submit" name="bulk_action" value="trash" class="danger" data-single="<?= (int) $r['id'] ?>">Sampah</button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </td>
        <?php if ($type === 'post'): ?>
          <td class="hide-md"><?= $r['categories'] ? e(implode(', ', array_column($r['categories'], 'name'))) : '<span class="muted">—</span>' ?></td>
        <?php endif; ?>
        <td class="hide-md"><?= e($r['author_name']) ?></td>
        <td class="hide-sm"><?= $commentCounts[(int) $r['id']] ?? 0 ?></td>
        <td class="hide-sm"><?= number_format((int) $r['views'], 0, ',', '.') ?></td>
        <td class="col-date"><span class="muted"><?= $r['status'] === 'published' ? (is_scheduled($r) ? 'Terjadwal' : 'Terbit') : 'Diubah' ?></span><br><?= e(format_date($r['status'] === 'published' ? $r['published_at'] : $r['updated_at'], true)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= admin_pagination($pg, array_filter(['p' => 'posts', 'type' => $type === 'page' ? 'page' : null, 'status' => $status ?: null, 'q' => $search ?: null, 'cat' => $cat ?: null, 'tag' => $tag ?: null])) ?>
</form>
<?php admin_footer();
