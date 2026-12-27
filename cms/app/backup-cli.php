<?php
/**
 * Backup terjadwal lewat cron (aaPanel → Cron → Shell Script):
 *   php /www/wwwroot/domain/app/backup-cli.php --keep=7
 * Opsi: --keep=N (simpan N backup otomatis terakhir), --no-uploads (tanpa gambar)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('MB_ROOT', dirname(__DIR__));
if (!is_file(MB_ROOT . '/app/config.php')) {
    fwrite(STDERR, "MyBlog CMS belum terpasang.\n");
    exit(1);
}
require MB_ROOT . '/app/bootstrap.php';

$opt = getopt('', ['keep:', 'no-uploads']);
try {
    $name = create_backup(!isset($opt['no-uploads']), 'otomatis');
    $file = MB_BACKUP_DIR . '/' . $name;
    // Cron berjalan sebagai root: serahkan berkas ke pemilik situs agar terbaca panel admin.
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        foreach ([MB_BACKUP_DIR, $file] as $f) {
            @chown($f, (int) fileowner(MB_ROOT . '/storage'));
            @chgrp($f, (int) filegroup(MB_ROOT . '/storage'));
        }
    }
    $pruned = prune_backups('otomatis', max(1, (int) ($opt['keep'] ?? 7)));
    echo "OK: $file (" . human_size((int) filesize($file)) . ")" . ($pruned ? ", $pruned backup lama dihapus" : '') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'GAGAL: ' . $e->getMessage() . "\n");
    exit(1);
}
