<?php defined('MB_ROOT') || exit; ?>
<?php
/** @var array $post @var array $categories @var array $tags @var array $related @var ?array $prev @var ?array $next */
$img = post_picture($post, '(max-width: 1040px) 100vw, 1000px', false, ['itemprop' => 'image']);
$shareUrl = rawurlencode(abs_url(post_url($post)));
$shareTitle = rawurlencode($post['title']);
?>
<article class="post" itemscope itemtype="https://schema.org/BlogPosting">
  <header class="post-header container narrow">
    <?php if ($post['status'] !== 'published' || is_scheduled($post)): ?>
      <div class="notice notice-info">Pratinjau — tulisan ini belum terbit untuk publik.</div>
    <?php endif; ?>
    <div class="chips">
      <?php foreach ($categories as $c): ?><a class="chip" href="<?= e(term_url($c)) ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
    </div>
    <h1 class="post-title" itemprop="headline"><?= e($post['title']) ?></h1>
    <?php if (trim((string) $post['excerpt']) !== ''): ?><p class="post-lead"><?= e($post['excerpt']) ?></p><?php endif; ?>
    <div class="byline byline-lg">
      <span class="avatar" style="--h:<?= color_from((string) $post['author_name']) ?>"><?= e(initials((string) $post['author_name'])) ?></span>
      <span>
        <a href="<?= e(author_url((string) $post['author_username'])) ?>" itemprop="author"><?= e($post['author_name']) ?></a>
        <small>
          <time datetime="<?= e(date('c', (int) strtotime($post['published_at']))) ?>" itemprop="datePublished"><?= e(format_date($post['published_at'])) ?></time>
          · <?= reading_time((string) $post['content']) ?> menit baca
          · <?= number_format((int) $post['views'], 0, ',', '.') ?>× dibaca
        </small>
      </span>
    </div>
  </header>

  <?php if ($img): ?>
    <figure class="post-cover container wide">
      <?= $img ?>
    </figure>
  <?php endif; ?>

  <div class="container narrow post-layout">
    <aside class="share" aria-label="Bagikan">
      <a href="https://wa.me/?text=<?= $shareTitle ?>%20<?= $shareUrl ?>" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp" title="WhatsApp">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 21l1.6-4.8A8.5 8.5 0 1 1 8 19.6L3 21z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 .8a4 4 0 0 1-1.8-1.8l.8-1-1-2L9 9.5z"/></svg></a>
      <a href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" target="_blank" rel="noopener" aria-label="Bagikan ke Facebook" title="Facebook">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v6h4v-6h3l1-4h-4V8z"/></svg></a>
      <a href="https://twitter.com/intent/tweet?url=<?= $shareUrl ?>&text=<?= $shareTitle ?>" target="_blank" rel="noopener" aria-label="Bagikan ke X" title="X">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4l16 16M20 4 4 20"/></svg></a>
      <button type="button" data-copy="<?= e(abs_url(post_url($post))) ?>" aria-label="Salin tautan" title="Salin tautan">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg></button>
    </aside>

    <div class="prose" itemprop="articleBody">
      <?= optimize_content_images((string) $post['content'], $img !== null) /* sudah disanitasi saat disimpan */ ?>
    </div>
  </div>

  <footer class="container narrow post-footer">
    <?php if ($tags): ?>
      <div class="tags">
        <?php foreach ($tags as $t): ?><a class="tag" href="<?= e(term_url($t)) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="author-box">
      <span class="avatar avatar-lg" style="--h:<?= color_from((string) $post['author_name']) ?>"><?= e(initials((string) $post['author_name'])) ?></span>
      <div>
        <p class="eyebrow">Ditulis oleh</p>
        <h3><a href="<?= e(author_url((string) $post['author_username'])) ?>"><?= e($post['author_name']) ?></a></h3>
        <?php if (!empty($post['author_bio'])): ?><p><?= e($post['author_bio']) ?></p><?php endif; ?>
      </div>
    </div>

    <?php if ($prev || $next): ?>
    <nav class="post-nav" aria-label="Tulisan lain">
      <?php if ($prev): ?><a class="prev" href="<?= e(route_url($prev['slug'])) ?>"><small>← Sebelumnya</small><span><?= e($prev['title']) ?></span></a><?php else: ?><span></span><?php endif; ?>
      <?php if ($next): ?><a class="next" href="<?= e(route_url($next['slug'])) ?>"><small>Berikutnya →</small><span><?= e($next['title']) ?></span></a><?php endif; ?>
    </nav>
    <?php endif; ?>
  </footer>
</article>

<?php include __DIR__ . '/../partials/comments.php'; ?>

<?php if ($related): ?>
<section class="container section">
  <div class="section-head"><h2>Tulisan terkait</h2></div>
  <div class="card-grid">
    <?php foreach ($related as $p) { include __DIR__ . '/../partials/card.php'; } ?>
  </div>
</section>
<?php endif; ?>
