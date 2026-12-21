<?php defined('MB_ROOT') || exit; ?>
<?php /** @var string $kicker @var string $heading @var string $intro @var array $posts @var array $pg @var string $pageBase */ ?>
<section class="page-head">
  <div class="container">
    <?php if (!empty($author)): ?>
      <span class="avatar avatar-lg" style="--h:<?= color_from((string) $author['display_name']) ?>"><?= e(initials((string) $author['display_name'])) ?></span>
    <?php endif; ?>
    <p class="eyebrow"><?= e($kicker) ?></p>
    <h1><?= e($heading) ?></h1>
    <?php if ($intro !== ''): ?><p class="lead"><?= e($intro) ?></p><?php endif; ?>
    <p class="muted"><?= (int) $pg['total'] ?> tulisan</p>
  </div>
</section>
<section class="container section">
  <?php if ($posts): ?>
    <div class="card-grid">
      <?php foreach ($posts as $p) { include __DIR__ . '/../partials/card.php'; } ?>
    </div>
    <?= pagination_html($pg, $pageBase) ?>
  <?php else: ?>
    <div class="empty"><p>Belum ada tulisan di sini.</p><a class="btn" href="<?= e(route_url('')) ?>">Kembali ke beranda</a></div>
  <?php endif; ?>
</section>
