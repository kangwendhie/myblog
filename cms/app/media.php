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
    $original = pathinfo((string) ($file['name'] ?? 'file'), PATHINFO_FILENAME);
    $base = substr(slugify($original, 'file'), 0, 60) . '-' . bin2hex(random_bytes(3));
    $filename = $base . '.' . $ext;
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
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

    $row = [
        'filename'    => mb_substr((string) ($file['name'] ?? $filename), 0, 190),
        'path'        => $sub . '/' . $filename,
        'thumb'       => $thumb,
        'mime'        => $mime,
        'size'        => $size,
        'width'       => $width,
        'height'      => $height,
        'alt'         => mb_substr(str_replace(['-', '_'], ' ', $original), 0, 190),
        'uploaded_by' => $userId,
        'created_at'  => now(),
    ];
    $row['id'] = db_insert('media', $row);
    return $row;
}

function resize_image(string $src, string $dest, int $maxWidth, string $ext): bool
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
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w <= $maxWidth) {
        $nw = $w;
        $nh = $h;
    } else {
        $nw = $maxWidth;
        $nh = (int) round($h * ($maxWidth / $w));
    }
    $out = imagecreatetruecolor($nw, $nh);
    if ($ext !== 'jpg') {
        imagealphablending($out, false);
        imagesavealpha($out, true);
    }
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = match ($ext) {
        'jpg'  => imagejpeg($out, $dest, 82),
        'png'  => imagepng($out, $dest, 7),
        'webp' => function_exists('imagewebp') && imagewebp($out, $dest, 82),
        default => false,
    };
    imagedestroy($img);
    imagedestroy($out);
    return (bool) $ok;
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
    foreach ([$m['path'], $m['thumb']] as $p) {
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
