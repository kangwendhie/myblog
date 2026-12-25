<?php
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

$id = (int) ($_GET['id'] ?? 0);
$post = $id ? get_post($id) : null;
if ($id && !$post) {
    flash('Tulisan tidak ditemukan.', 'error');
    redirect(admin_url('posts'));
}
if ($post && !can_edit_post($post, $me)) {
    require_login('editor');
}
$type = $post['type'] ?? (($_GET['type'] ?? 'post') === 'page' ? 'page' : 'post');
if ($type === 'page' && !user_can('editor')) {
    require_login('editor');
}
$isPage = $type === 'page';
$label = $isPage ? 'Halaman' : 'Tulisan';

$errors = [];
if (is_post()) {
    $title = trim((string) ($_POST['title'] ?? ''));
    $slugIn = trim((string) ($_POST['slug'] ?? ''));
    $content = sanitize_html((string) ($_POST['content'] ?? ''));
    $action = (string) ($_POST['save_action'] ?? 'draft');
    $status = $action === 'publish' ? 'published' : 'draft';
    $dateIn = trim((string) ($_POST['published_at'] ?? ''));
    $publishedAt = $dateIn !== '' && strtotime($dateIn) !== false ? date('Y-m-d H:i:s', (int) strtotime($dateIn)) : null;
    if ($publishedAt === null) {
        $publishedAt = ($post && $post['status'] === 'published') ? $post['published_at'] : now();
    }
    if ($title === '') {
        $errors[] = 'Judul wajib diisi.';
    }

    $authorId = $post ? (int) $post['author_id'] : (int) $me['id'];
    if (user_can('editor') && !empty($_POST['author_id'])) {
        $cand = (int) $_POST['author_id'];
        if (q_val('SELECT id FROM {users} WHERE id = ?', [$cand])) {
            $authorId = $cand;
        }
    }
    $mediaId = (int) ($_POST['featured_media_id'] ?? 0);
    if ($mediaId && !q_val('SELECT id FROM {media} WHERE id = ?', [$mediaId])) {
        $mediaId = 0;
    }

    $data = [
        'type'              => $type,
        'title'             => mb_substr($title, 0, 255),
        'slug'              => unique_post_slug($slugIn !== '' ? $slugIn : $title, (int) ($post['id'] ?? 0)),
        'content'           => $content,
        'excerpt'           => mb_substr(trim(strip_tags((string) ($_POST['excerpt'] ?? ''))), 0, 1000),
        'status'            => $status,
        'author_id'         => $authorId,
        'featured_media_id' => $mediaId ?: null,
        'meta_title'        => mb_substr(trim(strip_tags((string) ($_POST['meta_title'] ?? ''))), 0, 255),
        'meta_description'  => mb_substr(trim(strip_tags((string) ($_POST['meta_description'] ?? ''))), 0, 320),
        'allow_comments'    => isset($_POST['allow_comments']) ? 1 : 0,
        'is_featured'       => !$isPage && isset($_POST['is_featured']) ? 1 : 0,
        'template'          => $isPage && ($_POST['template'] ?? '') === 'full-width' ? 'full-width' : 'default',
        'menu_order'        => $isPage ? (int) ($_POST['menu_order'] ?? 0) : 0,
        'published_at'      => $publishedAt,
        'updated_at'        => now(),
    ];

    if (!$errors) {
        $slugMoved = false;
        if ($post) {
            ensure_base_revision($post);
            db_update('posts', $data, (int) $post['id']);
            $pid = (int) $post['id'];
            // Slug berubah pada konten yang sudah publik -> URL lama dialihkan (301).
            $slugMoved = $post['slug'] !== $data['slug'] && $post['status'] === 'published'
                && strtotime((string) $post['published_at']) <= time();
            record_post_slug_change($post, $data['slug']);
        } else {
            $data['created_at'] = now();
            $pid = db_insert('posts', $data);
        }
        save_revision($pid, (int) $me['id'], $data);
        delete_autosave($pid, (int) $me['id']);
        release_redirect_source($data['slug']);
        if (!$isPage) {
            $catIds = array_map('intval', (array) ($_POST['categories'] ?? []));
            $newCat = trim(strip_tags((string) ($_POST['new_category'] ?? '')));
            if ($newCat !== '' && user_can('editor')) {
                $slug = unique_term_slug($newCat, 'category');
                $catIds[] = db_insert('terms', ['type' => 'category', 'name' => mb_substr($newCat, 0, 120), 'slug' => $slug, 'description' => '']);
            }
            if (!$catIds) {
                $default = q_val("SELECT id FROM {terms} WHERE type='category' ORDER BY id LIMIT 1");
                if ($default) {
                    $catIds = [(int) $default];
                }
            }
            set_post_terms($pid, $catIds, 'category');
            set_post_terms($pid, tag_ids_from_string((string) ($_POST['tags'] ?? '')), 'tag');
        }
        $msg = match (true) {
            $status === 'published' && strtotime($publishedAt) > time() => $label . ' dijadwalkan terbit ' . format_date($publishedAt, true) . '.',
            $status === 'published' => $label . ' berhasil diterbitkan.',
            default => 'Draf tersimpan.',
        };
        if ($slugMoved) {
            $msg .= ' URL lama (/' . $post['slug'] . ') otomatis dialihkan ke URL baru.';
        }
        flash($msg);
        redirect(admin_url('post-edit', ['id' => $pid]));
    }
    // Isi ulang form dengan input pengguna bila ada kesalahan.
    $post = array_merge($post ?? [], $data, ['id' => $post['id'] ?? 0]);
}

