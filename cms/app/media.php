<?php
/**
 * MyBlog CMS — unggah & olah media (gambar + PDF).
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_IMAGE_TYPES = [
    IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
    IMAGETYPE_PNG  => ['png', 'image/png'],
    IMAGETYPE_GIF  => ['gif', 'image/gif'],
    IMAGETYPE_WEBP => ['webp', 'image/webp'],
];
const MB_THUMB_WIDTH = 720;
const MB_MAX_IMAGE_WIDTH = 2400;

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran file melebihi batas server (upload_max_filesize).',
        UPLOAD_ERR_PARTIAL  => 'File hanya terunggah sebagian.',
        UPLOAD_ERR_NO_FILE  => 'Tidak ada file yang dipilih.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server tidak dapat menyimpan file sementara.',
        default => 'Gagal mengunggah file.',
    };
}

/**
 * Proses satu file dari $_FILES. Mengembalikan baris media atau melempar RuntimeException.
 */
function handle_upload(array $file, int $userId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_message((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)));
    }
    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        throw new RuntimeException('File unggahan tidak valid.');
    }
    $maxMb = max(1, (int) setting('max_upload_mb', 8));
    $size = (int) filesize($tmp);
    if ($size > $maxMb * 1024 * 1024) {
        throw new RuntimeException("Ukuran file maksimal {$maxMb} MB.");
    }

    return store_media_file($tmp, (string) ($file['name'] ?? 'file'), $userId);
}

/**
 * Simpan sebuah berkas (hasil unggahan atau impor) ke pustaka media.
 * Jenis berkas ditentukan dari isinya, bukan dari namanya.
 */
function store_media_file(string $tmp, string $name, int $userId): array
{
    $size = (int) filesize($tmp);
    $info = @getimagesize($tmp);
    $isPdf = false;
    if ($info && isset(MB_IMAGE_TYPES[$info[2]])) {
        [$ext, $mime] = MB_IMAGE_TYPES[$info[2]];
        [$width, $height] = [(int) $info[0], (int) $info[1]];
    } else {
        $head = (string) file_get_contents($tmp, false, null, 0, 5);
        if ($head !== '%PDF-') {
            throw new RuntimeException('Jenis file tidak didukung. Gunakan JPG, PNG, GIF, WEBP, atau PDF.');
        }
        [$ext, $mime, $width, $height, $isPdf] = ['pdf', 'application/pdf', 0, 0, true];
    }

    $sub = date('Y/m');
    $dir = MB_ROOT . '/uploads/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder uploads tidak dapat ditulis. Periksa izin folder.');
    }
    $original = pathinfo($name, PATHINFO_FILENAME);
    $base = substr(slugify($original, 'file'), 0, 60) . '-' . bin2hex(random_bytes(3));
    $filename = $base . '.' . $ext;
    $dest = $dir . '/' . $filename;
    if (!(is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : rename($tmp, $dest))) {
        throw new RuntimeException('Gagal memindahkan file ke folder uploads.');
    }
    @chmod($dest, 0644);

    $thumb = null;
    if (!$isPdf && extension_loaded('gd')) {
        // Perkecil gambar yang terlalu besar untuk menghemat ruang & bandwidth.
        if ($width > MB_MAX_IMAGE_WIDTH && $ext !== 'gif') {
            if (resize_image($dest, $dest, MB_MAX_IMAGE_WIDTH, $ext)) {
                $s = @getimagesize($dest);
                if ($s) {
                    [$width, $height] = [(int) $s[0], (int) $s[1]];
                }
                clearstatcache(true, $dest);
                $size = (int) filesize($dest);
            }
        }
        if ($width > MB_THUMB_WIDTH && $ext !== 'gif') {
            $thumbFile = $base . '-thumb.' . $ext;
            if (resize_image($dest, $dir . '/' . $thumbFile, MB_THUMB_WIDTH, $ext)) {
                $thumb = $sub . '/' . $thumbFile;
            }
        }
    }

    $variants = null;
    if (!$isPdf) {
        $v = mb_build_variants(['path' => $sub . '/' . $filename, 'thumb' => $thumb]);
        [$variants, $thumb] = [$v['variants'], $v['thumb']];
    }

    $row = [
        'filename'    => mb_substr($name !== '' ? $name : $filename, 0, 190),
        'path'        => $sub . '/' . $filename,
        'thumb'       => $thumb,
        'mime'        => $mime,
        'size'        => $size,
        'width'       => $width,
        'height'      => $height,
        'variants'    => $variants,
        'alt'         => mb_substr(str_replace(['-', '_'], ' ', $original), 0, 190),
        'uploaded_by' => $userId,
        'created_at'  => now(),
    ];
    $row['id'] = db_insert('media', $row);
    return $row;
}

