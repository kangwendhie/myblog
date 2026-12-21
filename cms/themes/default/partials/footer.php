<?php defined('MB_ROOT') || exit; ?>
<?php
$footCats = array_slice(get_terms('category', true), 0, 6);
$socials = social_links();
$socialIcons = [
    'facebook'  => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v6h4v-6h3l1-4h-4V8z"/>',
    'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/>',
    'x'         => '<path d="M4 4l16 16M20 4 4 20"/>',
    'youtube'   => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z"/>',
    'tiktok'    => '<path d="M15 3c.5 2.5 2 4 5 4v3c-2 0-3.6-.6-5-1.6V15a6 6 0 1 1-6-6v3a3 3 0 1 0 3 3V3z"/>',
    'linkedin'  => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>',
    'github'    => '<path d="M9 19c-4 1.5-4-2-6-2m12 4v-3.5c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1-.3-3.4 1.3a11.6 11.6 0 0 0-6 0C6.8 2.8 5.8 3.1 5.8 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4.4 9.5c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>',
];
?>
</main>

<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-about">
      <a class="brand" href="<?= e(route_url('')) ?>">
        <span class="brand-mark"><?= e(mb_strtoupper(mb_substr((string) setting('site_title', 'M'), 0, 1))) ?></span>
        <span class="brand-name"><?= e(setting('site_title', 'MyBlog')) ?></span>
      </a>
      <p><?= e(setting('site_description', setting('site_tagline', ''))) ?></p>
      <?php if ($socials): ?>
        <div class="social">
          <?php foreach ($socials as $k => $link): ?>
            <a href="<?= e($link) ?>" target="_blank" rel="noopener me" aria-label="<?= e(ucfirst($k)) ?>">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $socialIcons[$k] ?></svg>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($footCats): ?>
    <div>
      <h3 class="footer-title">Kategori</h3>
      <ul class="footer-links">
        <?php foreach ($footCats as $c): ?>
          <li><a href="<?= e(term_url($c)) ?>"><?= e($c['name']) ?> <span><?= (int) $c['post_count'] ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <div>
      <h3 class="footer-title">Navigasi</h3>
      <ul class="footer-links">
        <?php foreach (nav_menu() as $item): ?>
          <li><a href="<?= e($item['url']) ?>"><?= e($item['label']) ?></a></li>
        <?php endforeach; ?>
        <li><a href="<?= e(route_url('feed')) ?>">RSS Feed</a></li>
      </ul>
    </div>
  </div>
  <div class="container footer-bottom">
    <p><?= e(footer_text()) ?></p>
    <button class="to-top" type="button" data-to-top aria-label="Kembali ke atas">↑</button>
  </div>
</footer>
<script src="<?= e(theme_url('assets/app.js')) ?>" defer></script>
<?= (string) setting('footer_code', '') ?>
</body>
</html>
