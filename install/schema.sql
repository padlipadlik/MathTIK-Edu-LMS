-- ============================================================================
-- MathTIK Edu LMS - Skema Database Lengkap & Dummy Data Seeder
-- Engine  : InnoDB
-- Charset : utf8mb4 (utf8mb4_unicode_ci)
-- Target  : MySQL 8.0+ / MariaDB 10.4+
-- ============================================================================

SET NAMES utf8mb4;
SET TIME_ZONE = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. USERS (Multi-Role RBAC & Gamifikasi Dasar)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(60) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(120) NOT NULL,
    `role` ENUM('admin', 'guru', 'wali_kelas', 'siswa') NOT NULL DEFAULT 'siswa',
    `avatar` VARCHAR(255) NULL,
    `bio` TEXT NULL,
    `xp` INT UNSIGNED NOT NULL DEFAULT 0,
    `level` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role`),
    KEY `idx_users_xp_leaderboard` (`xp` DESC, `level` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. CLASSES (Data Kelas)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `classes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL COMMENT 'Contoh: XII RPL 1, XI IPA 2',
    `grade_level` TINYINT UNSIGNED NOT NULL COMMENT 'Tingkat: 10, 11, 12',
    `major` VARCHAR(60) NOT NULL COMMENT 'Jurusan: RPL, TKJ, IPA, IPS',
    `academic_year` VARCHAR(20) NOT NULL COMMENT 'Contoh: 2026/2027',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_classes_name_year` (`name`, `academic_year`),
    KEY `idx_classes_grade_major` (`grade_level`, `major`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. CLASS MEMBERS (Relasi Anggota Kelas: Siswa, Wali Kelas, Ketua Kelas)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `class_members` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `class_id` INT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `role` ENUM('siswa', 'wali_kelas', 'ketua_kelas') NOT NULL DEFAULT 'siswa',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_class_members_class_user` (`class_id`, `user_id`),
    KEY `idx_cm_user_role` (`user_id`, `role`),
    CONSTRAINT `fk_cm_class`
        FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cm_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. SUBJECTS (Mata Pelajaran per Kelas & Guru Pengampu)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subjects` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `class_id` INT UNSIGNED NOT NULL,
    `teacher_id` BIGINT UNSIGNED NULL,
    `color` VARCHAR(20) NOT NULL DEFAULT '#4F46E5',
    `icon` VARCHAR(60) NOT NULL DEFAULT 'fa-solid fa-book',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_subjects_code` (`code`),
    KEY `idx_subjects_class` (`class_id`),
    KEY `idx_subjects_teacher` (`teacher_id`),
    CONSTRAINT `fk_subjects_class`
        FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_subjects_teacher`
        FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. MATERIALS (Modul Bahan Ajar / Materi)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `materials` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `content` LONGTEXT NULL,
    `file_path` VARCHAR(255) NULL,
    `video_url` VARCHAR(255) NULL,
    `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_materials_subject_created` (`subject_id`, `created_at` DESC),
    CONSTRAINT `fk_materials_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. ASSIGNMENTS (Sistem Tugas)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assignments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `due_date` DATETIME NOT NULL,
    `max_score` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    `attachment` VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    KEY `idx_assignments_subject_due` (`subject_id`, `due_date`),
    CONSTRAINT `fk_assignments_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. SUBMISSIONS (Pengumpulan & Penilaian Tugas)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `submissions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `assignment_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `file_path` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `score` DECIMAL(5,2) NULL,
    `feedback` TEXT NULL,
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `graded_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_submissions_assign_student` (`assignment_id`, `student_id`),
    KEY `idx_submissions_student` (`student_id`),
    KEY `idx_submissions_graded` (`graded_at`),
    CONSTRAINT `fk_submissions_assignment`
        FOREIGN KEY (`assignment_id`) REFERENCES `assignments` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_submissions_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. QUIZZES (Ujian Online / CBT)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quizzes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 45,
    `passing_score` DECIMAL(5,2) NOT NULL DEFAULT 75.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    KEY `idx_quizzes_subject_active` (`subject_id`, `is_active`),
    CONSTRAINT `fk_quizzes_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. QUIZ QUESTIONS (Butir Soal Pilihan Ganda CBT)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_questions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quiz_id` BIGINT UNSIGNED NOT NULL,
    `question_text` TEXT NOT NULL,
    `option_a` TEXT NOT NULL,
    `option_b` TEXT NOT NULL,
    `option_c` TEXT NOT NULL,
    `option_d` TEXT NOT NULL,
    `correct_option` ENUM('A', 'B', 'C', 'D') NOT NULL,
    `points` DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    PRIMARY KEY (`id`),
    KEY `idx_qq_quiz` (`quiz_id`),
    CONSTRAINT `fk_qq_quiz`
        FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. QUIZ ATTEMPTS (Riwayat Pengerjaan & Auto-Grading CBT)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quiz_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quiz_id` BIGINT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `score` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    `total_correct` INT UNSIGNED NOT NULL DEFAULT 0,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_qa_quiz_student` (`quiz_id`, `student_id`),
    KEY `idx_qa_student_finished` (`student_id`, `finished_at`),
    CONSTRAINT `fk_qa_quiz`
        FOREIGN KEY (`quiz_id`) REFERENCES `quizzes` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_qa_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. ATTENDANCE (Presensi / Kehadiran Siswa)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NULL,
    `class_id` INT UNSIGNED NOT NULL,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `date` DATE NOT NULL,
    `status` ENUM('hadir', 'izin', 'sakit', 'alpha') NOT NULL DEFAULT 'hadir',
    `notes` VARCHAR(255) NULL,
    PRIMARY KEY (`id`),
    KEY `idx_att_class_date` (`class_id`, `date`),
    KEY `idx_att_student_date` (`student_id`, `date`),
    KEY `idx_att_subject_date` (`subject_id`, `date`),
    CONSTRAINT `fk_att_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_att_class`
        FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_att_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. PKL ENTRIES (Jurnal Praktik Kerja Lapangan / Prakerin)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pkl_entries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `company_name` VARCHAR(160) NOT NULL,
    `date` DATE NOT NULL,
    `activity_description` TEXT NOT NULL,
    `photo_proof` VARCHAR(255) NULL,
    `mentor_notes` TEXT NULL,
    `status` ENUM('pending', 'approved') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (`id`),
    KEY `idx_pkl_student_date` (`student_id`, `date` DESC),
    KEY `idx_pkl_status` (`status`),
    CONSTRAINT `fk_pkl_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. PORTFOLIOS (Portofolio Karya Siswa)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `portfolios` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(160) NOT NULL,
    `category` VARCHAR(60) NOT NULL,
    `description` TEXT NOT NULL,
    `image_url` VARCHAR(255) NULL,
    `demo_link` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_portfolios_student` (`student_id`),
    KEY `idx_portfolios_category` (`category`),
    CONSTRAINT `fk_portfolios_student`
        FOREIGN KEY (`student_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. FORUMS & FORUM REPLIES (Diskusi & Balasan Bertingkat / Nested Replies)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forums` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `subject_id` INT UNSIGNED NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `content` LONGTEXT NOT NULL,
    `likes_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_forums_subject_created` (`subject_id`, `created_at` DESC),
    KEY `idx_forums_user` (`user_id`),
    CONSTRAINT `fk_forums_subject`
        FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_forums_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forum_replies` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `forum_id` BIGINT UNSIGNED NOT NULL,
    `parent_id` BIGINT UNSIGNED NULL COMMENT 'Self-referencing FK untuk nested replies bertingkat',
    `user_id` BIGINT UNSIGNED NOT NULL,
    `content` TEXT NOT NULL,
    `likes_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_fr_forum_parent` (`forum_id`, `parent_id`, `created_at`),
    KEY `idx_fr_parent` (`parent_id`),
    KEY `idx_fr_user` (`user_id`),
    CONSTRAINT `fk_fr_forum`
        FOREIGN KEY (`forum_id`) REFERENCES `forums` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_fr_parent`
        FOREIGN KEY (`parent_id`) REFERENCES `forum_replies` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_fr_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forum_likes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `target_type` ENUM('forum', 'reply') NOT NULL,
    `target_id` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_forum_likes_user_target` (`user_id`, `target_type`, `target_id`),
    KEY `idx_fl_target` (`target_type`, `target_id`),
    CONSTRAINT `fk_fl_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. BADGES & USER BADGES (Gamifikasi Lencana Penghargaan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `badges` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `icon` VARCHAR(80) NOT NULL DEFAULT 'fa-solid fa-award',
    `xp_reward` INT UNSIGNED NOT NULL DEFAULT 50,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_badges_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_badges` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `badge_id` INT UNSIGNED NOT NULL,
    `earned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_badges_user_badge` (`user_id`, `badge_id`),
    KEY `idx_ub_badge` (`badge_id`),
    CONSTRAINT `fk_ub_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ub_badge`
        FOREIGN KEY (`badge_id`) REFERENCES `badges` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. SYSTEM SETTINGS (Pengaturan Sistem & Konfigurasi Sekolah)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` TEXT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_system_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- DUMMY DATA SEEDER AWAL (Siap Pakai Setelah Import)
-- Password default semua akun dummy di bawah: "password"
-- Hash bcrypt PHP PASSWORD_DEFAULT: $2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi
-- ============================================================================

-- 1. Akun Pengguna Awal (1 Admin, 2 Guru, 2 Siswa)
INSERT INTO `users` (`id`, `username`, `password_hash`, `full_name`, `email`, `role`, `avatar`, `bio`, `xp`, `level`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator MathTIK', 'admin@mathtik.sch.id', 'admin', NULL, 'Pengelola utama platform MathTIK Edu LMS.', 0, 1),
(2, 'guru_matematika', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Budi Santoso, S.Pd.', 'budi.santoso@mathtik.sch.id', 'guru', NULL, 'Guru Matematika SMA/SMK pengampu Kalkulus & Logika.', 500, 3),
(3, 'guru_rpl', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Siti Rahmawati, S.Kom.', 'siti.rahma@mathtik.sch.id', 'guru', NULL, 'Guru Pemrograman Web & Basis Data sekaligus Wali Kelas XII RPL 1.', 650, 4),
(4, 'andi_siswa', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Andi Pratama', 'andi.pratama@siswa.mathtik.sch.id', 'siswa', NULL, 'Siswa kelas XII RPL 1 yang antusias belajar PHP & Algoritma.', 250, 2),
(5, 'dewi_siswa', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Dewi Lestari', 'dewi.lestari@siswa.mathtik.sch.id', 'siswa', NULL, 'Siswa kelas XII RPL 1 peminat UI/UX dan Matematika Diskrit.', 420, 3)
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`);