$post ??= [
    'id' => 0, 'title' => '', 'slug' => '', 'content' => '', 'excerpt' => '', 'status' => 'draft',
    'author_id' => $me['id'], 'featured_media_id' => null, 'meta_title' => '', 'meta_description' => '',
    'allow_comments' => $isPage ? 0 : 1, 'is_featured' => 0, 'template' => 'default', 'menu_order' => 0,
    'published_at' => now(), 'views' => 0,
];
$isNew = !(int) $post['id'];
$cats = $isPage ? [] : get_terms('category');
$selCats = !$isNew && !$isPage ? array_column(post_terms((int) $post['id'], 'category'), 'id') : array_map('intval', (array) ($_POST['categories'] ?? []));
$tagsCsv = !$isNew && !$isPage ? implode(', ', array_column(post_terms((int) $post['id'], 'tag'), 'name')) : (string) ($_POST['tags'] ?? '');
$featured = $post['featured_media_id'] ? q_one('SELECT * FROM {media} WHERE id = ?', [(int) $post['featured_media_id']]) : null;
$authors = user_can('editor') ? q_all('SELECT id, display_name FROM {users} ORDER BY display_name') : [];
$isPublished = $post['status'] === 'published';
// Draf yang dibuat simpan-otomatis sebelum diberi judul: kosongkan judul & slug sementaranya.
$untitled = !$isNew && !$errors && $post['status'] === 'draft' && $post['title'] === MB_UNTITLED;
if ($untitled) {
    $post['title'] = '';
}

// Versi simpan-otomatis yang lebih baru dari tulisan tersimpan?
$autosave = null;
$revCount = 0;
if (!$isNew) {
    $revCount = revision_count((int) $post['id']);
    if (!$errors && ($as = get_autosave((int) $post['id'], (int) $me['id']))) {
        if ($as['created_at'] >= (string) $post['updated_at'] && !revision_same($as, $post)) {
            $autosave = $as;
        } else {
            delete_autosave((int) $post['id'], (int) $me['id']);
        }
    }
}
$previewUrl = $isNew ? '' : route_url((string) $post['slug']) . ($isPublished && !is_scheduled($post) ? '' : '?preview=1');
[$sl, $st] = $isNew ? ['Baru', 'muted'] : status_label($post);

admin_header($isNew ? 'Tambah ' . strtolower($label) : 'Edit ' . strtolower($label), $isPage ? 'pages' : 'posts',
    $previewUrl ? '<a class="btn btn-ghost btn-sm" href="' . e($previewUrl) . '" target="_blank" rel="noopener">' . icon('eye') . ' ' . ($isPublished && !is_scheduled($post) ? 'Lihat' : 'Pratinjau') . '</a>' : '');
