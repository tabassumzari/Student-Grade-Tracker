-- Adds teacher accounts WITHOUT touching your students/results.
-- Run this in phpMyAdmin (SQL tab, database sppu_grade_tracker) if you already have data.
USE sppu_grade_tracker;
CREATE TABLE IF NOT EXISTS users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)  NOT NULL UNIQUE,
    display_name    VARCHAR(100) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('admin','teacher') NOT NULL DEFAULT 'teacher',
    must_change     TINYINT(1)   NOT NULL DEFAULT 1,
    failed_attempts INT          NOT NULL DEFAULT 0,
    locked_until    DATETIME     NULL,
    last_login      DATETIME     NULL,
    created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- First admin: username "admin", password "admin123" (you are forced to change it at first login)
INSERT INTO users (username, display_name, password_hash, role, must_change)
SELECT 'admin', 'Administrator', '$2y$10$nLvjt5sAJCc/Z7r.PtoxsO33jMSOEcaC2wFyv5i72r.p6PRoqGJNG', 'admin', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users);