const MB_MEDIUM_WIDTH = 1200;

/** Buka gambar dengan GD (dengan rotasi EXIF untuk JPEG). */
function mb_image_load(string $src, string $ext): GdImage|false
{
    $create = match ($ext) {
        'jpg'  => 'imagecreatefromjpeg',
        'png'  => 'imagecreatefrompng',
        'webp' => 'imagecreatefromwebp',
        default => null,
    };
    if (!$create || !function_exists($create)) {
        return false;
    }
    $img = @$create($src);
    if (!$img) {
        return false;
    }
    if ($ext === 'jpg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($rot) {
            $r = imagerotate($img, $rot, 0);
            if ($r) {
                imagedestroy($img);
                $img = $r;
            }
        }
    }
    return $img;
}

/** Simpan salinan gambar dengan lebar maksimal tertentu dalam format $ext. */
function mb_image_save(GdImage $img, string $dest, int $maxWidth, string $ext): bool
{
    $w = imagesx($img);
    $h = imagesy($img);
    [$nw, $nh] = $w <= $maxWidth ? [$w, $h] : [$maxWidth, max(1, (int) round($h * ($maxWidth / $w)))];
    $out = imagecreatetruecolor($nw, $nh);
    if ($ext !== 'jpg') {
        imagealphablending($out, false);
        imagesavealpha($out, true);
    }
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = match ($ext) {
        'jpg'  => imagejpeg($out, $dest, 82),
        'png'  => imagepng($out, $dest, 7),
        'webp' => function_exists('imagewebp') && imagewebp($out, $dest, 80),
        default => false,
    };
    imagedestroy($out);
    if ($ok) {
        @chmod($dest, 0644);
    }
    return (bool) $ok;
}

function resize_image(string $src, string $dest, int $maxWidth, string $ext): bool
{
    $img = mb_image_load($src, $ext);
    if (!$img) {
        return false;
    }
    $ok = mb_image_save($img, $dest, $maxWidth, $ext);
    imagedestroy($img);
    return $ok;
}

function mb_webp_supported(): bool
{
    return function_exists('imagewebp') && (imagetypes() & IMG_WEBP);
}

/**
 * Buat varian responsif sebuah gambar: ukuran sedang (1200px) dan salinan
 * WebP untuk setiap ukuran. Mengembalikan data untuk kolom media.variants
 * (juga memperbarui thumb bila belum ada).
 *
 * @return array{variants: string, thumb: ?string}
 */
