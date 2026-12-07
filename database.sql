CREATE TABLE IF NOT EXISTS students (
  student_id     INT AUTO_INCREMENT PRIMARY KEY,
  student_number VARCHAR(30)  NOT NULL UNIQUE,
  first_name     VARCHAR(80)  NOT NULL,
  last_name      VARCHAR(80)  NOT NULL,
  email          VARCHAR(120) NOT NULL UNIQUE,
  password       VARCHAR(255) NULL UNIQUE,
  role           ENUM('student','registrar') NOT NULL DEFAULT 'student',
  is_active      TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE students MODIFY password VARCHAR(255) NULL;
ALTER TABLE students ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS grades (
  grade_id   INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  subject    VARCHAR(120) NOT NULL,
  units      INT NOT NULL,
  grade      DECIMAL(3,2) NOT NULL,
  UNIQUE KEY uq_grades_student_subject (student_id, subject),
  FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS honors_criteria (
  criteria_id          INT AUTO_INCREMENT PRIMARY KEY,
  honor_name           VARCHAR(60) NOT NULL UNIQUE,
  minimum_gwa          DECIMAL(3,2) NOT NULL,
  maximum_gwa          DECIMAL(3,2) NOT NULL,
  lowest_grade_allowed DECIMAL(3,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample honors (edit to match LCC's actual criteria)
INSERT INTO honors_criteria (honor_name, minimum_gwa, maximum_gwa, lowest_grade_allowed) VALUES
('Summa Cum Laude', 1.00, 1.20, 1.50),
('Magna Cum Laude', 1.21, 1.45, 1.75),
('Cum Laude',      1.46, 1.75, 2.00)
ON DUPLICATE KEY UPDATE
  minimum_gwa = VALUES(minimum_gwa),
  maximum_gwa = VALUES(maximum_gwa),
  lowest_grade_allowed = VALUES(lowest_grade_allowed);
