<?php
/** Lupa kata sandi: minta tautan reset lewat email. */
declare(strict_types=1);

defined('MB_ADMIN') || exit;

if (current_user()) {
    redirect(admin_url('profile'));
}
$error = null;
$sent = false;
$login = '';
if (is_post()) {
    verify_csrf();
    $login = mb_substr(trim((string) ($_POST['login'] ?? '')), 0, 190);
    if ($login === '') {
        $error = 'Isi nama pengguna atau email Anda.';
    } else {
        $error = request_password_reset($login);
        $sent = $error === null;
    }
}
auth_header('Lupa kata sandi');
?>
    <?php if ($sent): ?>
      <div class="login-card">
        <h1>Periksa email Anda</h1>
        <p class="muted">Jika akun <strong><?= e($login) ?></strong> terdaftar, kami telah mengirim tautan untuk membuat kata sandi baru.
          Tautan berlaku <?= MB_RESET_TTL_MINUTES ?> menit.</p>
        <p class="muted small">Tidak menerima email dalam beberapa menit? Periksa folder <em>Spam</em>, atau hubungi administrator situs.</p>
        <a class="btn btn-block btn-lg" href="<?= e(admin_url('login')) ?>">Kembali ke halaman masuk</a>
      </div>
    <?php else: ?>
      <form class="login-card" method="post">
        <h1>Lupa kata sandi?</h1>
        <p class="muted">Masukkan nama pengguna atau email akun Anda. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <?= csrf_field() ?>
        <label class="field"><span>Nama pengguna atau email</span>
          <input type="text" name="login" value="<?= e($login) ?>" required autofocus autocomplete="username"></label>
        <button class="btn btn-block btn-lg" type="submit">Kirim tautan reset</button>
      </form>
    <?php endif; ?>
<?php auth_footer(admin_url('login'), '← Kembali ke halaman masuk');
