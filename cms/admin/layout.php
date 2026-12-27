<?php
/**
 * MyBlog CMS — layout & komponen panel admin.
 */
declare(strict_types=1);

defined('MB_ADMIN') || exit;

function icon(string $name, int $size = 18): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/>',
        'history'   => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'posts'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'pages'     => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/>',
        'folder'    => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'tag'       => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'media'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
        'comments'  => '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12z"/>',
        'users'     => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'external'  => '<path d="M14 3h7v7M10 14 21 3M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'trash'     => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
        'eye'       => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'edit'      => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'upload'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'archive'   => '<rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8M10 12h4"/>',
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'redirect'  => '<path d="M4 7h11a5 5 0 0 1 0 10H9"/><path d="m12 14-3 3 3 3"/><path d="M4 7l3-3M4 7l3 3"/>',
        'moon'      => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}

function admin_url(string $page = 'dashboard', array $params = []): string
{
    $qs = http_build_query(array_merge(['p' => $page], $params));
    return url('admin/?' . $qs);
}

function badge(string $text, string $type = 'muted'): string
{
    return '<span class="badge badge-' . e($type) . '">' . e($text) . '</span>';
}

function admin_header(string $title, string $active = '', string $actions = ''): void
{
    $me = current_user();
    // Situs lama (sebelum 1.3.0) belum punya alamat situs tersimpan: ambil
    // dari permintaan administrator yang sedang login.
    if (user_can('admin') && (string) setting('site_url', '') === '') {
        update_setting('site_url', site_origin());
    }
    $pending = user_can('editor') ? (int) q_val("SELECT COUNT(*) FROM {comments} WHERE status = 'pending'") : 0;
    $nav = [
        ['dashboard', 'Dasbor', 'dashboard', admin_url(), 'author'],
        ['posts', 'Tulisan', 'posts', admin_url('posts'), 'author'],
        ['pages', 'Halaman', 'pages', admin_url('posts', ['type' => 'page']), 'editor'],
        ['categories', 'Kategori', 'folder', admin_url('terms', ['tax' => 'category']), 'editor'],
        ['tags', 'Tag', 'tag', admin_url('terms', ['tax' => 'tag']), 'editor'],
        ['media', 'Media', 'media', admin_url('media'), 'author'],
        ['comments', 'Komentar', 'comments', admin_url('comments'), 'editor'],
        ['redirects', 'Pengalihan', 'redirect', admin_url('redirects'), 'editor'],
        ['users', 'Pengguna', 'users', admin_url('users'), 'admin'],
        ['tools', 'Backup & Impor', 'archive', admin_url('tools'), 'admin'],
        ['settings', 'Pengaturan', 'settings', admin_url('settings'), 'admin'],
        ['profile', 'Profil saya', 'user', admin_url('profile'), 'author'],
    ];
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
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> ‹ <?= e($siteTitle) ?> — Admin</title>
<script>try{var t=localStorage.getItem('mb-admin-theme');if(t)document.documentElement.dataset.theme=t;}catch(e){}</script>
<link rel="stylesheet" href="<?= e(asset('admin/assets/admin.css')) ?>">
<style>:root{--accent:<?= e($accent) ?>}</style>
</head>
<body>
<div class="admin">
  <aside class="sidebar" id="sidebar">
    <a class="sb-brand" href="<?= e(admin_url()) ?>">
      <span class="sb-mark"><?= e(mb_strtoupper(mb_substr($siteTitle, 0, 1))) ?></span>
      <span><strong><?= e($siteTitle) ?></strong><small>MyBlog CMS <?= e(MB_VERSION) ?></small></span>
    </a>
    <a class="btn btn-block sb-new" href="<?= e(admin_url('post-edit')) ?>"><?= icon('plus') ?> Tulisan baru</a>
    <nav class="sb-nav">
      <?php foreach ($nav as [$key, $label, $ico, $href, $role]): if (!user_can($role)) { continue; } ?>
        <a href="<?= e($href) ?>" class="<?= $active === $key ? 'is-active' : '' ?>">
          <?= icon($ico) ?><span><?= e($label) ?></span>
          <?php if ($key === 'comments' && $pending): ?><em class="count"><?= $pending ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sb-foot">
      <a href="<?= e(route_url('')) ?>" target="_blank" rel="noopener"><?= icon('external') ?><span>Lihat situs</span></a>
    </div>
  </aside>
  <div class="sb-backdrop" data-sb-close></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn sb-toggle" type="button" data-sb-toggle aria-label="Menu"><?= icon('menu', 22) ?></button>
      <h1 class="page-title"><?= e($title) ?></h1>
      <div class="topbar-actions">
        <?= $actions ?>
        <button class="icon-btn" type="button" data-admin-theme aria-label="Mode gelap"><?= icon('moon') ?></button>
        <div class="user-menu">
          <button class="user-chip" type="button" data-dropdown>
            <span class="av" style="--h:<?= color_from((string) $me['display_name']) ?>"><?= e(initials((string) $me['display_name'])) ?></span>
            <span class="hide-sm"><?= e($me['display_name']) ?></span>
          </button>
          <div class="dropdown">
            <div class="dd-head"><strong><?= e($me['display_name']) ?></strong><small><?= e(MB_ROLE_LABELS[$me['role']] ?? $me['role']) ?></small></div>
            <a href="<?= e(admin_url('profile')) ?>"><?= icon('user') ?> Profil saya</a>
            <a href="<?= e(route_url('')) ?>" target="_blank" rel="noopener"><?= icon('external') ?> Lihat situs</a>
            <form method="post" action="<?= e(admin_url('logout')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?> Keluar</button></form>
          </div>
        </div>
      </div>
    </header>
    <div class="content">
      <?php foreach (take_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" data-autohide><?= e($f['message']) ?></div>
      <?php endforeach; ?>
    <?php
}

/** Kerangka halaman login / lupa / reset kata sandi (tanpa sidebar). */
function auth_header(string $title): void
{
    $siteTitle = (string) setting('site_title', 'MyBlog');
    $accent = (string) setting('accent_color', '#4f46e5');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
        $accent = '#4f46e5';
    }
    header('Referrer-Policy: no-referrer'); // token reset tidak bocor lewat Referer
    ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> ‹ <?= e($siteTitle) ?></title>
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
<?php
}

