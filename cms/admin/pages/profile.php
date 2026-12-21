<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */
$editUser = $me;
$isProfile = true;
ob_start();
require __DIR__ . '/_user-form.php';
$form = ob_get_clean();
admin_header('Profil saya', 'profile', '<a class="btn btn-ghost btn-sm" href="' . e(author_url((string) $me['username'])) . '" target="_blank" rel="noopener">' . icon('external') . ' Halaman penulis</a>');
echo $form;
admin_footer();
