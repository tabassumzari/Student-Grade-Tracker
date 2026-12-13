-- ============================================================
--  SPPU Grade Tracker - Database Setup (import in phpMyAdmin)
-- ============================================================
CREATE DATABASE IF NOT EXISTS sppu_grade_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sppu_grade_tracker;

DROP TABLE IF EXISTS results;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS subjects;

CREATE TABLE students (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    roll_no    VARCHAR(20)  NOT NULL UNIQUE,
    email      VARCHAR(100) NOT NULL DEFAULT '',
    division   CHAR(1)      NOT NULL DEFAULT '',
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subjects (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    code    VARCHAR(15)  NOT NULL,
    name    VARCHAR(100) NOT NULL,
    credits INT          NOT NULL DEFAULT 3,
    semester TINYINT     NOT NULL DEFAULT 5
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE results (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    marks      INT NOT NULL,
    exam_year  YEAR    DEFAULT 2024,
    semester   TINYINT DEFAULT 5,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    UNIQUE KEY uq_result (student_id, subject_id, exam_year, semester),
    KEY idx_term (exam_year, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO subjects (code, name, credits) VALUES
('CS501', 'Data Structures & Algorithms', 4),
('CS502', 'Database Management Systems',  4),
('CS503', 'Computer Networks',            4),
('CS504', 'Operating Systems',            4),
('CS505', 'Software Engineering',         3),
('CS506', 'Theory of Computation',        3);

-- Sample subjects for other semesters (edit them on the Subjects page)
INSERT INTO subjects (code, name, credits, semester) VALUES
('CS601', 'Data Science & Big Data Analytics', 4, 6),
('CS602', 'Web Technology',                    4, 6),
('CS603', 'Artificial Intelligence',           4, 6),
('CS604', 'Cloud Computing',                   3, 6),
('CS605', 'Compiler Design',                   3, 6),
('CS606', 'Mini Project',                      2, 6),
('CS401', 'Engineering Mathematics III',       4, 4),
('CS402', 'Digital Electronics',               4, 4),
('CS403', 'Object Oriented Programming',       4, 4),
('CS404', 'Computer Organization',             4, 4),
('CS405', 'Discrete Structures',               3, 4),
('CS406', 'Data Structures',                   3, 4);

INSERT INTO students (name, roll_no, email, division) VALUES
('Rohit Patil',     '21CE001', 'rohit@mail.com',  'A'),
('Priya Sharma',    '21CE002', 'priya@mail.com',  'A'),
('Amit Jadhav',     '21CE003', 'amit@mail.com',   'B'),
('Sneha Kulkarni',  '21CE004', 'sneha@mail.com',  'B'),
('Aditya Deshmukh', '21CE005', 'aditya@mail.com', 'A'),
('Neha Joshi',      '21CE006', 'neha@mail.com',   'C'),
('Karan Mehta',     '21CE007', 'karan@mail.com',  'C'),
('Isha Bhosale',    '21CE008', '',                'B');

INSERT INTO results (student_id, subject_id, marks, exam_year, semester) VALUES
(1,1,82,2024,5),(1,2,76,2024,5),(1,3,91,2024,5),(1,4,68,2024,5),(1,5,74,2024,5),(1,6,85,2024,5),
(2,1,95,2024,5),(2,2,88,2024,5),(2,3,79,2024,5),(2,4,92,2024,5),(2,5,87,2024,5),(2,6,90,2024,5),
(3,1,45,2024,5),(3,2,52,2024,5),(3,3,61,2024,5),(3,4,48,2024,5),(3,5,55,2024,5),(3,6,42,2024,5),
(4,1,72,2024,5),(4,2,65,2024,5),(4,3,58,2024,5),(4,4,70,2024,5),(4,5,63,2024,5),(4,6,69,2024,5),
(5,1,64,2024,5),(5,2,71,2024,5),(5,3,38,2024,5),(5,4,59,2024,5),(5,5,66,2024,5),(5,6,52,2024,5),
(6,1,89,2024,5),(6,2,93,2024,5),(6,3,84,2024,5),(6,4,81,2024,5),(6,5,96,2024,5),(6,6,78,2024,5),
(7,1,55,2024,5),(7,2,47,2024,5),(7,3,60,2024,5),
(8,1,77,2024,5),(8,2,81,2024,5),(8,3,73,2024,5),(8,4,79,2024,5),(8,5,85,2024,5),(8,6,70,2024,5),
-- Previous semester (Sem 4, 2023) so CGPA and history have something to show
(1,13,70,2023,4),(1,14,66,2023,4),(1,15,74,2023,4),(1,16,72,2023,4),(1,17,68,2023,4),(1,18,75,2023,4),(2,13,90,2023,4),(2,14,92,2023,4),(2,15,88,2023,4),(2,16,85,2023,4),(2,17,91,2023,4),(2,18,89,2023,4),(3,13,38,2023,4),(3,14,45,2023,4),(3,15,50,2023,4),(3,16,41,2023,4),(3,17,47,2023,4),(3,18,44,2023,4),(4,13,62,2023,4),(4,14,58,2023,4),(4,15,66,2023,4),(4,16,70,2023,4),(4,17,64,2023,4),(4,18,60,2023,4),(5,13,66,2023,4),(5,14,70,2023,4),(5,15,55,2023,4),(5,16,62,2023,4),(5,17,68,2023,4),(5,18,59,2023,4),(6,13,80,2023,4),(6,14,85,2023,4),(6,15,78,2023,4),(6,16,88,2023,4),(6,17,82,2023,4),(6,18,84,2023,4);

-- ── Teacher accounts (kept when you re-import; see upgrade_auth.sql) ──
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
