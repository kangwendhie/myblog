<?php
/**
 * Form pengguna bersama untuk user-edit.php dan profile.php.
 * Variabel: $editUser (?array), $isProfile (bool), $me (array)
 */
declare(strict_types=1);

defined('MB_ADMIN') || exit;

$errors = [];
if (is_post()) {
    $username = trim((string) ($_POST['username'] ?? ($editUser['username'] ?? '')));
    $email = trim((string) ($_POST['email'] ?? ''));
    $display = mb_substr(trim(strip_tags((string) ($_POST['display_name'] ?? ''))), 0, 120);
    $bio = mb_substr(trim(strip_tags((string) ($_POST['bio'] ?? ''))), 0, 1000);
    $website = trim((string) ($_POST['website'] ?? ''));
    $role = $isProfile ? $me['role'] : (string) ($_POST['role'] ?? 'author');
    $pw = (string) ($_POST['password'] ?? '');
    $pw2 = (string) ($_POST['password2'] ?? '');
    $uid = (int) ($editUser['id'] ?? 0);

    if (!$editUser && !preg_match('/^[a-zA-Z0-9_.\-]{3,60}$/', $username)) {
        $errors[] = 'Nama pengguna 3–60 karakter (huruf, angka, titik, minus, garis bawah).';
    }
    if (!$editUser && q_val('SELECT id FROM {users} WHERE username = ?', [$username])) {
        $errors[] = 'Nama pengguna sudah dipakai.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email tidak valid.';
    } elseif (q_val('SELECT id FROM {users} WHERE email = ? AND id <> ?', [$email, $uid])) {
        $errors[] = 'Email sudah dipakai pengguna lain.';
    }
    if (!isset(MB_ROLES[$role])) {
        $errors[] = 'Peran tidak valid.';
    }
    if ($website !== '' && !preg_match('#^https?://#i', $website)) {
        $errors[] = 'Situs web harus diawali http:// atau https://';
    }
    if (!$editUser || $pw !== '') {
        if ($err = validate_password($pw)) {
            $errors[] = $err;
        } elseif ($pw !== $pw2) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }
    }
    if ($isProfile && $pw !== '' && !password_verify((string) ($_POST['current_password'] ?? ''), $me['password'])) {
        $errors[] = 'Kata sandi saat ini salah.';
    }
    if ($editUser && $editUser['role'] === 'admin' && $role !== 'admin'
        && (int) q_val("SELECT COUNT(*) FROM {users} WHERE role = 'admin'") <= 1) {
        $errors[] = 'Harus ada minimal satu administrator.';
    }

    if (!$errors) {
        $data = ['email' => $email, 'display_name' => $display !== '' ? $display : $username, 'bio' => $bio,
            'website' => $website !== '' ? $website : null, 'role' => $role];
        if ($pw !== '') {
            $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
        }
        if ($editUser) {
            db_update('users', $data, $uid);
            if ($uid === (int) $me['id'] && isset($data['password'])) {
                refresh_session_password($data['password']);
            }
            flash($isProfile ? 'Profil diperbarui.' : 'Pengguna diperbarui.');
        } else {
            $data['username'] = $username;
            $data['created_at'] = now();
            $uid = db_insert('users', $data);
            flash('Pengguna "' . $username . '" ditambahkan.');
        }
        redirect($isProfile ? admin_url('profile') : admin_url('user-edit', ['id' => $uid]));
    }
    $editUser = array_merge($editUser ?? [], ['username' => $username, 'email' => $email, 'display_name' => $display,
        'bio' => $bio, 'website' => $website, 'role' => $role]);
}
$u = $editUser ?? ['username' => '', 'email' => '', 'display_name' => '', 'bio' => '', 'website' => '', 'role' => 'author'];
$isNewUser = empty($u['id']);
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="grid-side" autocomplete="off">
  <?= csrf_field() ?>
  <section class="panel">
    <div class="panel-head"><h3>Informasi akun</h3></div>
    <div class="form-grid">
      <label class="field"><span>Nama pengguna</span>
        <input type="text" name="username" value="<?= e($u['username']) ?>" <?= $isNewUser ? 'required' : 'disabled' ?>>
        <?php if (!$isNewUser): ?><small class="muted">Nama pengguna tidak dapat diubah.</small><?php endif; ?></label>
      <label class="field"><span>Email</span><input type="email" name="email" required value="<?= e($u['email']) ?>"></label>
      <label class="field"><span>Nama tampilan</span><input type="text" name="display_name" value="<?= e($u['display_name']) ?>"></label>
      <label class="field"><span>Situs web</span><input type="url" name="website" value="<?= e($u['website'] ?? '') ?>" placeholder="https://"></label>
      <?php if (!$isProfile): ?>
        <label class="field"><span>Peran</span>
          <select name="role">
            <?php foreach (MB_ROLE_LABELS as $rk => $rl): ?><option value="<?= e($rk) ?>" <?= $u['role'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?>
          </select>
          <small class="muted">Penulis: tulisan sendiri · Editor: semua konten · Administrator: akses penuh.</small></label>
      <?php endif; ?>
      <label class="field span-2"><span>Bio singkat</span><textarea name="bio" rows="3" placeholder="Ditampilkan di bawah tulisan Anda."><?= e($u['bio'] ?? '') ?></textarea></label>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><h3><?= $isNewUser ? 'Kata sandi' : 'Ganti kata sandi' ?></h3></div>
    <div class="stack">
      <?php if ($isProfile): ?><label class="field"><span>Kata sandi saat ini</span><input type="password" name="current_password" autocomplete="current-password"></label><?php endif; ?>
      <label class="field"><span>Kata sandi baru</span><input type="password" name="password" minlength="8" autocomplete="new-password" <?= $isNewUser ? 'required' : '' ?>></label>
      <label class="field"><span>Ulangi kata sandi</span><input type="password" name="password2" minlength="8" autocomplete="new-password" <?= $isNewUser ? 'required' : '' ?>></label>
      <?php if (!$isNewUser): ?><small class="muted">Kosongkan jika tidak ingin mengganti.</small><?php endif; ?>
      <button class="btn" type="submit"><?= $isNewUser ? 'Tambah pengguna' : 'Simpan perubahan' ?></button>
    </div>
  </section>
</form>
