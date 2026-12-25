<?php
/**
 * Simpan otomatis dari editor (JSON).
 *  POST id=0            -> buat draf baru, balikan id + edit_url
 *  POST id=N            -> perbarui salinan simpan-otomatis (tulisan asli tidak berubah)
 *  POST action=discard  -> buang salinan simpan-otomatis
 */
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

if (!is_post()) {
    json_response(['ok' => false, 'error' => 'Metode tidak didukung.'], 405);
}
$id = (int) ($_POST['id'] ?? 0);
$uid = (int) $me['id'];
$post = $id ? get_post($id) : null;
if ($id && !$post) {
    json_response(['ok' => false, 'error' => 'Tulisan tidak ditemukan.'], 404);
}
$type = $post['type'] ?? (($_POST['type'] ?? 'post') === 'page' ? 'page' : 'post');
if (($post && !can_edit_post($post, $me)) || ($type === 'page' && !user_can('editor', $me))) {
    json_response(['ok' => false, 'error' => 'Akses ditolak.'], 403);
}

if (($_POST['action'] ?? '') === 'discard') {
    delete_autosave($id, $uid);
    json_response(['ok' => true]);
}

$data = [
    'title'   => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 255),
    'content' => sanitize_html((string) ($_POST['content'] ?? '')),
    'excerpt' => mb_substr(trim(strip_tags((string) ($_POST['excerpt'] ?? ''))), 0, 1000),
];
$out = ['ok' => true, 'id' => $id, 'time' => date('H:i')];

if ($post) {
    if (revision_same($data, $post)) {
        delete_autosave($id, $uid); // sudah sama dengan yang tersimpan
    } else {
        save_autosave($id, $uid, $data);
    }
    json_response($out);
}

if ($data['title'] === '' && trim(strip_tags($data['content'], '<img><iframe>')) === '') {
    json_response(['ok' => false, 'error' => 'Tulisan masih kosong.'], 422);
}
$now = now();
$id = db_insert('posts', [
    'type'           => $type,
    'title'          => $data['title'] !== '' ? $data['title'] : MB_UNTITLED,
    'slug'           => unique_post_slug($data['title'] !== '' ? $data['title'] : 'draf-tanpa-judul', 0),
    'content'        => $data['content'],
    'excerpt'        => $data['excerpt'],
    'status'         => 'draft',
    'author_id'      => $uid,
    'allow_comments' => $type === 'page' ? 0 : 1,
    'published_at'   => $now,
    'created_at'     => $now,
    'updated_at'     => $now,
]);
json_response(['id' => $id, 'edit_url' => admin_url('post-edit', ['id' => $id])] + $out);
