<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

// Draf cepat
if (is_post() && ($_POST['action'] ?? '') === 'quick_draft') {
    $title = trim((string) ($_POST['title'] ?? ''));
    $body = trim((string) ($_POST['content'] ?? ''));
    if ($title === '') {
        flash('Judul draf wajib diisi.', 'error');
    } else {
        $content = $body !== '' ? '<p>' . nl2br(e($body)) . '</p>' : '';
        db_insert('posts', [
            'type' => 'post', 'title' => mb_substr($title, 0, 255), 'slug' => unique_post_slug($title),
            'content' => $content, 'excerpt' => '', 'status' => 'draft', 'author_id' => (int) $me['id'],
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        flash('Draf tersimpan.');
    }
    redirect(admin_url());
}

$mine = user_can('editor') ? null : (int) $me['id'];
$authorSql = $mine ? ' AND author_id = ' . $mine : '';
$stats = [
    ['Tulisan terbit', (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type='post' AND status='published'" . $authorSql), 'posts', admin_url('posts', ['status' => 'published'])],
    ['Draf', (int) q_val("SELECT COUNT(*) FROM {posts} WHERE type='post' AND status='draft'" . $authorSql), 'edit', admin_url('posts', ['status' => 'draft'])],
    ['Total dibaca', (int) q_val("SELECT COALESCE(SUM(views),0) FROM {posts} WHERE status='published'" . $authorSql), 'eye', admin_url('posts')],
];
if (user_can('editor')) {
    $stats[] = ['Komentar menunggu', (int) q_val("SELECT COUNT(*) FROM {comments} WHERE status='pending'"), 'comments', admin_url('comments', ['status' => 'pending'])];
} else {
    $stats[] = ['Media', (int) q_val('SELECT COUNT(*) FROM {media} WHERE uploaded_by = ?', [(int) $me['id']]), 'media', admin_url('media')];
}

$recent = get_posts(['public' => false, 'limit' => 6, 'order' => 'updated', 'author' => $mine])['items'];
$popular = get_posts(['limit' => 5, 'order' => 'popular', 'author' => $mine])['items'];
$comments = user_can('editor')
    ? q_all('SELECT c.*, p.title AS post_title, p.slug AS post_slug FROM {comments} c JOIN {posts} p ON p.id = c.post_id ORDER BY c.created_at DESC LIMIT 5')
    : [];

// Grafik tulisan 6 bulan terakhir
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i month");
    $months[date('Y-m', $ts)] = ['label' => ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'][(int) date('n', $ts) - 1], 'n' => 0];
}
foreach (q_all("SELECT DATE_FORMAT(published_at, '%Y-%m') AS ym, COUNT(*) AS n FROM {posts}
    WHERE type='post' AND status='published' AND published_at >= ?" . $authorSql . ' GROUP BY ym', [array_key_first($months) . '-01 00:00:00']) as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']]['n'] = (int) $r['n'];
    }
}
$maxN = max(1, max(array_column($months, 'n')));

admin_header('Dasbor', 'dashboard');
?>
<div class="welcome">
  <div>
    <h2>Halo, <?= e(explode(' ', (string) $me['display_name'])[0]) ?> 👋</h2>
    <p>Apa yang ingin Anda tulis hari ini?</p>
  </div>
  <div class="welcome-actions">
    <a class="btn" href="<?= e(admin_url('post-edit')) ?>"><?= icon('plus') ?> Tulisan baru</a>
    <?php if (user_can('editor')): ?><a class="btn btn-ghost" href="<?= e(admin_url('post-edit', ['type' => 'page'])) ?>">Halaman baru</a><?php endif; ?>
  </div>
</div>

<div class="stats">
  <?php foreach ($stats as [$label, $val, $ico, $href]): ?>
    <a class="stat" href="<?= e($href) ?>">
      <span class="stat-ico"><?= icon($ico, 20) ?></span>
      <span class="stat-val"><?= number_format($val, 0, ',', '.') ?></span>
      <span class="stat-label"><?= e($label) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><h3>Aktivitas terbaru</h3><a href="<?= e(admin_url('posts')) ?>">Semua tulisan →</a></div>
    <?php if ($recent): ?>
      <ul class="list">
        <?php foreach ($recent as $p): [$sl, $st] = status_label($p); ?>
          <li>
            <a href="<?= e(admin_url('post-edit', ['id' => $p['id']])) ?>"><?= e($p['title']) ?></a>
            <span class="list-meta"><?= badge($sl, $st) ?> <?= e(time_ago($p['updated_at'])) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted">Belum ada tulisan.</p><?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h3>Draf cepat</h3></div>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="quick_draft">
      <input type="text" name="title" placeholder="Judul" required>
      <textarea name="content" rows="4" placeholder="Apa yang ada di pikiran Anda?"></textarea>
      <div><button class="btn btn-ghost" type="submit">Simpan draf</button></div>
    </form>
  </section>

  <section class="panel">
    <div class="panel-head"><h3>Tulisan terbit (6 bulan)</h3></div>
    <div class="chart" role="img" aria-label="Grafik jumlah tulisan per bulan">
      <?php foreach ($months as $m): ?>
        <div class="bar"><span style="height:<?= round($m['n'] / $maxN * 100) ?>%"><em><?= $m['n'] ?></em></span><small><?= e($m['label']) ?></small></div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><h3>Paling banyak dibaca</h3></div>
    <?php if ($popular): ?>
      <ul class="list">
        <?php foreach ($popular as $p): ?>
          <li><a href="<?= e(post_url($p)) ?>" target="_blank" rel="noopener"><?= e($p['title']) ?></a><span class="list-meta"><?= icon('eye', 14) ?> <?= number_format((int) $p['views'], 0, ',', '.') ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted">Belum ada data.</p><?php endif; ?>
  </section>

  <?php if ($comments): ?>
  <section class="panel span-2">
    <div class="panel-head"><h3>Komentar terbaru</h3><a href="<?= e(admin_url('comments')) ?>">Kelola →</a></div>
    <ul class="list">
      <?php foreach ($comments as $c): ?>
        <li class="comment-row">
          <div><strong><?= e($c['author_name']) ?></strong> pada <a href="<?= e(route_url($c['post_slug'])) ?>#comment-<?= (int) $c['id'] ?>" target="_blank"><?= e($c['post_title']) ?></a>
            <p class="muted"><?= e(str_limit((string) $c['content'], 140)) ?></p></div>
          <span class="list-meta"><?= $c['status'] === 'pending' ? badge('Menunggu', 'warning') : ($c['status'] === 'spam' ? badge('Spam', 'danger') : badge('Disetujui', 'success')) ?> <?= e(time_ago($c['created_at'])) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
<?php admin_footer();
