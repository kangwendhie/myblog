<?php
/** Riwayat revisi tulisan: lihat perubahan & pulihkan. */
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

$id = (int) ($_GET['id'] ?? 0);
$post = $id ? get_post($id) : null;
if (!$post) {
    flash('Tulisan tidak ditemukan.', 'error');
    redirect(admin_url('posts'));
}
if (!can_edit_post($post, $me) || ($post['type'] === 'page' && !user_can('editor', $me))) {
    require_login('editor');
}

$findRevision = static fn (int $rid): ?array => q_one("SELECT * FROM {revisions} WHERE id = ? AND post_id = ? AND kind = 'revision'", [$rid, $id]);

if (is_post() && ($_POST['action'] ?? '') === 'restore') {
    $rev = $findRevision((int) ($_POST['rev'] ?? 0));
    if (!$rev) {
        flash('Revisi tidak ditemukan.', 'error');
        redirect(admin_url('revisions', ['id' => $id]));
    }
    $data = [
        'title'   => $rev['title'] !== '' ? $rev['title'] : $post['title'],
        'content' => sanitize_html($rev['content']),
        'excerpt' => $rev['excerpt'],
    ];
    save_revision($id, (int) $me['id'], $post); // keadaan sekarang tetap bisa dikembalikan
    db_update('posts', $data + ['updated_at' => now()], $id);
    save_revision($id, (int) $me['id'], $data);
    delete_autosave($id, (int) $me['id']);
    flash('Versi ' . format_date($rev['created_at'], true) . ' dipulihkan. Versi sebelumnya tetap ada di riwayat revisi.');
    redirect(admin_url('post-edit', ['id' => $id]));
}

$revs = get_revisions($id);
$current = null;
$prev = null;
if ($revs) {
    $ids = array_map('intval', array_column($revs, 'id'));
    $pos = array_search((int) ($_GET['rev'] ?? 0), $ids, true);
    $pos = $pos === false ? 0 : $pos;
    $current = $findRevision($ids[$pos]);
    $prev = isset($ids[$pos + 1]) ? $findRevision($ids[$pos + 1]) : null;
}
$isLive = $current && revision_same($current, $post);

$renderDiff = static function (array $rows): void {
    $cls = ['-' => 'diff-del', '+' => 'diff-add', '…' => 'diff-skip', ' ' => ''];
    echo '<div class="diff">';
    foreach ($rows as $r) {
        $sign = ['-' => '−', '+' => '+'][$r['op']] ?? '';
        echo '<div class="diff-row ' . $cls[$r['op']] . '"><span>' . $sign . '</span><span>' . $r['html'] . '</span></div>';
    }
    echo '</div>';
};

admin_header('Riwayat revisi', $post['type'] === 'page' ? 'pages' : 'posts',
    '<a class="btn btn-ghost btn-sm" href="' . e(admin_url('post-edit', ['id' => $id])) . '">← Kembali ke editor</a>');
?>
<?php if (!$current): ?>
  <section class="panel"><p class="muted">Belum ada revisi untuk “<?= e($post['title']) ?>”. Revisi dibuat setiap kali tulisan disimpan.</p></section>
<?php else: ?>
<div class="rev-layout">
  <section class="panel">
    <div class="panel-head"><h3><?= count($revs) ?> revisi</h3></div>
    <ol class="rev-list">
      <?php foreach ($revs as $r): ?>
        <li><a href="<?= e(admin_url('revisions', ['id' => $id, 'rev' => (int) $r['id']])) ?>" <?= (int) $r['id'] === (int) $current['id'] ? 'class="is-active" aria-current="true"' : '' ?>>
          <strong><?= e(format_date($r['created_at'], true)) ?></strong>
          <span class="muted small"><?= e($r['display_name'] ?? 'Pengguna dihapus') ?> · <?= e(time_ago($r['created_at'])) ?></span></a></li>
      <?php endforeach; ?>
    </ol>
    <p class="muted small">Disimpan maksimal <?= MB_MAX_REVISIONS ?> revisi terakhir per tulisan.</p>
  </section>

  <section class="panel">
    <div class="panel-head">
      <h3><?= e($current['title']) ?></h3>
      <?php if ($isLive): ?>
        <?= badge('Versi saat ini', 'success') ?>
      <?php else: ?>
        <form method="post" data-confirm="Pulihkan versi ini? Judul, isi, dan ringkasan tulisan akan diganti<?= $post['status'] === 'published' ? ' dan langsung tampil di situs' : '' ?>.">
          <?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="rev" value="<?= (int) $current['id'] ?>">
          <button class="btn btn-sm" type="submit">Pulihkan versi ini</button>
        </form>
      <?php endif; ?>
    </div>
    <?php if (!$prev): ?>
      <p class="muted small">Ini revisi tertua yang tersimpan. Isinya:</p>
      <?php $renderDiff(array_map(static fn (string $l): array => ['op' => ' ', 'html' => e($l)], diff_lines($current['content'])) ?: [['op' => '…', 'html' => 'Isi kosong']]); ?>
    <?php else: ?>
      <p class="muted small">Perubahan dibandingkan revisi <?= e(format_date($prev['created_at'], true)) ?>.</p>
      <?php
      $any = false;
      foreach (['title' => 'Judul', 'excerpt' => 'Ringkasan', 'content' => 'Isi'] as $f => $label) {
          if ($current[$f] === $prev[$f]) {
              continue;
          }
          $any = true;
          // Judul & ringkasan adalah teks biasa, bukan HTML.
          $rows = $f === 'content' ? diff_rows($prev[$f], $current[$f]) : diff_rows(e($prev[$f]), e($current[$f]));
          echo '<h4>' . e($label) . '</h4>';
          $rows = diff_collapse($rows);
          $renderDiff($rows ?: [['op' => '…', 'html' => 'Hanya format yang berubah (mis. tebal, tautan, perataan); teksnya sama.']]);
      }
      if (!$any) {
          echo '<p class="muted">Tidak ada perbedaan.</p>';
      }
      ?>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php admin_footer();
