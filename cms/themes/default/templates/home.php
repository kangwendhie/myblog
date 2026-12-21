<?php defined('MB_ROOT') || exit; ?>
<?php
/** @var ?array $hero @var array $posts @var array $pg @var array $popular */
$cats = array_slice(get_terms('category', true), 0, 8);
?>
<?php if ($hero): $himg = post_image($hero, 'full'); $hcat = $hero['categories'][0] ?? null; ?>
<section class="hero">
  <div class="container hero-grid">
    <div class="hero-text">
      <p class="eyebrow"><?= e(setting('site_tagline', 'Tulisan terbaru')) ?></p>
      <?php if ($hcat): ?><a class="chip" href="<?= e(term_url($hcat)) ?>"><?= e($hcat['name']) ?></a><?php endif; ?>
      <h1 class="hero-title"><a href="<?= e(post_url($hero)) ?>"><?= e($hero['title']) ?></a></h1>
      <p class="hero-excerpt"><?= e(post_excerpt($hero, 200)) ?></p>
      <div class="byline">
        <span class="avatar" style="--h:<?= color_from((string) $hero['author_name']) ?>"><?= e(initials((string) $hero['author_name'])) ?></span>
        <span><a href="<?= e(author_url((string) $hero['author_username'])) ?>"><?= e($hero['author_name']) ?></a>
          <small><?= e(format_date($hero['published_at'])) ?> · <?= reading_time((string) $hero['content']) ?> mnt baca</small></span>
      </div>
      <a class="btn" href="<?= e(post_url($hero)) ?>">Baca selengkapnya <span aria-hidden="true">→</span></a>
    </div>
    <a class="hero-media" href="<?= e(post_url($hero)) ?>" tabindex="-1" aria-hidden="true">
      <?php if ($himg): ?>
        <img src="<?= e($himg) ?>" alt="<?= e($hero['img_alt'] ?: $hero['title']) ?>">
      <?php else: ?>
        <span class="ph" style="<?= e(placeholder_style($hero)) ?>"><?= e(initials($hero['title'])) ?></span>
      <?php endif; ?>
    </a>
  </div>
</section>
<?php else: ?>
<section class="page-head">
  <div class="container">
    <h1><?= e(setting('site_title', 'MyBlog')) ?></h1>
    <p class="lead"><?= e(setting('site_tagline', '')) ?></p>
  </div>
</section>
<?php endif; ?>

<?php if ($cats): ?>
<div class="container">
  <nav class="cat-bar" aria-label="Kategori">
    <a class="pill is-active" href="<?= e(route_url('')) ?>">Semua</a>
    <?php foreach ($cats as $c): ?><a class="pill" href="<?= e(term_url($c)) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
  </nav>
</div>
<?php endif; ?>

<section class="container section">
  <div class="section-head">
    <h2><?= $pg['page'] > 1 ? 'Tulisan — halaman ' . (int) $pg['page'] : 'Tulisan terbaru' ?></h2>
  </div>
  <?php if ($posts): ?>
    <div class="card-grid">
      <?php foreach ($posts as $p) { include __DIR__ . '/../partials/card.php'; } ?>
    </div>
    <?= pagination_html($pg, '') ?>
  <?php elseif (!$hero): ?>
    <div class="empty">
      <p>Belum ada tulisan yang diterbitkan.</p>
      <?php if (current_user()): ?><a class="btn" href="<?= e(url('admin/?p=post-edit')) ?>">Tulis tulisan pertama</a><?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<?php if (count($popular) >= 2): ?>
<section class="container section">
  <div class="section-head"><h2>Paling banyak dibaca</h2></div>
  <ol class="popular-list">
    <?php foreach ($popular as $i => $p): ?>
      <li>
        <span class="num"><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
        <div>
          <a href="<?= e(post_url($p)) ?>"><?= e($p['title']) ?></a>
          <small><?= e($p['author_name']) ?> · <?= e(format_date($p['published_at'])) ?></small>
        </div>
      </li>
    <?php endforeach; ?>
  </ol>
</section>
<?php endif; ?>

<section class="container section">
  <div class="newsletter">
    <div>
      <h2>Ikuti tulisan terbaru</h2>
      <p>Berlangganan lewat RSS dan dapatkan pembaruan langsung di aplikasi pembaca favorit Anda.</p>
    </div>
    <a class="btn btn-light" href="<?= e(route_url('feed')) ?>">Berlangganan RSS</a>
  </div>
</section>
