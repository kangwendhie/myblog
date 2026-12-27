<?php
/**
 * MyBlog CMS — backup & pemulihan.
 *
 * Satu berkas ZIP di storage/backups/ berisi:
 *   manifest.json        versi, waktu, jumlah baris per tabel
 *   data/<tabel>.jsonl   satu baris JSON per baris tabel
 *   uploads/YYYY/MM/...  gambar & PDF (opsional)
 *
 * Tidak termasuk: app/config.php (rahasia server), cache, dan log.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_BACKUP_DIR = MB_ROOT . '/storage/backups';
const MB_BACKUP_TABLES = ['users', 'media', 'terms', 'posts', 'post_terms', 'comments', 'settings', 'redirects', 'revisions'];
/** Pengaturan milik server tujuan: tidak ikut ditimpa saat pemulihan. */
const MB_BACKUP_KEEP_SETTINGS = ['db_version', 'site_url', 'permalink_mode'];
const MB_BACKUP_NAME = '/^[A-Za-z0-9][A-Za-z0-9._\-]{0,150}\.zip$/';
const MB_BACKUP_UPLOAD = '#^uploads/\d{4}/\d{2}/[A-Za-z0-9][A-Za-z0-9._\-]*\.(jpe?g|png|gif|webp|pdf)$#i';

/** Buat folder kerja di storage/ (tertutup dari web). */
function mb_storage_dir(string $dir): void
{
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder ' . basename($dir) . ' tidak dapat dibuat di storage/. Periksa izin folder.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('Folder storage/' . basename($dir) . ' tidak dapat ditulis. Periksa izin folder.');
    }
}

function backup_require_zip(): void
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP "zip" belum aktif. Pasang lewat aaPanel: App Store → PHP 8.x → Setting → Install extensions.');
    }
}

function backup_path(string $name): ?string
{
    if (!preg_match(MB_BACKUP_NAME, $name)) {
        return null;
    }
    $f = MB_BACKUP_DIR . '/' . $name;
    return is_file($f) && !is_link($f) ? $f : null;
}

/** Berkas media yang ikut dibackup. @return array<string, string> nama di ZIP => path */
function backup_upload_files(): array
{
    $out = [];
    foreach (glob(MB_ROOT . '/uploads/[0-9][0-9][0-9][0-9]/[0-9][0-9]/*') ?: [] as $f) {
        $rel = substr($f, strlen(MB_ROOT) + 1);
        if (is_file($f) && !is_link($f) && preg_match(MB_BACKUP_UPLOAD, $rel)) {
            $out[$rel] = $f;
        }
    }
    return $out;
}

/** Baris tabel satu per satu, dibaca bertahap agar hemat memori. */
function backup_rows(string $table): Generator
{
    if (in_array($table, ['post_terms', 'settings'], true)) {
        yield from q_all('SELECT * FROM {' . $table . '}');
        return;
    }
    $last = 0;
    do {
        $rows = q_all('SELECT * FROM {' . $table . '} WHERE id > ? ORDER BY id LIMIT 200', [$last]);
        foreach ($rows as $r) {
            $last = (int) $r['id'];
            yield $r;
        }
    } while (count($rows) === 200);
}

