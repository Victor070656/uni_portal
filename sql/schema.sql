-- Nigerian University Portal Database Schema

CREATE DATABASE IF NOT EXISTS university_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE university_portal;

-- Departments Table
CREATE TABLE departments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,
    code VARCHAR(10) NOT NULL UNIQUE,
    faculty VARCHAR(100) NOT NULL,
    hod_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Academic Sessions Table
CREATE TABLE academic_sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_name VARCHAR(20) NOT NULL UNIQUE, -- e.g., '2023/2024'
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Semesters Table
CREATE TABLE semesters (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT NOT NULL,
    semester_name VARCHAR(20) NOT NULL, -- 'First Semester', 'Second Semester'
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE
);

-- Users Table (for authentication)
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'staff', 'student') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Admin Table
CREATE TABLE admins (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Staff Table
CREATE TABLE staff (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    staff_id VARCHAR(20) NOT NULL UNIQUE,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50),
    department_id INT NOT NULL,
    designation VARCHAR(100),
    qualification VARCHAR(200),
    phone VARCHAR(20),
    address TEXT,
    date_employed DATE,
    profile_picture VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- Students Table
CREATE TABLE students (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL UNIQUE,
    matric_number VARCHAR(20) NOT NULL UNIQUE,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50),
    department_id INT NOT NULL,
    level INT NOT NULL DEFAULT 100,
    year_admitted INT NOT NULL,
    date_of_birth DATE,
    gender ENUM('Male', 'Female') NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    state_of_origin VARCHAR(50),
    lga VARCHAR(50),
    next_of_kin VARCHAR(100),
    next_of_kin_phone VARCHAR(20),
    profile_picture VARCHAR(255),
    is_graduated BOOLEAN DEFAULT FALSE,
    graduation_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- Courses Table
CREATE TABLE courses (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_code VARCHAR(10) NOT NULL UNIQUE,
    course_title VARCHAR(200) NOT NULL,
    department_id INT NOT NULL,
    units INT NOT NULL DEFAULT 3,
    level INT NOT NULL,
    semester INT NOT NULL, -- 1 for first semester, 2 for second semester
    description TEXT,
    is_elective BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- Course Prerequisites Table
CREATE TABLE course_prerequisites (
    id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT NOT NULL,
    prerequisite_course_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (prerequisite_course_id) REFERENCES courses(id) ON DELETE CASCADE,
    UNIQUE KEY unique_prerequisite (course_id, prerequisite_course_id)
);

-- Course Allocations (Staff-Course assignments)
CREATE TABLE course_allocations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    staff_id INT NOT NULL,
    course_id INT NOT NULL,
    session_id INT NOT NULL,
    semester_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    UNIQUE KEY unique_allocation (staff_id, course_id, session_id, semester_id)
);

-- Student Course Registrations
CREATE TABLE course_registrations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    session_id INT NOT NULL,
    semester_id INT NOT NULL,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'approved', 'declined') DEFAULT 'pending',
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by) REFERENCES users(id),
    UNIQUE KEY unique_registration (student_id, course_id, session_id, semester_id)
);

-- Student Results Table
CREATE TABLE results (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    session_id INT NOT NULL,
    semester_id INT NOT NULL,
    ca_score DECIMAL(5,2) DEFAULT 0, -- Continuous Assessment (out of 30)
    exam_score DECIMAL(5,2) DEFAULT 0, -- Examination (out of 70)
    total_score DECIMAL(5,2) GENERATED ALWAYS AS (ca_score + exam_score) STORED,
    grade CHAR(1) GENERATED ALWAYS AS (
        CASE
            WHEN (ca_score + exam_score) >= 70 THEN 'A'
            WHEN (ca_score + exam_score) >= 60 THEN 'B'
            WHEN (ca_score + exam_score) >= 50 THEN 'C'
            WHEN (ca_score + exam_score) >= 45 THEN 'D'
            WHEN (ca_score + exam_score) >= 40 THEN 'E'
            ELSE 'F'
        END
    ) STORED,
    uploaded_by INT NOT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES staff(id),
    UNIQUE KEY unique_result (student_id, course_id, session_id, semester_id)
);

-- Attendance Table
CREATE TABLE attendance (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    session_id INT NOT NULL,
    semester_id INT NOT NULL,
    total_classes INT DEFAULT 0,
    classes_attended INT DEFAULT 0,
    attendance_percentage DECIMAL(5,2) GENERATED ALWAYS AS (
        CASE WHEN total_classes > 0 THEN (classes_attended / total_classes) * 100 ELSE 0 END
    ) STORED,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (semester_id) REFERENCES semesters(id) ON DELETE CASCADE,
    UNIQUE KEY unique_attendance (student_id, course_id, session_id, semester_id)
);

