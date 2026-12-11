-- ============================================================================
-- CPNS SMART - Platform Simulasi CAT CPNS
-- Database Schema: cpns_smart_db
-- Compatible with MySQL 8.0+ / MariaDB 10.4+ (XAMPP)
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+07:00";

CREATE DATABASE IF NOT EXISTS `cpns_smart_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `cpns_smart_db`;

-- Drop tables in reverse dependency order for clean re-import
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `question_imports`;
DROP TABLE IF EXISTS `certificates`;
DROP TABLE IF EXISTS `exam_results`;
DROP TABLE IF EXISTS `participant_answers`;
DROP TABLE IF EXISTS `exam_sessions`;
DROP TABLE IF EXISTS `tryout_package_questions`;
DROP TABLE IF EXISTS `tryout_packages`;
DROP TABLE IF EXISTS `question_discussions`;
DROP TABLE IF EXISTS `question_options`;
DROP TABLE IF EXISTS `questions`;
DROP TABLE IF EXISTS `subcategories`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `passing_grade_settings`;
DROP TABLE IF EXISTS `website_settings`;
DROP TABLE IF EXISTS `participant_profiles`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel users
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'peserta') NOT NULL DEFAULT 'peserta',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `remember_selector` VARCHAR(64) DEFAULT NULL,
  `remember_validator_hash` VARCHAR(255) DEFAULT NULL,
  `remember_expires_at` DATETIME DEFAULT NULL,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_active` (`role`, `is_active`),
  KEY `idx_users_remember_selector` (`remember_selector`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel participant_profiles
CREATE TABLE `participant_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `phone` VARCHAR(25) DEFAULT NULL,
  `gender` ENUM('L', 'P') DEFAULT NULL,
  `birth_date` DATE DEFAULT NULL,
  `province` VARCHAR(100) DEFAULT NULL,
  `city` VARCHAR(100) DEFAULT NULL,
  `education_level` VARCHAR(60) DEFAULT NULL,
  `target_formation` VARCHAR(150) DEFAULT NULL,
  `bio` TEXT DEFAULT NULL,
  `avatar_path` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_profiles_user` (`user_id`),
  CONSTRAINT `fk_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel categories
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` ENUM('TWK', 'TIU', 'TKP') NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `default_question_count` INT UNSIGNED NOT NULL DEFAULT 30,
  `max_score_per_question` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel subcategories
CREATE TABLE `subcategories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(140) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subcategories_cat_slug` (`category_id`, `slug`),
  KEY `idx_subcategories_name` (`name`),
  CONSTRAINT `fk_subcategories_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel questions
CREATE TABLE `questions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_id` INT UNSIGNED DEFAULT NULL,
  `difficulty` ENUM('Mudah', 'Sedang', 'Sulit', 'HOTS') NOT NULL DEFAULT 'Sedang',
  `question_text` TEXT NOT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `source_reference` VARCHAR(200) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_questions_cat_sub_diff` (`category_id`, `subcategory_id`, `difficulty`),
  KEY `idx_questions_active` (`is_active`),
  CONSTRAINT `fk_questions_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_questions_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_questions_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel question_options
CREATE TABLE `question_options` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question_id` INT UNSIGNED NOT NULL,
  `option_label` ENUM('A', 'B', 'C', 'D', 'E') NOT NULL,
  `option_text` TEXT NOT NULL,
  `is_correct` TINYINT(1) NOT NULL DEFAULT 0,
  `score_weight` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_question_option_label` (`question_id`, `option_label`),
  KEY `idx_options_question` (`question_id`),
  CONSTRAINT `fk_options_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel question_discussions
CREATE TABLE `question_discussions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question_id` INT UNSIGNED NOT NULL,
  `discussion_text` TEXT NOT NULL,
  `legal_reference` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_discussions_question` (`question_id`),
  CONSTRAINT `fk_discussions_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel tryout_packages
CREATE TABLE `tryout_packages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `package_type` ENUM('SKD_LENGKAP', 'TWK', 'TIU', 'TKP', 'LATIHAN_MATERI', 'SIMULASI_PENUH') NOT NULL DEFAULT 'SKD_LENGKAP',
  `difficulty` ENUM('Mudah', 'Sedang', 'Sulit', 'HOTS', 'Campuran') NOT NULL DEFAULT 'Campuran',
  `twk_count` INT UNSIGNED NOT NULL DEFAULT 30,
  `tiu_count` INT UNSIGNED NOT NULL DEFAULT 35,
  `tkp_count` INT UNSIGNED NOT NULL DEFAULT 45,
  `total_questions` INT UNSIGNED NOT NULL DEFAULT 110,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 100,
  `passing_twk` DECIMAL(6,2) NOT NULL DEFAULT 65.00,
  `passing_tiu` DECIMAL(6,2) NOT NULL DEFAULT 80.00,
  `passing_tkp` DECIMAL(6,2) NOT NULL DEFAULT 166.00,
  `start_date` DATETIME DEFAULT NULL,
  `end_date` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `randomize_questions` TINYINT(1) NOT NULL DEFAULT 1,
  `randomize_options` TINYINT(1) NOT NULL DEFAULT 0,
  `discussion_release_mode` ENUM('immediate', 'after_package_end', 'manual') NOT NULL DEFAULT 'immediate',
  `is_discussion_published` TINYINT(1) NOT NULL DEFAULT 1,
  `certificate_mode` ENUM('all', 'passed_only', 'none') NOT NULL DEFAULT 'all',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_packages_slug` (`slug`),
  KEY `idx_packages_active_dates` (`is_active`, `start_date`, `end_date`),
  CONSTRAINT `fk_packages_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel tryout_package_questions
CREATE TABLE `tryout_package_questions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `package_id` INT UNSIGNED NOT NULL,
  `question_id` INT UNSIGNED NOT NULL,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_package_question` (`package_id`, `question_id`),
  KEY `idx_pkg_q_sort` (`package_id`, `sort_order`),
  CONSTRAINT `fk_pkgq_package` FOREIGN KEY (`package_id`) REFERENCES `tryout_packages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pkgq_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel exam_sessions
CREATE TABLE `exam_sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `package_id` INT UNSIGNED NOT NULL,
  `session_token` CHAR(64) NOT NULL,
  `status` ENUM('in_progress', 'completed', 'expired') NOT NULL DEFAULT 'in_progress',
  `started_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `finished_at` DATETIME DEFAULT NULL,
  `current_question_index` INT UNSIGNED NOT NULL DEFAULT 0,
  `question_order_json` LONGTEXT NOT NULL,
  `option_order_json` LONGTEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_session_token` (`session_token`),
  KEY `idx_exam_sessions_user_pkg` (`user_id`, `package_id`, `status`),
  KEY `idx_exam_sessions_status_exp` (`status`, `expires_at`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sessions_package` FOREIGN KEY (`package_id`) REFERENCES `tryout_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel participant_answers
CREATE TABLE `participant_answers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `question_id` INT UNSIGNED NOT NULL,
  `selected_option_id` INT UNSIGNED DEFAULT NULL,
  `selected_label` ENUM('A', 'B', 'C', 'D', 'E') DEFAULT NULL,
  `is_doubtful` TINYINT(1) NOT NULL DEFAULT 0,
  `answered_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_session_question_answer` (`session_id`, `question_id`),
  KEY `idx_answers_session` (`session_id`),
  CONSTRAINT `fk_answers_session` FOREIGN KEY (`session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_answers_question` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_answers_option` FOREIGN KEY (`selected_option_id`) REFERENCES `question_options` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel exam_results
CREATE TABLE `exam_results` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `package_id` INT UNSIGNED NOT NULL,
  `total_questions` INT UNSIGNED NOT NULL DEFAULT 0,
  `answered_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `unanswered_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `twk_correct` INT UNSIGNED NOT NULL DEFAULT 0,
  `tiu_correct` INT UNSIGNED NOT NULL DEFAULT 0,
  `twk_score` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `tiu_score` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `tkp_score` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `total_score` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `twk_min` DECIMAL(6,2) NOT NULL DEFAULT 65.00,
  `tiu_min` DECIMAL(6,2) NOT NULL DEFAULT 80.00,
  `tkp_min` DECIMAL(6,2) NOT NULL DEFAULT 166.00,
  `total_min` DECIMAL(7,2) NOT NULL DEFAULT 311.00,
  `twk_passed` TINYINT(1) NOT NULL DEFAULT 0,
  `tiu_passed` TINYINT(1) NOT NULL DEFAULT 0,
  `tkp_passed` TINYINT(1) NOT NULL DEFAULT 0,
  `is_passed` TINYINT(1) NOT NULL DEFAULT 0,
  `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_results_session` (`session_id`),
  KEY `idx_results_user` (`user_id`),
  KEY `idx_results_package_score` (`package_id`, `is_passed`, `total_score`, `duration_seconds`),
  KEY `idx_results_created_at` (`created_at`),
  CONSTRAINT `fk_results_session` FOREIGN KEY (`session_id`) REFERENCES `exam_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_results_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_results_package` FOREIGN KEY (`package_id`) REFERENCES `tryout_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Tabel passing_grade_settings
CREATE TABLE `passing_grade_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_code` ENUM('TWK', 'TIU', 'TKP', 'TOTAL') NOT NULL,
  `min_score` DECIMAL(6,2) NOT NULL,
  `max_score` DECIMAL(6,2) NOT NULL,
  `points_per_correct` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pg_category` (`category_code`),
  CONSTRAINT `fk_pg_updater` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Tabel certificates
CREATE TABLE `certificates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `result_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `package_id` INT UNSIGNED NOT NULL,
  `certificate_number` VARCHAR(60) NOT NULL,
  `verification_hash` CHAR(32) NOT NULL,
  `issued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cert_result` (`result_id`),
  UNIQUE KEY `uq_cert_number` (`certificate_number`),
  UNIQUE KEY `uq_cert_hash` (`verification_hash`),
  KEY `idx_cert_user` (`user_id`),
  CONSTRAINT `fk_cert_result` FOREIGN KEY (`result_id`) REFERENCES `exam_results` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cert_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cert_package` FOREIGN KEY (`package_id`) REFERENCES `tryout_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Tabel website_settings
CREATE TABLE `website_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_website_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Tabel activity_logs
CREATE TABLE `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(60) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_logs_user` (`user_id`),
  KEY `idx_logs_action_date` (`action`, `created_at`),
  CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Tabel login_attempts (Brute-force protection)
CREATE TABLE `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identifier` VARCHAR(120) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_identifier_ip_time` (`identifier`, `ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Tabel question_imports (Riwayat Upload File Soal)
CREATE TABLE `question_imports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `original_filename` VARCHAR(255) NOT NULL,
  `stored_filename` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(20) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
  `category_code` ENUM('TWK', 'TIU', 'TKP', 'CAMPURAN') NOT NULL DEFAULT 'CAMPURAN',
  `imported_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('imported', 'archived_only', 'failed') NOT NULL DEFAULT 'imported',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_imports_user` (`uploaded_by`),
  CONSTRAINT `fk_imports_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;
