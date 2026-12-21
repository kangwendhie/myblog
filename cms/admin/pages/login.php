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
$siteTitle = (string) setting('site_title', 'MyBlog');
$accent = (string) setting('accent_color', '#4f46e5');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
    $accent = '#4f46e5';
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Masuk ‹ <?= e($siteTitle) ?></title>
<script>try{var t=localStorage.getItem('mb-admin-theme');if(t)document.documentElement.dataset.theme=t;}catch(e){}</script>
<link rel="stylesheet" href="<?= e(asset('admin/assets/admin.css')) ?>">
<style>:root{--accent:<?= e($accent) ?>}</style>
</head>
<body class="login-page">
  <div class="login-wrap">
    <a class="login-brand" href="<?= e(route_url('')) ?>">
      <span class="sb-mark"><?= e(mb_strtoupper(mb_substr($siteTitle, 0, 1))) ?></span>
      <strong><?= e($siteTitle) ?></strong>
    </a>
    <form class="login-card" method="post" autocomplete="on">
      <h1>Selamat datang kembali</h1>
      <p class="muted">Masuk untuk mengelola situs Anda.</p>
      <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <label class="field"><span>Nama pengguna atau email</span>
        <input type="text" name="login" value="<?= e($login) ?>" required autofocus autocomplete="username"></label>
      <label class="field"><span>Kata sandi</span>
        <input type="password" name="password" required autocomplete="current-password"></label>
      <button class="btn btn-block btn-lg" type="submit">Masuk</button>
    </form>
    <p class="login-foot"><a href="<?= e(route_url('')) ?>">← Kembali ke <?= e($siteTitle) ?></a></p>
  </div>
</body>
</html>
