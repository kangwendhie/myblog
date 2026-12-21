<?php defined('MB_ROOT') || exit; ?>
<?php
/** @var array $meta */
$siteTitle = (string) setting('site_title', 'MyBlog');
$tagline = (string) setting('site_tagline', '');
$accent = (string) setting('accent_color', '#4f46e5');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
    $accent = '#4f46e5';
}
$docTitle = $meta['title'] !== '' ? $meta['title'] . ' — ' . $siteTitle : $siteTitle . ($tagline !== '' ? ' — ' . $tagline : '');
$themeMode = (string) setting('default_theme_mode', 'auto');
$logo = site_logo_url();
$menu = nav_menu();
$here = current_path();
$user = current_user();
?>
<!doctype html>
<html lang="<?= e(setting('site_language', 'id')) ?>" data-default-theme="<?= e($themeMode) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($docTitle) ?></title>
<meta name="description" content="<?= e(str_limit((string) $meta['description'], 160)) ?>">
<?php if ($meta['noindex']): ?><meta name="robots" content="noindex,follow"><?php endif; ?>
<?php if ($meta['canonical']): ?><link rel="canonical" href="<?= e($meta['canonical']) ?>"><?php endif; ?>
<meta property="og:site_name" content="<?= e($siteTitle) ?>">
<meta property="og:title" content="<?= e($meta['title'] ?: $siteTitle) ?>">
<meta property="og:description" content="<?= e(str_limit((string) $meta['description'], 200)) ?>">
<meta property="og:type" content="<?= e($meta['type']) ?>">
<?php if ($meta['canonical']): ?><meta property="og:url" content="<?= e($meta['canonical']) ?>"><?php endif; ?>
<?php if ($meta['image']): ?><meta property="og:image" content="<?= e($meta['image']) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif; ?>
<?php if (!empty($meta['published'])): ?><meta property="article:published_time" content="<?= e(date('c', (int) strtotime($meta['published']))) ?>"><?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($siteTitle) ?> RSS" href="<?= e(route_url('feed')) ?>">
<?php $fav = (int) setting('favicon_media_id', 0) ? q_one('SELECT * FROM {media} WHERE id = ?', [(int) setting('favicon_media_id')]) : null; ?>
<?php if ($fav): ?><link rel="icon" href="<?= e(media_url($fav)) ?>"><?php else: ?>
<link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="16" fill="' . $accent . '"/><text x="32" y="44" font-size="34" text-anchor="middle" fill="#fff" font-family="Arial" font-weight="700">' . e(mb_substr($siteTitle, 0, 1)) . '</text></svg>') ?>">
<?php endif; ?>
<script>
(function(){try{var s=localStorage.getItem('mb-theme'),d=document.documentElement.dataset.defaultTheme;
var t=s||(d==='auto'?(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):d);document.documentElement.dataset.theme=t;}catch(e){}})();
</script>
<link rel="stylesheet" href="<?= e(theme_url('assets/style.css')) ?>">
<style>:root{--accent:<?= e($accent) ?>}</style>
<?= (string) setting('header_code', '') /* kode dari admin: analytics, verifikasi, dll */ ?>
</head>
<body class="tpl-<?= e($template) ?>">
<a class="skip-link" href="#main">Langsung ke konten</a>
<div class="read-progress" aria-hidden="true"><span></span></div>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= e(route_url('')) ?>" aria-label="<?= e($siteTitle) ?> — Beranda">
      <?php if ($logo): ?>
        <img src="<?= e($logo) ?>" alt="<?= e($siteTitle) ?>" class="brand-logo">
      <?php else: ?>
        <span class="brand-mark"><?= e(mb_strtoupper(mb_substr($siteTitle, 0, 1))) ?></span>
        <span class="brand-name"><?= e($siteTitle) ?></span>
      <?php endif; ?>
    </a>

    <nav class="main-nav" id="main-nav" aria-label="Menu utama">
      <ul>
        <?php foreach ($menu as $item): ?>
          <li><a href="<?= e($item['url']) ?>"<?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?><?= rtrim($item['url'], '/') === rtrim($here, '/') ? ' aria-current="page"' : '' ?>><?= e($item['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <div class="header-actions">
      <button class="icon-btn" type="button" data-search-open aria-label="Cari">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      </button>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="Ganti mode terang/gelap">
        <svg class="i-sun" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
        <svg class="i-moon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
      </button>
      <?php if ($user): ?>
        <a class="btn btn-sm btn-soft hide-sm" href="<?= e(url('admin/')) ?>">Dasbor</a>
      <?php endif; ?>
      <button class="icon-btn menu-toggle" type="button" data-menu-toggle aria-controls="main-nav" aria-expanded="false" aria-label="Buka menu">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
    </div>
  </div>
</header>

<div class="search-overlay" data-search-overlay hidden>
  <form class="search-box" action="<?= e(route_url('search')) ?>" method="get" role="search">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input type="search" name="q" placeholder="Cari tulisan…" aria-label="Kata kunci" value="<?= e($_GET['q'] ?? '') ?>" autocomplete="off">
    <button type="button" class="icon-btn" data-search-close aria-label="Tutup">✕</button>
  </form>
</div>

<?php foreach (take_flashes() as $f): ?>
  <div class="container"><div class="notice notice-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div></div>
<?php endforeach; ?>

<main id="main" class="site-main">