function auth_footer(string $backHref = '', string $backLabel = ''): void
{
    $siteTitle = (string) setting('site_title', 'MyBlog');
    $backHref = $backHref ?: route_url('');
    $backLabel = $backLabel ?: '← Kembali ke ' . $siteTitle;
    ?>
    <p class="login-foot"><a href="<?= e($backHref) ?>"><?= e($backLabel) ?></a></p>
  </div>
</body>
</html>
<?php
}

function admin_footer(): void
{
    ?>
    </div>
    <footer class="admin-foot">MyBlog CMS <?= e(MB_VERSION) ?> · PHP <?= e(PHP_VERSION) ?></footer>
  </div>
</div>
<script>window.MB = { api: <?= json_encode(admin_url('media-api')) ?>, csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= e(asset('admin/assets/admin.js')) ?>"></script>
</body>
</html>
    <?php
}

/** Paginasi sederhana untuk tabel admin. */
function admin_pagination(array $pg, array $params): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $page = $params['p'] ?? 'dashboard';
    unset($params['p']);
    $html = '<div class="table-pg"><span>Halaman ' . $pg['page'] . ' dari ' . $pg['pages'] . ' · ' . $pg['total'] . ' item</span><div>';
    if ($pg['page'] > 1) {
        $html .= '<a class="btn btn-ghost btn-sm" href="' . e(admin_url($page, array_merge($params, ['pg' => $pg['page'] - 1]))) . '">‹ Sebelumnya</a>';
    }
    if ($pg['page'] < $pg['pages']) {
        $html .= '<a class="btn btn-ghost btn-sm" href="' . e(admin_url($page, array_merge($params, ['pg' => $pg['page'] + 1]))) . '">Berikutnya ›</a>';
    }
    return $html . '</div></div>';
}

/** Modal pemilih media (dipakai editor & gambar unggulan). */
function media_modal(): string
{
    return '<div class="modal" id="media-modal" hidden>
  <div class="modal-box">
    <div class="modal-head"><h2>Pustaka media</h2><button type="button" class="icon-btn" data-modal-close aria-label="Tutup">✕</button></div>
    <div class="modal-tools">
      <label class="btn btn-sm">' . icon('upload') . ' Unggah file<input type="file" accept="image/*,application/pdf" multiple hidden data-modal-upload></label>
      <input type="search" placeholder="Cari media…" data-modal-search>
    </div>
    <div class="modal-body"><div class="media-grid" data-modal-grid><p class="muted">Memuat…</p></div></div>
    <div class="modal-foot"><span class="muted" data-modal-info>Pilih satu gambar</span><button type="button" class="btn" data-modal-insert disabled>Gunakan</button></div>
  </div>
</div>';
}
