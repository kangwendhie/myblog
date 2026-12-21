<?php
/** Buat kata sandi baru dari tautan email. */
declare(strict_types=1);

defined('MB_ADMIN') || exit;

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$reset = find_password_reset($token);
$error = '';
if ($reset && is_post()) {
    verify_csrf();
    $pw = (string) ($_POST['password'] ?? '');
    $error = validate_password($pw) ?? '';
    if ($error === '' && !hash_equals($pw, (string) ($_POST['password2'] ?? ''))) {
        $error = 'Konfirmasi kata sandi tidak sama.';
    }
    if ($error === '') {
        complete_password_reset($reset, $pw);
        if (current_user()) {
            logout();
        }
        flash('Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
        redirect(admin_url('login'));
    }
}
auth_header('Buat kata sandi baru');
?>
    <?php if (!$reset): ?>
      <div class="login-card">
        <h1>Tautan tidak berlaku</h1>
        <p class="muted">Tautan reset kata sandi ini salah, sudah dipakai, atau sudah kedaluwarsa (berlaku <?= MB_RESET_TTL_MINUTES ?> menit).</p>
        <a class="btn btn-block btn-lg" href="<?= e(admin_url('forgot')) ?>">Minta tautan baru</a>
      </div>
    <?php else: ?>
      <form class="login-card" method="post" action="<?= e(admin_url('reset')) ?>">
        <h1>Buat kata sandi baru</h1>
        <p class="muted">Untuk akun <strong><?= e($reset['username']) ?></strong>. Minimal 8 karakter.</p>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <input type="text" name="username" value="<?= e($reset['username']) ?>" autocomplete="username" hidden>
        <label class="field"><span>Kata sandi baru</span>
          <input type="password" name="password" required minlength="8" autofocus autocomplete="new-password"></label>
        <label class="field"><span>Ulangi kata sandi baru</span>
          <input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
        <button class="btn btn-block btn-lg" type="submit">Simpan kata sandi</button>
      </form>
    <?php endif; ?>
<?php auth_footer(admin_url('login'), '← Kembali ke halaman masuk');