-- 2. Kelas Awal (1 Kelas: XII RPL 1)
INSERT INTO `classes` (`id`, `name`, `grade_level`, `major`, `academic_year`) VALUES
(1, 'XII RPL 1', 12, 'RPL', '2026/2027')
ON DUPLICATE KEY UPDATE `major` = VALUES(`major`);

-- 3. Anggota Kelas XII RPL 1 (1 Wali Kelas & 2 Siswa)
INSERT INTO `class_members` (`id`, `class_id`, `user_id`, `role`) VALUES
(1, 1, 3, 'wali_kelas'),
(2, 1, 4, 'siswa'),
(3, 1, 5, 'siswa')
ON DUPLICATE KEY UPDATE `role` = VALUES(`role`);

-- 4. Mata Pelajaran Contoh untuk XII RPL 1
INSERT INTO `subjects` (`id`, `name`, `code`, `class_id`, `teacher_id`, `color`, `icon`) VALUES
(1, 'Matematika Terapan & Logika', 'MTK-XII-RPL1', 1, 2, '#4F46E5', 'fa-solid fa-square-root-variable'),
(2, 'Pemrograman Web & Basis Data', 'PWB-XII-RPL1', 1, 3, '#0EA5E9', 'fa-solid fa-code')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 5. Materi, Tugas & Kuis Awal
INSERT INTO `materials` (`id`, `subject_id`, `title`, `description`, `content`, `views_count`) VALUES
(1, 1, 'Matriks & Transformasi Geometri', 'Pengenalan operasi matriks untuk pemodelan grafika komputer.', '<p>Matriks digunakan secara luas dalam transformasi 2D/3D pada aplikasi modern.</p>', 12),
(2, 2, 'Arsitektur MVC dengan PHP Native & PDO', 'Membangun backend ringan dan aman dari SQL Injection.', '<p>Gunakan Prepared Statements pada PDO untuk menjaga keamanan query database.</p>', 18)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

