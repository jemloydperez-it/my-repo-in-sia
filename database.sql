-- ============================================================
-- DangalLumina: Academic Honors Evaluator
-- Developer: Jemloyd Perez (BSIT 3B)
-- Database schema and sample data
-- Target: MySQL 8.0+ / MariaDB 10.2+ (phpMyAdmin)
-- ============================================================

CREATE DATABASE IF NOT EXISTS dangallumina
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dangallumina;

-- Drop in reverse dependency order so re-importing never fails
SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW IF EXISTS v_student_gwa;
DROP TABLE IF EXISTS grades;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS honors_criteria;
DROP TABLE IF EXISTS students;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- STUDENTS: academic records (no login data here)
-- ------------------------------------------------------------
CREATE TABLE students (
  student_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_number  VARCHAR(20)  NOT NULL,
  first_name      VARCHAR(50)  NOT NULL,
  last_name       VARCHAR(50)  NOT NULL,
  email           VARCHAR(100) NOT NULL,
  status          ENUM('enrolled','graduated','withdrawn') NOT NULL DEFAULT 'enrolled',
  PRIMARY KEY (student_id),
  UNIQUE KEY uq_students_number (student_number),
  UNIQUE KEY uq_students_email (email)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- USERS: login accounts for the Registrar and Students
-- role = 'registrar' has no student record;
-- role = 'student' must link to exactly one student record.
-- ------------------------------------------------------------
CREATE TABLE users (
  user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,   -- store password_hash() output from PHP, never plain text
  role          ENUM('registrar','student') NOT NULL,
  student_id    INT UNSIGNED NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_student (student_id),
  CONSTRAINT fk_users_student FOREIGN KEY (student_id)
    REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT chk_users_role_link CHECK (
    (role = 'student'   AND student_id IS NOT NULL) OR
    (role = 'registrar' AND student_id IS NULL)
  )
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- GRADES: one row per subject per student
-- Philippine grading scale: 1.00 = best, 5.00 = failed
-- ------------------------------------------------------------
CREATE TABLE grades (
  grade_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  subject    VARCHAR(100) NOT NULL,
  units      DECIMAL(3,1) NOT NULL,
  grade      DECIMAL(4,2) NOT NULL,
  PRIMARY KEY (grade_id),
  KEY idx_grades_student (student_id),
  CONSTRAINT fk_grades_student FOREIGN KEY (student_id)
    REFERENCES students (student_id) ON DELETE CASCADE,
  CONSTRAINT chk_grades_units CHECK (units > 0),
  CONSTRAINT chk_grades_range CHECK (grade BETWEEN 1.00 AND 5.00)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- HONORS CRITERIA: set by the Registrar
-- minimum_gwa / maximum_gwa: GWA range for the honor (1.00 = best)
-- lowest_grade_allowed: the worst single grade permitted
-- ------------------------------------------------------------
CREATE TABLE honors_criteria (
  criteria_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  honor_name           VARCHAR(50)  NOT NULL,
  minimum_gwa          DECIMAL(4,2) NOT NULL,
  maximum_gwa          DECIMAL(4,2) NOT NULL,
  lowest_grade_allowed DECIMAL(4,2) NOT NULL,
  status               ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (criteria_id),
  UNIQUE KEY uq_honor_name (honor_name),
  CONSTRAINT chk_criteria_range CHECK (minimum_gwa <= maximum_gwa),
  CONSTRAINT chk_criteria_grade CHECK (lowest_grade_allowed BETWEEN 1.00 AND 5.00)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- VIEW: computed GWA and worst grade per student (for testing;
-- the official computation runs in PHP)
-- ------------------------------------------------------------
CREATE VIEW v_student_gwa AS
SELECT
  s.student_id,
  s.student_number,
  CONCAT(s.first_name, ' ', s.last_name) AS full_name,
  ROUND(SUM(g.units * g.grade) / SUM(g.units), 3) AS gwa,
  MAX(g.grade) AS worst_grade
FROM students s
JOIN grades g ON g.student_id = s.student_id
GROUP BY s.student_id, s.student_number, s.first_name, s.last_name;

-- ============================================================
-- SAMPLE DATA
-- ============================================================

INSERT INTO honors_criteria (honor_name, minimum_gwa, maximum_gwa, lowest_grade_allowed, status) VALUES
  ('Summa Cum Laude', 1.00, 1.20, 1.50, 'active'),
  ('Magna Cum Laude', 1.21, 1.45, 1.75, 'active'),
  ('Cum Laude',       1.46, 1.75, 2.00, 'active');

INSERT INTO students (student_number, first_name, last_name, email, status) VALUES
  ('2021-00101', 'Maria', 'Santos',    'maria.santos@example.com',  'enrolled'),  -- PASSES Summa
  ('2021-00102', 'Juan',  'Dela Cruz', 'juan.delacruz@example.com', 'enrolled'),  -- FAILS honors (grade too low)
  ('2021-00103', 'Ana',   'Reyes',     'ana.reyes@example.com',     'enrolled'),  -- PASSES Magna
  ('2021-00104', 'Pedro', 'Lim',       'pedro.lim@example.com',     'enrolled');  -- No honors (GWA too high)

-- Registrar account (placeholder hash: replace with a real password_hash() value)
-- Student accounts (placeholder hashes, same note applies)
INSERT INTO users (username, password_hash, role, student_id) VALUES
  ('registrar01',              '$2y$10$P1a2ePfQTk8yIRujC6WC3eiNm4h/o7WPJLkpm3il0n9yG.Ka6R0T.', 'registrar', NULL),
  ('maria.santos@example.com', '$2y$10$P1a2ePfQTk8yIRujC6WC3eiNm4h/o7WPJLkpm3il0n9yG.Ka6R0T.', 'student', 1),
  ('juan.delacruz@example.com','$2y$10$P1a2ePfQTk8yIRujC6WC3eiNm4h/o7WPJLkpm3il0n9yG.Ka6R0T.', 'student', 2),
  ('ana.reyes@example.com',    '$2y$10$P1a2ePfQTk8yIRujC6WC3eiNm4h/o7WPJLkpm3il0n9yG.Ka6R0T.', 'student', 3),
  ('pedro.lim@example.com',    '$2y$10$P1a2ePfQTk8yIRujC6WC3eiNm4h/o7WPJLkpm3il0n9yG.Ka6R0T.', 'student', 4);

-- Maria: GWA = 16.25 / 14 = 1.161 (Summa range, worst grade 1.50 <= 1.50) -> PASS
INSERT INTO grades (student_id, subject, units, grade) VALUES
  (1, 'Programming 1',     3.0, 1.00),
  (1, 'Data Structures',   3.0, 1.00),
  (1, 'Database Systems',  3.0, 1.25),
  (1, 'Discrete Math',     2.0, 1.00),
  (1, 'Technical Writing', 3.0, 1.50);

-- Juan: GWA = 16.50 / 12 = 1.375 (Magna range, BUT worst grade 2.25 > 1.75) -> FAIL
INSERT INTO grades (student_id, subject, units, grade) VALUES
  (2, 'Programming 1',    3.0, 1.00),
  (2, 'Data Structures',  3.0, 1.00),
  (2, 'Database Systems', 3.0, 2.25),
  (2, 'Discrete Math',    3.0, 1.25);

-- Ana: GWA = 16.50 / 12 = 1.375 (Magna range, worst grade 1.50 <= 1.75) -> PASS
INSERT INTO grades (student_id, subject, units, grade) VALUES
  (3, 'Programming 1',    3.0, 1.25),
  (3, 'Data Structures',  3.0, 1.25),
  (3, 'Database Systems', 3.0, 1.50),
  (3, 'Discrete Math',    3.0, 1.50);

-- Pedro: GWA = 18.75 / 9 = 2.083 (outside every honors range) -> no honors
INSERT INTO grades (student_id, subject, units, grade) VALUES
  (4, 'Programming 1',    3.0, 2.00),
  (4, 'Data Structures',  3.0, 2.25),
  (4, 'Database Systems', 3.0, 2.00);

-- ============================================================
-- TEST QUERIES (run after import to verify)
-- ============================================================

-- Expected GWA per student:
-- SELECT * FROM v_student_gwa;

-- Expected: Maria 1.161 | Juan 1.375 | Ana 1.375 | Pedro 2.083

-- Expected honors result (PHP must apply both checks):
--   Maria : Summa Cum Laude  -> PASS (GWA in range, worst grade 1.50 allowed)
--   Juan  : FAIL, worst grade 2.25 exceeds 1.75 allowed for Magna Cum Laude
--   Ana   : Magna Cum Laude  -> PASS (GWA in range, worst grade 1.50 allowed)
--   Pedro : no honors (GWA 2.083 outside all ranges)

-- Check for disqualifying grades:
-- SELECT s.student_number, g.subject, g.grade
-- FROM grades g JOIN students s ON s.student_id = g.student_id
-- WHERE g.grade > 1.75;
