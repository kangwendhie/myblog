<?php defined('MB_ROOT') || exit; ?>
<section class="page-head center">
  <div class="container">
    <p class="big-404">404</p>
    <h1>Halaman tidak ditemukan</h1>
    <p class="lead">Halaman yang Anda cari mungkin telah dipindahkan atau tidak pernah ada.</p>
    <form class="search-inline" action="<?= e(route_url('search')) ?>" method="get" role="search">
      <input type="search" name="q" placeholder="Cari tulisan…" aria-label="Kata kunci">
      <button class="btn" type="submit">Cari</button>
    </form>
  </div>
</section>
<?php if (!empty($latest)): ?>
<section class="container section">
  <div class="section-head"><h2>Tulisan terbaru</h2></div>
  <div class="card-grid">
    <?php foreach ($latest as $p) { include __DIR__ . '/../partials/card.php'; } ?>
  </div>
</section>
<?php endif; ?>
