<?php
/**
 * MyBlog CMS — migrasi skema database.
 *
 * Situs yang sudah terpasang di-upgrade otomatis saat halaman pertama dibuka
 * setelah file diperbarui. Installer juga menjalankan semua migrasi ini.
 * {p} diganti prefix tabel. Langkah juga boleh berupa callable(PDO, prefix)
 * untuk perubahan yang perlu diperiksa dulu (mis. menambah kolom).
 */
declare(strict_types=1);

defined('MB_ROOT') || exit;

const MB_DB_VERSION = 5;

/** @return array<int, array<int, string|callable>>  versi => daftar langkah */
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
        // 1.2.0 — varian gambar responsif/WebP, indeks IP komentar, cache halaman
        3 => [
            static function (PDO $pdo, string $p): void {
                if (!$pdo->query("SHOW COLUMNS FROM `{$p}media` LIKE 'variants'")->fetch()) {
                    $pdo->exec("ALTER TABLE `{$p}media` ADD `variants` TEXT NULL AFTER `height`");
                }
                if (!$pdo->query("SHOW INDEX FROM `{$p}comments` WHERE Key_name = 'idx_ip'")->fetch()) {
                    $pdo->exec("ALTER TABLE `{$p}comments` ADD KEY `idx_ip` (`ip`)");
                }
                if (!is_file(MB_PC_CONFIG)) {
                    mb_pc_config_write(true, 600);
                }
            },
        ],
        // 1.3.0 — reset kata sandi lewat email
        4 => [
            "CREATE TABLE IF NOT EXISTS `{p}password_resets` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NULL,
                `token_hash` CHAR(64) NULL,
                `ip` VARCHAR(45) NOT NULL,
                `created_at` DATETIME NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_token` (`token_hash`),
                KEY `idx_user` (`user_id`),
                KEY `idx_ip_time` (`ip`, `created_at`)
            ) $engine",
        ],
        // 1.4.0 — revisi & simpan otomatis
        5 => [
            "CREATE TABLE IF NOT EXISTS `{p}revisions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `post_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `kind` VARCHAR(10) NOT NULL DEFAULT 'revision',
                `title` VARCHAR(255) NOT NULL DEFAULT '',
                `content` LONGTEXT NOT NULL,
                `excerpt` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_post_kind` (`post_id`, `kind`, `id`)
            ) $engine",
        ],
    ];
}

/** Jalankan satu langkah migrasi. */
function mb_run_migration_step(PDO $pdo, string $prefix, string|callable $step): void
{
    if (is_string($step)) {
        $pdo->exec(str_replace('{p}', $prefix, $step));
    } else {
        $step($pdo, $prefix);
    }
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
        foreach ($statements as $step) {
            mb_run_migration_step(db(), $prefix, $step);
        }
        update_setting('db_version', (string) $version);
    }
    settings_all(true);
}