-- Payment Categories Table
CREATE TABLE payment_categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    amount DECIMAL(10,2) NOT NULL,
    is_mandatory BOOLEAN DEFAULT TRUE,
    applicable_levels JSON, -- Array of levels this payment applies to
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Student Payments Table
CREATE TABLE student_payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    payment_category_id INT NOT NULL,
    session_id INT NOT NULL,
    amount_due DECIMAL(10,2) NOT NULL,
    amount_paid DECIMAL(10,2) DEFAULT 0,
    balance DECIMAL(10,2) GENERATED ALWAYS AS (amount_due - amount_paid) STORED,
    payment_status ENUM('pending', 'partial', 'completed', 'overpaid')
        GENERATED ALWAYS AS (
            CASE
                WHEN amount_paid = 0 THEN 'pending'
                WHEN amount_paid < amount_due THEN 'partial'
                WHEN amount_paid = amount_due THEN 'completed'
                ELSE 'overpaid'
            END
        ) STORED,
    due_date DATE NOT NULL,
    payment_reference VARCHAR(100),
    verified BOOLEAN DEFAULT FALSE,
    verified_by INT NULL,
    verified_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (payment_category_id) REFERENCES payment_categories(id),
    FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
    FOREIGN KEY (verified_by) REFERENCES users(id)
);

-- System Settings Table
CREATE TABLE system_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    description TEXT,
    updated_by INT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(id)
);

-- Add foreign key for HOD in departments
ALTER TABLE departments ADD CONSTRAINT fk_hod FOREIGN KEY (hod_id) REFERENCES staff(id);

-- Insert default data
INSERT INTO academic_sessions (session_name, start_date, end_date, is_current)
VALUES ('2024/2025', '2024-09-01', '2025-08-31', TRUE);

INSERT INTO semesters (session_id, semester_name, start_date, end_date, is_current)
VALUES
(1, 'First Semester', '2024-09-01', '2025-01-31', TRUE),
(1, 'Second Semester', '2025-02-01', '2025-06-30', FALSE);

-- Default departments
INSERT INTO departments (name, code, faculty) VALUES
('Computer Science', 'CSC', 'Faculty of Physical Sciences'),
('Mathematics', 'MTH', 'Faculty of Physical Sciences'),
('Physics', 'PHY', 'Faculty of Physical Sciences'),
('Chemistry', 'CHE', 'Faculty of Physical Sciences'),
('Biology', 'BIO', 'Faculty of Life Sciences'),
('English', 'ENG', 'Faculty of Arts'),
('History', 'HIS', 'Faculty of Arts'),
('Economics', 'ECO', 'Faculty of Social Sciences'),
('Political Science', 'POL', 'Faculty of Social Sciences'),
('Accounting', 'ACC', 'Faculty of Management Sciences');

-- Default payment categories
INSERT INTO payment_categories (name, description, amount, applicable_levels) VALUES
('School Fees', 'Tuition and other academic fees', 150000.00, '[100, 200, 300, 400]'),
('Acceptance Fee', 'One-time acceptance fee for new students', 25000.00, '[100]'),
('Registration Fee', 'Annual registration fee', 5000.00, '[100, 200, 300, 400]'),
('Library Fee', 'Library usage and development fee', 3000.00, '[100, 200, 300, 400]'),
('Medical Fee', 'Health center and medical services fee', 2500.00, '[100, 200, 300, 400]'),
('ICT Fee', 'Information and Communication Technology fee', 7500.00, '[100, 200, 300, 400]'),
('Examination Fee', 'Examination and result processing fee', 4000.00, '[100, 200, 300, 400]');

-- Default admin user (password: admin123)
INSERT INTO users (email, password_hash, role) VALUES
('admin@university.edu.ng', 'admin123', 'admin');

INSERT INTO admins (user_id, first_name, last_name, phone) VALUES
(1, 'System', 'Administrator', '+234-800-000-0000');

-- Messages and notifications table
CREATE TABLE messages (
    id INT PRIMARY KEY AUTO_INCREMENT,
    subject VARCHAR(255) NOT NULL,
    content TEXT NOT NULL,
    sender_id INT NOT NULL,
    recipient_type ENUM('student', 'staff', 'admin') NOT NULL,
    recipient_id INT NOT NULL,
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_recipient (recipient_type, recipient_id),
    INDEX idx_sender (sender_id),
    INDEX idx_created_at (created_at)
);

-- System settings
INSERT INTO system_settings (setting_key, setting_value, description, updated_by) VALUES
('max_course_units', '24', 'Maximum course units a student can register per semester', 1),
('min_course_units', '15', 'Minimum course units a student must register per semester', 1),
('gpa_scale', '5.0', 'GPA calculation scale', 1),
('min_attendance_percentage', '75', 'Minimum attendance percentage required', 1),
('current_registration_open', '1', 'Whether course registration is currently open', 1);