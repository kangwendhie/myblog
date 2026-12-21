<?php
/**
 * MyBlog CMS — migrasi skema database.
 *
 * Situs yang sudah terpasang di-upgrade otomatis saat halaman pertama dibuka
 * setelah file diperbarui. Installer juga menjalankan semua migrasi ini.
 * {p} diganti prefix tabel.
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_DB_VERSION = 2;

/** @return array<int, string[]>  versi => daftar SQL */
function mb_migrations(): array
{
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        // 1.1.0 — pengalihan URL (301/302)
        2 => [
            "CREATE TABLE IF NOT EXISTS `{p}redirects` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `source` VARCHAR(191) NOT NULL,
                `post_id` INT UNSIGNED NULL,
                `term_id` INT UNSIGNED NULL,
                `target` VARCHAR(500) NULL,
                `status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 301,
                `hits` INT UNSIGNED NOT NULL DEFAULT 0,
                `last_hit` DATETIME NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_source` (`source`),
                KEY `idx_post` (`post_id`),
                KEY `idx_term` (`term_id`)
            ) $engine",
        ],
    ];
}

/** Jalankan migrasi yang belum diterapkan (dipanggil dari bootstrap). */
function mb_maybe_migrate(): void
{
    $current = (int) setting('db_version', 1);
    if ($current >= MB_DB_VERSION) {
        return;
    }
    $prefix = (string) (mb_config('db')['prefix'] ?? 'mb_');
    foreach (mb_migrations() as $version => $statements) {
        if ($version <= $current) {
            continue;
        }
        foreach ($statements as $sql) {
            db()->exec(str_replace('{p}', $prefix, $sql));
        }
        update_setting('db_version', (string) $version);
    }
    settings_all(true);
}
