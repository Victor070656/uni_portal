-- Script to convert hashed passwords to plain text
-- Run this after importing the main schema if you have existing users with hashed passwords

USE university_portal;

-- Update admin password to plain text
UPDATE users SET password_hash = 'admin123' WHERE email = 'admin@university.edu.ng';

-- Add some sample users with plain text passwords for testing

-- Sample student user
INSERT IGNORE INTO users (email, password_hash, role) VALUES
('student@university.edu.ng', 'student123', 'student');

-- Sample staff user
INSERT IGNORE INTO users (email, password_hash, role) VALUES
('staff@university.edu.ng', 'staff123', 'staff');

-- Note: You can add the corresponding records to students/staff tables manually
-- or through the admin interface after logging in