/** Buat backup. Mengembalikan nama berkas. */
function create_backup(bool $withUploads = true, string $label = 'backup'): string
{
    backup_require_zip();
    mb_storage_dir(MB_BACKUP_DIR);
    @set_time_limit(0);
    ignore_user_abort(true);

    $files = $withUploads ? backup_upload_files() : [];
    $bytes = 0;
    foreach ($files as $f) {
        $bytes += (int) filesize($f);
    }
    $free = function_exists('disk_free_space') ? @disk_free_space(MB_BACKUP_DIR) : false;
    if ($free !== false && $free < $bytes + 20 * 1024 * 1024) {
        throw new RuntimeException('Ruang disk tidak cukup: butuh sekitar ' . human_size($bytes) . ', tersisa ' . human_size((int) $free) . '.');
    }

    $name = $label . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.zip';
    $final = MB_BACKUP_DIR . '/' . $name;
    $part = $final . '.part';
    $tmp = [];
    try {
        // Potret data yang konsisten walau ada penulisan bersamaan.
        db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $counts = [];
        foreach (MB_BACKUP_TABLES as $t) {
            $tmp[$t] = $part . '.' . $t;
            $fh = fopen($tmp[$t], 'wb');
            if (!$fh) {
                throw new RuntimeException('Tidak dapat menulis ke storage/backups.');
            }
            $counts[$t] = 0;
            foreach (backup_rows($t) as $row) {
                $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                if (fwrite($fh, $line) !== strlen($line)) {
                    throw new RuntimeException('Gagal menulis data. Periksa ruang disk.');
                }
                $counts[$t]++;
            }
            fclose($fh);
        }
        db()->exec('COMMIT');

        $zip = new ZipArchive();
        if ($zip->open($part, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat berkas ZIP.');
        }
        $zip->addFromString('manifest.json', (string) json_encode([
            'app' => 'myblog-cms', 'format' => 1, 'version' => MB_VERSION, 'db_version' => MB_DB_VERSION,
            'created_at' => now(), 'site_title' => (string) setting('site_title', ''), 'site_url' => canonical_origin(),
            'base_path' => base_path(), 'tables' => $counts, 'uploads' => $withUploads, 'files' => count($files),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($tmp as $t => $f) {
            $zip->addFile($f, 'data/' . $t . '.jsonl');
        }
        foreach ($files as $rel => $f) {
            $zip->addFile($f, $rel);
            $zip->setCompressionName($rel, ZipArchive::CM_STORE); // gambar sudah terkompresi
        }
        if (!@$zip->close()) {
            throw new RuntimeException('Gagal menyelesaikan ZIP. Periksa ruang disk.');
        }
        @chmod($part, 0640);
        if (!rename($part, $final)) {
            throw new RuntimeException('Gagal menyimpan berkas backup.');
        }
    } catch (Throwable $e) {
        try {
            db()->exec('ROLLBACK');
        } catch (Throwable) {
        }
        @unlink($part);
        throw $e instanceof RuntimeException && !$e instanceof PDOException ? $e : new RuntimeException('Backup gagal: ' . $e->getMessage(), 0, $e);
    } finally {
        foreach ($tmp as $f) {
            @unlink($f);
        }
    }
    return $name;
}

/** Baca & validasi manifest. */
function backup_manifest(string $path): ?array
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return null;
    }
    $m = json_decode((string) $zip->getFromName('manifest.json', 65536), true);
    $zip->close();
    return is_array($m) && ($m['app'] ?? '') === 'myblog-cms' && is_array($m['tables'] ?? null) ? $m : null;
}

/** @return array<int, array{name: string, size: int, time: int, manifest: ?array}> terbaru dulu */
function list_backups(): array
{
    $out = [];
    foreach (glob(MB_BACKUP_DIR . '/*.zip') ?: [] as $f) {
        if (backup_path(basename($f))) {
            $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f), 'manifest' => backup_manifest($f)];
        }
    }
    usort($out, static fn ($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

/** Sisakan $keep backup otomatis terbaru. */
function prune_backups(string $label, int $keep): int
{
    $n = 0;
    $mine = array_filter(glob(MB_BACKUP_DIR . '/' . $label . '-*.zip') ?: [], 'is_file');
    // Nama memuat waktu pembuatan, jadi urutan nama = urutan waktu.
    usort($mine, static fn ($a, $b) => strcmp($b, $a));
    foreach (array_slice($mine, max(1, $keep)) as $f) {
        $n += @unlink($f) ? 1 : 0;
    }
    return $n;
}

/** Baris JSON dari ZIP satu per satu. */
function backup_read_rows(ZipArchive $zip, string $table): Generator
{
    $st = $zip->getStream('data/' . $table . '.jsonl');
    if (!$st) {
        return;
    }
    while (($line = fgets($st)) !== false) {
        if (trim($line) !== '') {
            yield json_decode($line, true, 8, JSON_THROW_ON_ERROR);
        }
    }
    fclose($st);
}

/**
 * Pulihkan backup: seluruh isi situs diganti. Data dipulihkan dalam satu
 * transaksi, jadi bila gagal di tengah jalan database tetap seperti semula.
 *
 * @return array{rows: int, files: int, skipped: int, smtp_reset: bool, safety: string}
 */
function restore_backup(string $path): array
{
    backup_require_zip();
    @set_time_limit(0);
    ignore_user_abort(true);
    $m = backup_manifest($path);
    if (!$m) {
        throw new RuntimeException('Berkas ini bukan backup MyBlog CMS yang valid.');
    }
    if ((int) ($m['format'] ?? 0) !== 1 || (int) ($m['db_version'] ?? 0) > MB_DB_VERSION) {
        throw new RuntimeException('Backup dibuat oleh versi yang lebih baru (' . (string) ($m['version'] ?? '?') . '). Perbarui MyBlog CMS dahulu.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Berkas ZIP tidak dapat dibuka.');
    }

    // Jaring pengaman: data sekarang disimpan dulu.
    $safety = create_backup(false, 'sebelum-pulih');

    // 1. Berkas lebih dulu (hanya menambah), agar database tidak menunjuk ke berkas kosong.
    $files = $skipped = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (!str_starts_with($name, 'uploads/') || str_ends_with($name, '/')) {
            continue;
        }
        if (!preg_match(MB_BACKUP_UPLOAD, $name)) {
            $skipped++;
            continue;
        }
        $dest = MB_ROOT . '/' . $name;
        if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true) && !is_dir(dirname($dest))) {
            throw new RuntimeException('Folder uploads tidak dapat ditulis. Database belum diubah.');
        }
        $in = $zip->getStream($name);
        $out = $in ? @fopen($dest . '.part', 'wb') : false;
        $ok = $in && $out && stream_copy_to_stream($in, $out) === (int) ($zip->statIndex($i)['size'] ?? -1);
        $in && fclose($in);
        $out && fclose($out);
        if (!$ok || !@rename($dest . '.part', $dest)) {
            @unlink($dest . '.part');
            throw new RuntimeException('Gagal menulis ' . $name . '. Periksa izin dan ruang disk. Database belum diubah.');
        }
        @chmod($dest, 0644);
        $files++;
    }

    // 2. Database.
    $keep = [];
    foreach (MB_BACKUP_KEEP_SETTINGS as $k) {
        $keep[$k] = q_val('SELECT value FROM {settings} WHERE name = ?', [$k]);
    }
    $oldBase = (string) ($m['base_path'] ?? '');
    $rebase = static fn (string $html): string => $oldBase === base_path() ? $html
        : str_replace(['"' . $oldBase . '/uploads/', "'" . $oldBase . '/uploads/'], ['"' . base_path() . '/uploads/', "'" . base_path() . '/uploads/'], $html);
    $total = 0;
    $smtpReset = false;
    $columns = [];
    foreach (MB_BACKUP_TABLES as $t) {
        $columns[$t] = array_flip(array_column(q_all('SHOW COLUMNS FROM {' . $t . '}'), 'Field'));
    }
    db()->beginTransaction();
    try {
        foreach (MB_BACKUP_TABLES as $t) {
            q('DELETE FROM {' . $t . '}');
            $n = 0;
            foreach (backup_read_rows($zip, $t) as $row) {
                $n++;
                if ($t === 'settings') {
                    if (in_array($row['name'], MB_BACKUP_KEEP_SETTINGS, true)) {
                        continue;
                    }
                    // Sandi SMTP terenkripsi dengan app_key server asal.
                    if ($row['name'] === 'smtp_pass' && (string) $row['value'] !== '' && mb_decrypt_secret((string) $row['value']) === '') {
                        $row['value'] = '';
                        $smtpReset = true;
                    }
                }
                if (isset($row['content']) && ($t === 'posts' || $t === 'revisions')) {
                    $row['content'] = $rebase((string) $row['content']);
                }
                db_insert($t, array_intersect_key($row, $columns[$t]));
                $total++;
            }
            if ($n !== (int) ($m['tables'][$t] ?? 0)) {
                throw new RuntimeException("Isi backup tidak lengkap (tabel $t). Tidak ada data yang diubah.");
            }
        }
        foreach ($keep as $k => $v) {
            if ($v !== null) {
                update_setting($k, (string) $v);
            }
        }
        if (!q_val("SELECT COUNT(*) FROM {users} WHERE role = 'admin'")) {
            throw new RuntimeException('Backup tidak memuat akun administrator. Tidak ada data yang diubah.');
        }
        q('DELETE FROM {password_resets}'); // token lama bisa menunjuk ke pengguna lain
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e instanceof RuntimeException && !$e instanceof PDOException ? $e
            : new RuntimeException('Pemulihan gagal, data tidak diubah: ' . $e->getMessage(), 0, $e);
    } finally {
        $zip->close();
    }
    settings_all(true);
    return ['rows' => $total, 'files' => $files, 'skipped' => $skipped, 'smtp_reset' => $smtpReset, 'safety' => $safety];
}
