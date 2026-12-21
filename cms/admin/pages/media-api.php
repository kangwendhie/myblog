<?php
/**
 * JSON API untuk pemilih media & unggah via AJAX.
 *  GET  ?p=media-api&q=&page=     -> daftar media
 *  POST ?p=media-api (file)       -> unggah, balikan item baru
 *  POST ?p=media-api action=optimize -> buat varian responsif/WebP untuk gambar lama
 */
declare(strict_types=1);

defined('MB_ADMIN') || exit;
/** @var array $me */

$toItem = static fn (array $m): array => [
    'id'     => (int) $m['id'],
    'url'    => media_url($m),
    'thumb'  => media_url($m, true),
    'name'   => $m['filename'],
    'alt'    => $m['alt'],
    'mime'   => $m['mime'],
    'width'  => (int) $m['width'],
    'height' => (int) $m['height'],
    'size'   => human_size((int) $m['size']),
    'isImage'=> str_starts_with((string) $m['mime'], 'image/'),
];

if (is_post() && ($_POST['action'] ?? '') === 'optimize') {
    if (!user_can('admin', $me)) {
        json_response(['ok' => false, 'error' => 'Hanya admin.'], 403);
    }
    @set_time_limit(120);
    $r = mb_optimize_pending_images(5);
    if ($r['done'] > 0) {
        mb_page_cache_purge();
    }
    json_response(['ok' => true] + $r);
}

if (is_post()) {
    if (empty($_FILES['file'])) {
        json_response(['ok' => false, 'error' => 'Tidak ada file. Ukuran file mungkin melebihi post_max_size server.'], 400);
    }
    try {
        $m = handle_upload($_FILES['file'], (int) $me['id']);
        json_response(['ok' => true, 'item' => $toItem($m)]);
    } catch (RuntimeException $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 422);
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$where = '1=1';
$params = [];
if ($search !== '') {
    $where .= ' AND (filename LIKE ? OR alt LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $params = [$like, $like];
}
if (($_GET['images'] ?? '') === '1') {
    $where .= " AND mime LIKE 'image/%'";
}
$total = (int) q_val("SELECT COUNT(*) FROM {media} WHERE $where", $params);
$pg = paginate($total, 40, (int) ($_GET['page'] ?? 1));
$rows = q_all("SELECT * FROM {media} WHERE $where ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?", array_merge($params, [$pg['limit'], $pg['offset']]));
json_response(['ok' => true, 'items' => array_map($toItem, $rows), 'page' => $pg['page'], 'pages' => $pg['pages'], 'total' => $total]);