?>
<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($autosave): ?>
  <div class="alert alert-info autosave-notice" data-autosave-notice>
    <span>Ada versi simpan otomatis yang lebih baru dari tulisan ini (<?= e(time_ago($autosave['created_at'])) ?>).
      <?php if (mb_strlen($autosave['title'])): ?>Judul: “<?= e(str_limit($autosave['title'], 60)) ?>”.<?php endif; ?></span>
    <span class="autosave-actions">
      <button type="button" class="btn btn-sm" data-autosave-restore>Pulihkan</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autosave-discard>Abaikan</button>
    </span>
    <script type="application/json" data-autosave-data><?= json_encode(revision_fields($autosave), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  </div>
<?php endif; ?>

<form method="post" class="editor-layout" data-post-form data-unsaved
  action="<?= e(admin_url('post-edit', $isNew ? ['type' => $type] : ['id' => (int) $post['id']])) ?>"
  data-autosave="<?= e(admin_url('autosave')) ?>" data-post-id="<?= (int) $post['id'] ?>" data-post-type="<?= e($type) ?>">
  <?= csrf_field() ?>
  <div class="editor-main">
    <input class="title-input" type="text" name="title" value="<?= e($post['title']) ?>" placeholder="Tambahkan judul" required data-title autofocus>
    <div class="slug-row">
      <span class="muted">Permalink:</span>
      <span class="slug-prefix"><?= e(abs_url(route_url(''))) ?></span><input type="text" name="slug" value="<?= $untitled ? '' : e($post['slug']) ?>" placeholder="otomatis-dari-judul" data-slug <?= $isNew || $untitled ? 'data-auto' : '' ?>>
    </div>

    <div class="editor" data-editor>
      <div class="editor-toolbar" role="toolbar" aria-label="Format teks">
        <select data-block aria-label="Format paragraf">
          <option value="p">Paragraf</option><option value="h2">Judul 2</option><option value="h3">Judul 3</option>
          <option value="h4">Judul 4</option><option value="blockquote">Kutipan</option><option value="pre">Kode</option>
        </select>
        <span class="sep"></span>
        <button type="button" data-cmd="bold" title="Tebal (Ctrl+B)"><b>B</b></button>
        <button type="button" data-cmd="italic" title="Miring (Ctrl+I)"><i>I</i></button>
        <button type="button" data-cmd="underline" title="Garis bawah (Ctrl+U)"><u>U</u></button>
        <button type="button" data-cmd="strikeThrough" title="Coret"><s>S</s></button>
        <button type="button" data-cmd="code" title="Kode sebaris">&lt;/&gt;</button>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Daftar berbutir">• ≡</button>
        <button type="button" data-cmd="insertOrderedList" title="Daftar bernomor">1. ≡</button>
        <span class="sep"></span>
        <button type="button" data-cmd="justifyLeft" title="Rata kiri">⯇</button>
        <button type="button" data-cmd="justifyCenter" title="Rata tengah">≡</button>
        <button type="button" data-cmd="justifyRight" title="Rata kanan">⯈</button>
        <span class="sep"></span>
        <button type="button" data-cmd="link" title="Sisipkan tautan (Ctrl+K)">🔗</button>
        <button type="button" data-cmd="unlink" title="Hapus tautan">⛓̸</button>
        <button type="button" data-cmd="image" title="Sisipkan gambar">🖼</button>
        <button type="button" data-cmd="embed" title="Sematkan YouTube">▶</button>
        <button type="button" data-cmd="insertHorizontalRule" title="Garis pemisah">―</button>
        <button type="button" data-cmd="removeFormat" title="Hapus format">Tx</button>
        <span class="sep"></span>
        <button type="button" data-cmd="undo" title="Urungkan">↶</button>
        <button type="button" data-cmd="redo" title="Ulangi">↷</button>
        <button type="button" class="push" data-cmd="source" title="Lihat/edit HTML">HTML</button>
      </div>
      <div class="editor-area prose-admin" contenteditable="true" data-area data-placeholder="Mulai menulis…"><?= $post['content'] ?></div>
      <textarea name="content" class="editor-source" data-source hidden><?= e($post['content']) ?></textarea>
      <div class="editor-status"><span data-wordcount>0 kata</span><span class="muted" data-autosave-status></span></div>
    </div>

    <section class="panel">
      <div class="panel-head"><h3>Ringkasan</h3><small class="muted">Opsional. Ditampilkan di kartu & hasil pencarian.</small></div>
      <textarea name="excerpt" rows="3" maxlength="1000" placeholder="Tulis ringkasan singkat…"><?= e($post['excerpt']) ?></textarea>
    </section>

    <section class="panel">
      <div class="panel-head"><h3>SEO</h3></div>
      <div class="stack">
        <label class="field"><span>Judul SEO <small class="muted" data-count-for="meta_title">0/60</small></span>
          <input type="text" name="meta_title" maxlength="255" value="<?= e($post['meta_title']) ?>" placeholder="<?= e($post['title'] ?: 'Default: judul tulisan') ?>" data-count="60"></label>
        <label class="field"><span>Deskripsi meta <small class="muted" data-count-for="meta_description">0/160</small></span>
          <textarea name="meta_description" rows="2" maxlength="320" placeholder="Default: ringkasan tulisan" data-count="160"><?= e($post['meta_description']) ?></textarea></label>
        <div class="serp">
          <div class="serp-url"><?= e(site_origin()) ?> › <span data-serp-slug><?= e($post['slug']) ?></span></div>
          <div class="serp-title" data-serp-title><?= e($post['meta_title'] ?: $post['title'] ?: 'Judul tulisan') ?></div>
          <div class="serp-desc" data-serp-desc><?= e($post['meta_description'] ?: ($post['excerpt'] ?: 'Deskripsi tulisan akan tampil di sini.')) ?></div>
        </div>
      </div>
    </section>
  </div>

  <aside class="editor-side">
    <section class="panel">
      <div class="panel-head"><h3>Publikasi</h3><?= badge($sl, $st) ?></div>
      <div class="stack">
        <label class="field"><span>Tanggal terbit</span>
          <input type="datetime-local" name="published_at" value="<?= e(date('Y-m-d\TH:i', (int) strtotime((string) $post['published_at']))) ?>"></label>
        <small class="muted">Atur tanggal di masa depan untuk menjadwalkan.</small>
        <?php if ($authors): ?>
          <label class="field"><span>Penulis</span>
            <select name="author_id">
              <?php foreach ($authors as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === (int) $post['author_id'] ? 'selected' : '' ?>><?= e($a['display_name']) ?></option><?php endforeach; ?>
            </select></label>
        <?php endif; ?>
        <?php if ($revCount > 0): ?>
          <p class="muted small"><?= icon('history', 14) ?> <a href="<?= e(admin_url('revisions', ['id' => (int) $post['id']])) ?>"><?= $revCount ?> revisi tersimpan</a></p>
        <?php endif; ?>
        <?php if (!$isNew): ?><p class="muted small"><?= icon('eye', 14) ?> <?= number_format((int) $post['views'], 0, ',', '.') ?> kali dibaca</p><?php endif; ?>
      </div>
      <div class="publish-actions">
        <?php if ($isPublished): ?>
          <button class="btn btn-ghost" type="submit" name="save_action" value="draft">Jadikan draf</button>
          <button class="btn" type="submit" name="save_action" value="publish" data-save-shortcut>Perbarui</button>
        <?php else: ?>
          <button class="btn btn-ghost" type="submit" name="save_action" value="draft" data-save-shortcut>Simpan draf</button>
          <button class="btn" type="submit" name="save_action" value="publish">Terbitkan</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head"><h3>Gambar unggulan</h3></div>
      <div class="featured" data-featured>
        <input type="hidden" name="featured_media_id" value="<?= (int) ($featured['id'] ?? 0) ?>" data-featured-input>
        <button type="button" class="featured-pick" data-featured-pick>
          <?php if ($featured): ?><img src="<?= e(media_url($featured, true)) ?>" alt=""><?php else: ?><span><?= icon('media', 28) ?><br>Pilih gambar</span><?php endif; ?>
        </button>
        <button type="button" class="link-btn danger" data-featured-remove <?= $featured ? '' : 'hidden' ?>>Hapus gambar</button>
      </div>
    </section>

    <?php if (!$isPage): ?>
    <section class="panel">
      <div class="panel-head"><h3>Kategori</h3></div>
      <div class="check-list">
        <?php foreach ($cats as $c): ?>
          <label class="check"><input type="checkbox" name="categories[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], array_map('intval', $selCats), true) ? 'checked' : '' ?>> <?= e($c['name']) ?></label>
        <?php endforeach; ?>
        <?php if (!$cats): ?><p class="muted">Belum ada kategori.</p><?php endif; ?>
      </div>
      <?php if (user_can('editor')): ?><input type="text" name="new_category" placeholder="+ Kategori baru" class="mt"><?php endif; ?>
    </section>

    <section class="panel">
      <div class="panel-head"><h3>Tag</h3></div>
      <input type="text" name="tags" value="<?= e($tagsCsv) ?>" placeholder="php, tutorial, web" list="tag-suggest">
      <datalist id="tag-suggest"><?php foreach (get_terms('tag') as $t): ?><option value="<?= e($t['name']) ?>"><?php endforeach; ?></datalist>
      <small class="muted">Pisahkan dengan koma.</small>
    </section>
    <?php endif; ?>

    <section class="panel">
      <div class="panel-head"><h3>Opsi</h3></div>
      <div class="stack">
        <label class="check"><input type="checkbox" name="allow_comments" value="1" <?= (int) $post['allow_comments'] ? 'checked' : '' ?>> Izinkan komentar</label>
        <?php if (!$isPage): ?>
          <label class="check"><input type="checkbox" name="is_featured" value="1" <?= (int) $post['is_featured'] ? 'checked' : '' ?>> Tampilkan sebagai unggulan di beranda</label>
        <?php else: ?>
          <label class="field"><span>Template</span>
            <select name="template">
              <option value="default">Standar (kolom baca)</option>
              <option value="full-width" <?= $post['template'] === 'full-width' ? 'selected' : '' ?>>Lebar penuh</option>
            </select></label>
          <label class="field"><span>Urutan</span><input type="number" name="menu_order" value="<?= (int) $post['menu_order'] ?>"></label>
        <?php endif; ?>
      </div>
    </section>
  </aside>
</form>
<?= media_modal() ?>
<?php admin_footer();
