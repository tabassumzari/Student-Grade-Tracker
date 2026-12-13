-- Optional: the app adds this column by itself on first use. Run it manually only if your
-- MySQL user is not allowed to ALTER tables. Your existing subjects become Semester 5.
USE sppu_grade_tracker;
ALTER TABLE subjects ADD COLUMN semester TINYINT NOT NULL DEFAULT 5;