INSERT INTO `assignments` (`id`, `subject_id`, `title`, `description`, `due_date`, `max_score`) VALUES
(1, 2, 'Implementasi CRUD Siswa dengan PDO', 'Buat modul CRUD sederhana menggunakan PHP PDO Prepared Statements.', DATE_ADD(NOW(), INTERVAL 7 DAY), 100.00)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

INSERT INTO `quizzes` (`id`, `subject_id`, `title`, `duration_minutes`, `passing_score`, `is_active`) VALUES
(1, 1, 'Kuis Logika & Matriks Dasar', 30, 75.00, 1)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

INSERT INTO `quiz_questions` (`id`, `quiz_id`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `points`) VALUES
(1, 1, 'Jika matriks A berordo 2x3 dan matriks B berordo 3x2, maka hasil perkalian A x B berordo...', '2x2', '3x3', '2x3', '3x2', 'A', 50.00),
(2, 1, 'Dalam SQL dengan PDO, fitur utama untuk mencegah SQL Injection adalah...', 'addslashes()', 'Prepared Statements', 'md5()', 'base64_encode()', 'B', 50.00)
ON DUPLICATE KEY UPDATE `question_text` = VALUES(`question_text`);

-- 6. Beberapa Badge Awal Gamifikasi (Sesuai Gamification Engine)
INSERT INTO `badges` (`id`, `name`, `description`, `icon`, `xp_reward`) VALUES
(1, 'First Step', 'Menyelesaikan tugas pertama di MathTIK Edu LMS.', 'fa-solid fa-shoe-prints', 50),
(2, 'Quiz Master', 'Mendapatkan nilai 100 pada kuis CBT.', 'fa-solid fa-crown', 150),
(3, 'Forum Guru', 'Membuat lebih dari 5 postingan diskusi yang bermanfaat.', 'fa-solid fa-comments', 100),
(4, 'PKL Champion', 'Menyelesaikan 30 hari jurnal magang PKL yang disetujui.', 'fa-solid fa-trophy', 300)
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`), `xp_reward` = VALUES(`xp_reward`);

INSERT INTO `user_badges` (`id`, `user_id`, `badge_id`) VALUES
(1, 4, 1),
(2, 5, 1)
ON DUPLICATE KEY UPDATE `badge_id` = VALUES(`badge_id`);

-- 7. Pengaturan Sistem Awal
INSERT INTO `system_settings` (`id`, `setting_key`, `setting_value`) VALUES
(1, 'school_name', 'SMK/SMA Unggulan MathTIK'),
(2, 'school_tagline', 'Belajar Matematika & Teknologi Lebih Interaktif'),
(3, 'active_academic_year', '2026/2027'),
(4, 'gamification_enabled', '1'),
(5, 'ai_edubot_enabled', '1')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

SET FOREIGN_KEY_CHECKS = 1;
