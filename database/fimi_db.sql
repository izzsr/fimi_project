-- FiMi (FitMind) Normalized 3NF Relational Database Schema
-- Target: MySQL 8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4)

CREATE DATABASE IF NOT EXISTS fimi_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE fimi_db;

-- 1. USER (SRS D1)
CREATE TABLE IF NOT EXISTS user (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('Student', 'Teacher') NOT NULL DEFAULT 'Student',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB;

-- 2. SUBJECT (SRS D2)
CREATE TABLE IF NOT EXISTS subject (
    subject_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL,
    curriculum_level VARCHAR(50) NOT NULL DEFAULT 'Year 9',
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB;

-- 3. REVISION_NOTE (SRS D3)
CREATE TABLE IF NOT EXISTS revision_note (
    note_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    topic_title VARCHAR(200) NOT NULL,
    content LONGTEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    date_posted DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL DEFAULT NULL,
    INDEX IDX_note_subj_date (subject_id, date_posted),
    CONSTRAINT fk_note_subject FOREIGN KEY (subject_id)
        REFERENCES subject(subject_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_note_author FOREIGN KEY (user_id)
        REFERENCES user(user_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 4. QUIZ_QUESTION (SRS D4)
CREATE TABLE IF NOT EXISTS quiz_question (
    question_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subject_id INT UNSIGNED NOT NULL,
    question_text TEXT NOT NULL,
    option_a VARCHAR(255) NOT NULL,
    option_b VARCHAR(255) NOT NULL,
    option_c VARCHAR(255) NOT NULL,
    option_d VARCHAR(255) NOT NULL,
    correct_option CHAR(1) NOT NULL,
    explanation TEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL DEFAULT NULL,
    INDEX IDX_question_subj (subject_id),
    CONSTRAINT chk_correct_opt CHECK (correct_option IN ('A', 'B', 'C', 'D')),
    CONSTRAINT fk_question_subject FOREIGN KEY (subject_id)
        REFERENCES subject(subject_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 5. QUIZ_ATTEMPT (SRS D5)
CREATE TABLE IF NOT EXISTS quiz_attempt (
    attempt_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    total_question INT NOT NULL,
    correct_count INT NOT NULL,
    score_percentage DECIMAL(5,2) NOT NULL,
    attempt_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX IDX_attempt_user_date (user_id, attempt_date),
    INDEX IDX_attempt_subj (subject_id),
    CONSTRAINT chk_total_q CHECK (total_question > 0),
    CONSTRAINT chk_correct_cnt CHECK (correct_count >= 0 AND correct_count <= total_question),
    CONSTRAINT chk_score_pct CHECK (score_percentage >= 0.00 AND score_percentage <= 100.00),
    CONSTRAINT fk_attempt_user FOREIGN KEY (user_id)
        REFERENCES user(user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_attempt_subject FOREIGN KEY (subject_id)
        REFERENCES subject(subject_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 6. INQUIRY (SRS D6 - FR-14 Support & Feedback)
CREATE TABLE IF NOT EXISTS inquiry (
    inquiry_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    sender_name VARCHAR(100) NOT NULL,
    sender_email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX IDX_inquiry_user (user_id),
    CONSTRAINT fk_inquiry_user FOREIGN KEY (user_id)
        REFERENCES user(user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 7. AUDIT_LOG (CLO 3 Activity Audit Trail - Immutable Security Log)
CREATE TABLE IF NOT EXISTS audit_log (
    log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action_type VARCHAR(60) NOT NULL,
    target_entity VARCHAR(50) NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX IDX_audit_user_time (user_id, created_at),
    INDEX IDX_audit_action (action_type),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
        REFERENCES user(user_id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;