function mb_build_variants(array $m): array
{
    $none = ['variants' => '{}', 'thumb' => $m['thumb'] ?? null];
    $ext = strtolower(pathinfo((string) $m['path'], PATHINFO_EXTENSION));
    $ext = $ext === 'jpeg' ? 'jpg' : $ext;
    $src = MB_ROOT . '/uploads/' . $m['path'];
    if (!in_array($ext, ['jpg', 'png', 'webp'], true) || !extension_loaded('gd') || !is_file($src) || str_contains((string) $m['path'], '..')) {
        return $none;
    }
    $img = mb_image_load($src, $ext);
    if (!$img) {
        return $none;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $dir = dirname((string) $m['path']);
    $base = pathinfo((string) $m['path'], PATHINFO_FILENAME);
    $rel = static fn (string $name): string => ($dir === '.' ? '' : $dir . '/') . $name;
    $webp = $ext !== 'webp' && mb_webp_supported();

    $thumb = $m['thumb'] ?? null;
    if (!$thumb && $w > MB_THUMB_WIDTH && mb_image_save($img, MB_ROOT . '/uploads/' . $rel($base . '-thumb.' . $ext), MB_THUMB_WIDTH, $ext)) {
        $thumb = $rel($base . '-thumb.' . $ext);
    }

    $sizes = [];
    $plan = [];
    if ($thumb) {
        $plan[] = [MB_THUMB_WIDTH, $thumb, $base . '-thumb'];
    }
    if ($w > MB_MEDIUM_WIDTH + 200) {
        $md = $rel($base . '-md.' . $ext);
        if (is_file(MB_ROOT . '/uploads/' . $md) || mb_image_save($img, MB_ROOT . '/uploads/' . $md, MB_MEDIUM_WIDTH, $ext)) {
            $plan[] = [MB_MEDIUM_WIDTH, $md, $base . '-md'];
        }
    }
    $plan[] = [$w, (string) $m['path'], $base];

    foreach ($plan as [$width, $path, $stem]) {
        $item = ['w' => min($width, $w), 'h' => (int) round($h * (min($width, $w) / max(1, $w))), 'src' => $path];
        if ($webp) {
            $wp = $rel($stem . '.webp');
            if (mb_image_save($img, MB_ROOT . '/uploads/' . $wp, $width, 'webp')) {
                // Pakai WebP hanya jika memang lebih kecil dari aslinya.
                clearstatcache();
                if ((int) @filesize(MB_ROOT . '/uploads/' . $wp) < (int) @filesize(MB_ROOT . '/uploads/' . $path)) {
                    $item['webp'] = $wp;
                } else {
                    @unlink(MB_ROOT . '/uploads/' . $wp);
                }
            }
        }
        $sizes[] = $item;
    }
    imagedestroy($img);
    return ['variants' => (string) json_encode(['sizes' => $sizes], JSON_UNESCAPED_SLASHES), 'thumb' => $thumb];
}

/** Proses beberapa gambar lama yang belum memiliki varian. Mengembalikan sisa. */
function mb_optimize_pending_images(int $limit = 5): array
{
    $rows = q_all("SELECT * FROM {media} WHERE variants IS NULL AND mime IN ('image/jpeg','image/png','image/webp') ORDER BY id LIMIT ?", [$limit]);
    foreach ($rows as $m) {
        $v = mb_build_variants($m);
        q('UPDATE {media} SET variants = ?, thumb = ? WHERE id = ?', [$v['variants'], $v['thumb'], (int) $m['id']]);
    }
    return ['done' => count($rows), 'remaining' => mb_pending_image_count()];
}

function mb_pending_image_count(): int
{
    return (int) q_val("SELECT COUNT(*) FROM {media} WHERE variants IS NULL AND mime IN ('image/jpeg','image/png','image/webp')");
}

/** @return array<int, array{w:int,h:int,src:string,webp?:string}> */
function media_sizes(?string $variants): array
{
    if (!$variants) {
        return [];
    }
    $d = json_decode($variants, true);
    return is_array($d) && isset($d['sizes']) && is_array($d['sizes']) ? $d['sizes'] : [];
}

function media_url(array $m, bool $thumb = false): string
{
    return url('uploads/' . ($thumb && !empty($m['thumb']) ? $m['thumb'] : $m['path']));
}

function delete_media(int $id): void
{
    $m = q_one('SELECT * FROM {media} WHERE id = ?', [$id]);
    if (!$m) {
        return;
    }
    $files = [$m['path'], $m['thumb']];
    foreach (media_sizes($m['variants'] ?? null) as $v) {
        $files[] = $v['src'] ?? null;
        $files[] = $v['webp'] ?? null;
    }
    foreach (array_unique(array_filter($files)) as $p) {
        if ($p && !str_contains($p, '..')) {
            $f = MB_ROOT . '/uploads/' . $p;
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }
    q('UPDATE {posts} SET featured_media_id = NULL WHERE featured_media_id = ?', [$id]);
    q('DELETE FROM {media} WHERE id = ?', [$id]);
}
