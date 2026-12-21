<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

if (is_post() && ($_POST['action'] ?? '') === 'delete') {
    $uid = (int) ($_POST['id'] ?? 0);
    if ($uid === (int) $me['id']) {
        flash('Anda tidak dapat menghapus akun sendiri.', 'error');
    } elseif ($u = q_one('SELECT * FROM {users} WHERE id = ?', [$uid])) {
        if ($u['role'] === 'admin' && (int) q_val("SELECT COUNT(*) FROM {users} WHERE role = 'admin'") <= 1) {
            flash('Tidak dapat menghapus administrator terakhir.', 'error');
        } else {
            // Alihkan semua tulisan ke admin yang menghapus.
            q('UPDATE {posts} SET author_id = ? WHERE author_id = ?', [(int) $me['id'], $uid]);
            q('DELETE FROM {users} WHERE id = ?', [$uid]);
            flash('Pengguna "' . $u['username'] . '" dihapus. Tulisannya dialihkan ke akun Anda.');
        }
    }
    redirect(admin_url('users'));
}

if (is_post() && ($_POST['action'] ?? '') === 'send_reset') {
    $u = q_one('SELECT * FROM {users} WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
    if ($u) {
        $token = create_password_reset($u, client_ip());
        [$ok, $err] = send_password_reset_email($u, $token);
        flash($ok ? 'Tautan reset kata sandi dikirim ke ' . $u['email'] . '.' : 'Gagal mengirim email: ' . $err . ' Periksa Pengaturan → Email.', $ok ? 'success' : 'error');
    }
    redirect(admin_url('users'));
}

$users = q_all('SELECT u.*, (SELECT COUNT(*) FROM {posts} p WHERE p.author_id = u.id AND p.type = \'post\' AND p.status <> \'trash\') AS n
    FROM {users} u ORDER BY u.created_at ASC');

admin_header('Pengguna', 'users', '<a class="btn btn-sm" href="' . e(admin_url('user-edit')) . '">' . icon('plus') . ' Tambah pengguna</a>');
?>
<section class="panel panel-flush">
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Pengguna</th><th class="hide-sm">Email</th><th>Peran</th><th class="hide-sm">Tulisan</th><th class="hide-md">Login terakhir</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><div class="title-cell"><span class="av" style="--h:<?= color_from((string) $u['display_name']) ?>"><?= e(initials((string) $u['display_name'])) ?></span>
          <div><a class="row-title" href="<?= e(admin_url('user-edit', ['id' => $u['id']])) ?>"><?= e($u['display_name']) ?></a><div class="muted small">@<?= e($u['username']) ?><?= (int) $u['id'] === (int) $me['id'] ? ' · Anda' : '' ?></div></div></div></td>
        <td class="hide-sm"><?= e($u['email']) ?></td>
        <td><?= badge(MB_ROLE_LABELS[$u['role']] ?? $u['role'], $u['role'] === 'admin' ? 'info' : 'muted') ?></td>
        <td class="hide-sm"><?= (int) $u['n'] ?></td>
        <td class="hide-md"><?= $u['last_login'] ? e(time_ago($u['last_login'])) : '<span class="muted">Belum pernah</span>' ?></td>
        <td class="col-actions">
          <a class="btn btn-ghost btn-xs" href="<?= e(admin_url('user-edit', ['id' => $u['id']])) ?>">Edit</a>
          <?php if ((int) $u['id'] !== (int) $me['id']): ?>
          <form method="post" class="inline" data-confirm="Kirim email berisi tautan untuk membuat kata sandi baru ke <?= e($u['email']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="send_reset"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <button class="btn btn-ghost btn-xs" type="submit" title="Kirim tautan reset kata sandi lewat email">Reset sandi</button>
          </form>
          <form method="post" class="inline" data-confirm="Hapus pengguna <?= e($u['username']) ?>? Tulisannya akan dialihkan ke akun Anda.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <button class="btn btn-ghost btn-xs danger" type="submit">Hapus</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php admin_footer();
