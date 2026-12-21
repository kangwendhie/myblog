<?php defined('MB_ROOT') || exit; ?>
<?php
/** @var array $p  tulisan */
$img = post_image($p, 'thumb');
$cat = $p['categories'][0] ?? null;
?>
<article class="card">
  <a class="card-media" href="<?= e(post_url($p)) ?>" tabindex="-1" aria-hidden="true">
    <?php if ($img): ?>
      <img src="<?= e($img) ?>" alt="<?= e($p['img_alt'] ?: $p['title']) ?>" loading="lazy">
    <?php else: ?>
      <span class="ph" style="<?= e(placeholder_style($p)) ?>"><?= e(initials($p['title'])) ?></span>
    <?php endif; ?>
  </a>
  <div class="card-body">
    <?php if ($cat): ?><a class="chip" href="<?= e(term_url($cat)) ?>"><?= e($cat['name']) ?></a><?php endif; ?>
    <h3 class="card-title"><a href="<?= e(post_url($p)) ?>"><?= e($p['title']) ?></a></h3>
    <p class="card-excerpt"><?= e(post_excerpt($p, 130)) ?></p>
    <div class="byline">
      <span class="avatar" style="--h:<?= color_from((string) $p['author_name']) ?>"><?= e(initials((string) $p['author_name'])) ?></span>
      <span><a href="<?= e(author_url((string) $p['author_username'])) ?>"><?= e($p['author_name']) ?></a>
        <small><time datetime="<?= e(date('c', (int) strtotime($p['published_at']))) ?>"><?= e(format_date($p['published_at'])) ?></time> · <?= reading_time((string) $p['content']) ?> mnt baca</small></span>
    </div>
  </div>
</article>
