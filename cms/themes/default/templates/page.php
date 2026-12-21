<?php defined('MB_ROOT') || exit; ?>
<?php /** @var array $post */ $img = post_picture($post, '(max-width: 1040px) 100vw, 1000px', false); $full = $post['template'] === 'full-width'; ?>
<article class="post page">
  <header class="post-header container <?= $full ? 'wide' : 'narrow' ?>">
    <?php if ($post['status'] !== 'published'): ?><div class="notice notice-info">Pratinjau — halaman ini belum terbit.</div><?php endif; ?>
    <h1 class="post-title"><?= e($post['title']) ?></h1>
  </header>
  <?php if ($img): ?>
    <figure class="post-cover container wide"><?= $img ?></figure>
  <?php endif; ?>
  <div class="container <?= $full ? 'wide' : 'narrow' ?>">
    <div class="prose"><?= optimize_content_images((string) $post['content'], $img !== null) ?></div>
  </div>
</article>
<?php if ($commentsOpen || $commentCount) { include __DIR__ . '/../partials/comments.php'; } ?>
