<?php
/**
 * Skema database MyBlog CMS (MySQL 5.7+ / MariaDB 10.3+).
 * {p} diganti prefix tabel saat instalasi.
 */
declare(strict_types=1);

if (!defined('MB_INSTALLER')) {
    http_response_code(403);
    exit;
}

$engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS `{p}users` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `username` VARCHAR(60) NOT NULL,
        `email` VARCHAR(190) NOT NULL,
        `password` VARCHAR(255) NOT NULL,
        `display_name` VARCHAR(120) NOT NULL,
        `role` VARCHAR(20) NOT NULL DEFAULT 'author',
        `bio` TEXT NULL,
        `website` VARCHAR(255) NULL,
        `last_login` DATETIME NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_username` (`username`),
        UNIQUE KEY `uniq_email` (`email`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}media` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `filename` VARCHAR(190) NOT NULL,
        `path` VARCHAR(255) NOT NULL,
        `thumb` VARCHAR(255) NULL,
        `mime` VARCHAR(100) NOT NULL,
        `size` INT UNSIGNED NOT NULL DEFAULT 0,
        `width` INT UNSIGNED NOT NULL DEFAULT 0,
        `height` INT UNSIGNED NOT NULL DEFAULT 0,
        `alt` VARCHAR(190) NOT NULL DEFAULT '',
        `uploaded_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_created` (`created_at`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}posts` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `type` VARCHAR(20) NOT NULL DEFAULT 'post',
        `title` VARCHAR(255) NOT NULL,
        `slug` VARCHAR(200) NOT NULL,
        `content` LONGTEXT NOT NULL,
        `excerpt` TEXT NULL,
        `status` VARCHAR(20) NOT NULL DEFAULT 'draft',
        `author_id` INT UNSIGNED NOT NULL,
        `featured_media_id` INT UNSIGNED NULL,
        `meta_title` VARCHAR(255) NULL,
        `meta_description` VARCHAR(320) NULL,
        `allow_comments` TINYINT(1) NOT NULL DEFAULT 1,
        `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
        `template` VARCHAR(30) NOT NULL DEFAULT 'default',
        `menu_order` INT NOT NULL DEFAULT 0,
        `views` INT UNSIGNED NOT NULL DEFAULT 0,
        `published_at` DATETIME NOT NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_slug` (`slug`),
        KEY `idx_listing` (`type`, `status`, `published_at`),
        KEY `idx_author` (`author_id`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}terms` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `type` VARCHAR(20) NOT NULL,
        `name` VARCHAR(120) NOT NULL,
        `slug` VARCHAR(140) NOT NULL,
        `description` TEXT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_type_slug` (`type`, `slug`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}post_terms` (
        `post_id` INT UNSIGNED NOT NULL,
        `term_id` INT UNSIGNED NOT NULL,
        PRIMARY KEY (`post_id`, `term_id`),
        KEY `idx_term` (`term_id`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}comments` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `post_id` INT UNSIGNED NOT NULL,
        `parent_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `user_id` INT UNSIGNED NULL,
        `author_name` VARCHAR(120) NOT NULL,
        `author_email` VARCHAR(190) NOT NULL,
        `author_url` VARCHAR(255) NULL,
        `content` TEXT NOT NULL,
        `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
        `ip` VARCHAR(45) NULL,
        `user_agent` VARCHAR(255) NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_post_status` (`post_id`, `status`),
        KEY `idx_status` (`status`, `created_at`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}settings` (
        `name` VARCHAR(100) NOT NULL,
        `value` LONGTEXT NULL,
        PRIMARY KEY (`name`)
    ) $engine",

    "CREATE TABLE IF NOT EXISTS `{p}login_attempts` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `ip` VARCHAR(45) NOT NULL,
        `attempted_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_ip_time` (`ip`, `attempted_at`)
    ) $engine",
];
