<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;

if (current_user()) {
    redirect(admin_url());
}
$error = '';
$login = '';
if (is_post()) {
    verify_csrf();
    $login = trim((string) ($_POST['login'] ?? ''));
    [$ok, $error] = attempt_login($login, (string) ($_POST['password'] ?? ''));
    if ($ok) {
        $next = (string) ($_GET['next'] ?? '');
        // Hanya izinkan redirect ke path lokal di bawah /admin.
        if ($next === '' || !str_starts_with($next, url('admin/')) || str_contains($next, '//') || str_contains($next, '\\')) {
            $next = admin_url();
        }
        redirect($next);
    }
}
auth_header('Masuk');
?>
    <form class="login-card" method="post" autocomplete="on">
      <h1>Selamat datang kembali</h1>
      <p class="muted">Masuk untuk mengelola situs Anda.</p>
      <?php foreach (take_flashes() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
      <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <label class="field"><span>Nama pengguna atau email</span>
        <input type="text" name="login" value="<?= e($login) ?>" required autofocus autocomplete="username"></label>
      <label class="field"><span class="label-row">Kata sandi <a href="<?= e(admin_url('forgot')) ?>">Lupa kata sandi?</a></span>
        <input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-block btn-lg" type="submit">Masuk</button>
    </form>
<?php auth_footer();
