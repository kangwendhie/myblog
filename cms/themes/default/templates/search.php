<?php defined('MB_ROOT') || exit; ?>
<?php /** @var string $q @var array $posts @var array $pg */ ?>
<section class="page-head">
  <div class="container">
    <p class="eyebrow">Pencarian</p>
    <h1><?= $q !== '' ? 'Hasil untuk “' . e($q) . '”' : 'Cari tulisan' ?></h1>
    <form class="search-inline" action="<?= e(route_url('search')) ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ketik kata kunci…" aria-label="Kata kunci">
      <button class="btn" type="submit">Cari</button>
    </form>
    <?php if ($q !== ''): ?><p class="muted"><?= (int) $pg['total'] ?> hasil ditemukan</p><?php endif; ?>
  </div>
</section>
<section class="container section">
  <?php if ($posts): ?>
    <div class="card-grid">
      <?php foreach ($posts as $p) { include __DIR__ . '/../partials/card.php'; } ?>
    </div>
    <?= pagination_html($pg, 'search', $pageQuery) ?>
  <?php elseif ($q !== ''): ?>
    <div class="empty"><p>Tidak ada tulisan yang cocok. Coba kata kunci lain.</p></div>
  <?php endif; ?>
</section>
