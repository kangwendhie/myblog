<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;

$status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'spam'], true) ? (string) $_GET['status'] : '';

if (is_post()) {
    $action = (string) ($_POST['bulk_action'] ?? '');
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    if (($_POST['reply_to'] ?? '') !== '') {
        // Balas dari admin
        $parent = q_one('SELECT * FROM {comments} WHERE id = ?', [(int) $_POST['reply_to']]);
        $text = trim((string) ($_POST['reply'] ?? ''));
        if ($parent && $text !== '') {
            $me = current_user();
            q("UPDATE {comments} SET status = 'approved' WHERE id = ?", [(int) $parent['id']]);
            db_insert('comments', [
                'post_id' => (int) $parent['post_id'], 'parent_id' => (int) $parent['id'], 'user_id' => (int) $me['id'],
                'author_name' => $me['display_name'], 'author_email' => $me['email'], 'author_url' => null,
                'content' => mb_substr($text, 0, 5000), 'status' => 'approved', 'ip' => client_ip(),
                'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'created_at' => now(),
            ]);
            flash('Balasan terkirim.');
        }
    } elseif ($ids && in_array($action, ['approve', 'pending', 'spam', 'delete'], true)) {
        $in = implode(',', $ids);
        if ($action === 'delete') {
            q("DELETE FROM {comments} WHERE id IN ($in) OR parent_id IN ($in)");
        } else {
            $map = ['approve' => 'approved', 'pending' => 'pending', 'spam' => 'spam'];
            q("UPDATE {comments} SET status = ? WHERE id IN ($in)", [$map[$action]]);
        }
        flash(count($ids) . ' komentar diperbarui.');
    } elseif ($action === 'empty_spam') {
        q("DELETE FROM {comments} WHERE status = 'spam'");
        flash('Semua spam dihapus.');
    }
    redirect($_SERVER['REQUEST_URI'] ?? admin_url('comments'));
}

$counts = ['' => (int) q_val('SELECT COUNT(*) FROM {comments}')];
foreach (q_all('SELECT status, COUNT(*) n FROM {comments} GROUP BY status') as $r) {
    $counts[$r['status']] = (int) $r['n'];
}
$where = $status ? 'WHERE c.status = ?' : '';
$params = $status ? [$status] : [];
$pg = paginate($status ? ($counts[$status] ?? 0) : $counts[''], 20, (int) ($_GET['pg'] ?? 1));
$rows = q_all("SELECT c.*, p.title AS post_title, p.slug AS post_slug FROM {comments} c LEFT JOIN {posts} p ON p.id = c.post_id
    $where ORDER BY c.created_at DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['limit'], $pg['offset']]));

admin_header('Komentar', 'comments');
$tabs = ['' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'spam' => 'Spam'];
?>
<div class="toolbar">
  <nav class="tabs">
    <?php foreach ($tabs as $k => $tl): ?>
      <a href="<?= e(admin_url('comments', array_filter(['status' => $k ?: null]))) ?>" class="<?= $status === $k ? 'is-active' : '' ?>"><?= e($tl) ?> <em><?= $counts[$k] ?? 0 ?></em></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($status === 'spam' && ($counts['spam'] ?? 0)): ?>
    <form method="post" data-confirm="Hapus semua komentar spam?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm danger" name="bulk_action" value="empty_spam">Kosongkan spam</button></form>
  <?php endif; ?>
</div>

<form method="post" class="panel panel-flush" data-bulk-form>
  <?= csrf_field() ?>
  <div class="bulk-bar">
    <select name="bulk_action">
      <option value="">Aksi massal</option>
      <option value="approve">Setujui</option><option value="pending">Tunda</option><option value="spam">Tandai spam</option><option value="delete">Hapus</option>
    </select>
    <button class="btn btn-ghost btn-sm" type="submit">Terapkan</button>
  </div>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th class="col-check"><input type="checkbox" data-check-all aria-label="Pilih semua"></th><th>Penulis</th><th>Komentar</th><th class="hide-md">Tulisan</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="4" class="empty-cell">Tidak ada komentar.</td></tr><?php endif; ?>
    <?php foreach ($rows as $c): ?>
      <tr class="<?= $c['status'] === 'pending' ? 'row-pending' : '' ?>">
        <td class="col-check"><input type="checkbox" name="ids[]" value="<?= (int) $c['id'] ?>"></td>
        <td class="col-author">
          <div class="title-cell">
            <img class="thumb round" src="<?= e(gravatar((string) $c['author_email'], 64)) ?>" alt="">
            <div><strong><?= e($c['author_name']) ?></strong><div class="muted small"><?= e($c['author_email']) ?><br><?= e($c['ip'] ?? '') ?></div></div>
          </div>
        </td>
        <td>
          <div class="muted small"><?= e(format_date($c['created_at'], true)) ?>
            <?= $c['status'] === 'pending' ? badge('Menunggu', 'warning') : ($c['status'] === 'spam' ? badge('Spam', 'danger') : '') ?>
            <?= (int) $c['parent_id'] ? '· balasan' : '' ?></div>
          <div class="comment-content"><?= nl2br(e($c['content'])) ?></div>
          <div class="row-actions">
            <?php if ($c['status'] !== 'approved'): ?><button type="submit" name="bulk_action" value="approve" data-single="<?= (int) $c['id'] ?>" class="ok">Setujui</button><?php else: ?><button type="submit" name="bulk_action" value="pending" data-single="<?= (int) $c['id'] ?>">Tunda</button><?php endif; ?>
            <button type="button" data-reply-toggle="<?= (int) $c['id'] ?>">Balas</button>
            <?php if ($c['status'] !== 'spam'): ?><button type="submit" name="bulk_action" value="spam" data-single="<?= (int) $c['id'] ?>">Spam</button><?php endif; ?>
            <button type="submit" name="bulk_action" value="delete" class="danger" data-single="<?= (int) $c['id'] ?>" data-confirm="Hapus komentar ini beserta balasannya?">Hapus</button>
          </div>
          <div class="reply-box" id="reply-<?= (int) $c['id'] ?>" hidden>
            <textarea rows="3" placeholder="Tulis balasan…" data-reply-text></textarea>
            <button type="button" class="btn btn-sm" data-reply-send="<?= (int) $c['id'] ?>">Kirim balasan</button>
          </div>
        </td>
        <td class="hide-md"><?php if ($c['post_slug']): ?><a href="<?= e(route_url($c['post_slug'])) ?>#comment-<?= (int) $c['id'] ?>" target="_blank" rel="noopener"><?= e($c['post_title']) ?></a><?php else: ?><span class="muted">(dihapus)</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= admin_pagination($pg, array_filter(['p' => 'comments', 'status' => $status ?: null])) ?>
</form>
<form method="post" id="reply-form" hidden><?= csrf_field() ?><input type="hidden" name="reply_to"><textarea name="reply"></textarea></form>
<?php admin_footer();
