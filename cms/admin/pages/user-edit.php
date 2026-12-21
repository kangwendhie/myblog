<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */
$id = (int) ($_GET['id'] ?? 0);
$editUser = $id ? q_one('SELECT * FROM {users} WHERE id = ?', [$id]) : null;
if ($id && !$editUser) {
    flash('Pengguna tidak ditemukan.', 'error');
    redirect(admin_url('users'));
}
$isProfile = false;
ob_start();
require __DIR__ . '/_user-form.php';
$form = ob_get_clean();
admin_header($editUser ? 'Edit pengguna' : 'Tambah pengguna', 'users', '<a class="btn btn-ghost btn-sm" href="' . e(admin_url('users')) . '">← Semua pengguna</a>');
echo $form;
admin_footer();
