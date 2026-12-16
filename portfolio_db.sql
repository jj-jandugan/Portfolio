-- ============================================================================
-- Portfolio Database Schema & Read View (portfolio_db)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `portfolio_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `portfolio_db`;

-- 1. Profile Table
CREATE TABLE IF NOT EXISTS `profile` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `hero_description` TEXT DEFAULT NULL,
    `bio_who` TEXT DEFAULT NULL,
    `bio_vision` TEXT DEFAULT NULL,
    `email` VARCHAR(100) DEFAULT NULL,
    `phone` VARCHAR(50) DEFAULT NULL,
    `location` VARCHAR(100) DEFAULT NULL,
    `status` VARCHAR(50) DEFAULT 'System Status: Online',
    `github_url` VARCHAR(255) DEFAULT '',
    `linkedin_url` VARCHAR(255) DEFAULT '',
    `gmail_url` VARCHAR(255) DEFAULT '',
    `facebook_url` VARCHAR(255) DEFAULT '',
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Projects Base Table (Target for Create, Update, Delete mutations)
CREATE TABLE IF NOT EXISTS `projects` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `image_url` VARCHAR(255) DEFAULT NULL,
    `tags` VARCHAR(255) DEFAULT NULL,
    `github_url` VARCHAR(255) DEFAULT NULL,
    `demo_url` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Skills Table
CREATE TABLE IF NOT EXISTS `skills` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `icon` VARCHAR(100) DEFAULT '',
    `sort_order` INT(11) DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Experiences Table
CREATE TABLE IF NOT EXISTS `experiences` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `role_title` VARCHAR(150) NOT NULL,
    `organization` VARCHAR(150) NOT NULL,
    `period` VARCHAR(100) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `type` VARCHAR(50) DEFAULT 'experience',
    `sort_order` INT(11) DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Contact Messages Table
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Admin PIN & Forgot-PIN Recovery Table
CREATE TABLE IF NOT EXISTS `admin_auth` (
    `id` TINYINT(1) NOT NULL DEFAULT 1,
    `pin_hash` VARCHAR(255) NOT NULL,
    `recovery_email` VARCHAR(150) NOT NULL DEFAULT '',
    `recovery_question` VARCHAR(255) NOT NULL DEFAULT 'What is your Admin Recovery Key?',
    `recovery_answer_hash` VARCHAR(255) NOT NULL,
    `is_default_pin` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- 7. Public Projects SQL VIEW (Used by SELECT * read queries & JSON API)
-- ============================================================================
CREATE OR REPLACE VIEW `v_portfolio_projects` AS
SELECT
    p.`id`,
    p.`title`,
    COALESCE(p.`description`, '') AS `description`,
    COALESCE(NULLIF(TRIM(p.`image_url`), ''), '') AS `image_url`,
    COALESCE(p.`tags`, '') AS `tags`,
    COALESCE(NULLIF(TRIM(p.`github_url`), ''), '') AS `github_url`,
    COALESCE(NULLIF(TRIM(p.`demo_url`), ''), '') AS `demo_url`,
    CASE
        WHEN p.`tags` IS NULL OR TRIM(p.`tags`) = '' THEN 0
        ELSE (CHAR_LENGTH(TRIM(p.`tags`)) - CHAR_LENGTH(REPLACE(TRIM(p.`tags`), ',', '')) + 1)
    END AS `tag_count`,
    CASE
        WHEN p.`demo_url` IS NOT NULL AND TRIM(p.`demo_url`) <> '' THEN 1
        ELSE 0
    END AS `has_live_demo`
FROM `projects` p
ORDER BY p.`id` DESC;
