<?php defined('MB_ROOT') || exit; ?>
<?php
/** @var array $post @var array $comments @var int $commentCount @var bool $commentsOpen @var string $commentTs */
$cu = current_user();
$old = $_SESSION['comment_old'] ?? $_SESSION['comment_author'] ?? [];
$oldContent = (string) ($_SESSION['comment_old']['content'] ?? '');
unset($_SESSION['comment_old']);
$renderComment = static function (array $c, int $depth) use (&$renderComment, $commentsOpen): void {
    ?>
    <li class="comment" id="comment-<?= (int) $c['id'] ?>">
      <div class="comment-inner">
        <img class="comment-avatar" src="<?= e(gravatar((string) $c['author_email'], 88)) ?>" alt="" width="44" height="44" loading="lazy">
        <div class="comment-body">
          <div class="comment-meta">
            <?php if ($c['author_url']): ?>
              <a class="comment-author" href="<?= e($c['author_url']) ?>" rel="nofollow ugc noopener" target="_blank"><?= e($c['author_name']) ?></a>
            <?php else: ?>
              <span class="comment-author"><?= e($c['author_name']) ?></span>
            <?php endif; ?>
            <a class="comment-date" href="#comment-<?= (int) $c['id'] ?>"><?= e(time_ago($c['created_at'])) ?></a>
          </div>
          <div class="comment-text"><?= nl2br(e($c['content'])) ?></div>
          <?php if ($commentsOpen && $depth < 3): ?>
            <button type="button" class="link-btn" data-reply="<?= (int) $c['id'] ?>" data-reply-name="<?= e($c['author_name']) ?>">Balas</button>
          <?php endif; ?>
        </div>
      </div>
      <?php if (!empty($c['children'])): ?>
        <ol class="comment-children">
          <?php foreach ($c['children'] as $child) { $renderComment($child, $depth + 1); } ?>
        </ol>
      <?php endif; ?>
    </li>
    <?php
};
?>
<section class="container narrow comments" id="comments">
  <h2><?= $commentCount ? $commentCount . ' Komentar' : 'Komentar' ?></h2>
  <?php if ($comments): ?>
    <ol class="comment-list">
      <?php foreach ($comments as $c) { $renderComment($c, 1); } ?>
    </ol>
  <?php elseif ($commentsOpen): ?>
    <p class="muted">Belum ada komentar. Jadilah yang pertama!</p>
  <?php endif; ?>

  <?php if ($commentsOpen): ?>
    <form class="comment-form" method="post" action="<?= e(post_url($post)) ?>#comments" data-comment-form>
      <?php if (session_status() === PHP_SESSION_ACTIVE): ?><?= csrf_field() ?><?php endif; ?>
      <input type="hidden" name="action" value="comment">
      <input type="hidden" name="parent_id" value="0" data-parent>
      <input type="hidden" name="ts" value="<?= e($commentTs) ?>">
      <div class="hp" aria-hidden="true"><label>Situs <input type="text" name="website_hp" tabindex="-1" autocomplete="off"></label></div>
      <h3 data-reply-title>Tinggalkan komentar</h3>
      <p class="replying" data-replying hidden>Membalas <strong data-reply-to></strong> · <button type="button" class="link-btn" data-cancel-reply>Batal</button></p>
      <?php if ($cu): ?>
        <p class="muted">Masuk sebagai <strong><?= e($cu['display_name']) ?></strong>.</p>
      <?php else: ?>
        <div class="form-row">
          <label><span>Nama *</span><input type="text" name="name" required maxlength="120" value="<?= e($old['name'] ?? '') ?>"></label>
          <label><span>Email * <small>(tidak dipublikasikan)</small></span><input type="email" name="email" required maxlength="190" value="<?= e($old['email'] ?? '') ?>"></label>
        </div>
        <label><span>Situs web</span><input type="url" name="url" maxlength="255" placeholder="https://" value="<?= e($old['url'] ?? '') ?>"></label>
      <?php endif; ?>
      <label><span>Komentar *</span><textarea name="content" rows="5" required maxlength="5000"><?= e($oldContent) ?></textarea></label>
      <button class="btn" type="submit">Kirim komentar</button>
    </form>
  <?php elseif (setting('comments_enabled', '1') === '1'): ?>
    <p class="muted">Komentar ditutup.</p>
  <?php endif; ?>
</section>
