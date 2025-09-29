# Nigerian University Portal

A comprehensive web-based university management system built with PHP, MySQL, and TailwindCSS featuring role-based dashboards for students, staff, and administrators.

## 🌟 Features

### 🔐 Authentication & Security
- Secure login system with role-based access control (Student, Staff, Admin)
- Plain text password storage (for development/testing purposes)
- CSRF protection for all forms
- Session management with automatic timeouts

### 👨‍🎓 Student Module
- **Dashboard**: Overview of courses, GPA, and payment status
- **Course Registration**: Select and register for courses with unit validation
- **Results Checking**: View semester results, GPA, and CGPA calculations
- **Payment Tracking**: Monitor fee payments and outstanding balances
- **Profile Management**: Update personal information and view academic records

### 👨‍🏫 Staff Module
- **Dashboard**: Overview of assigned courses and students
- **Grade Upload**: Upload CA and exam scores for students
- **Course Management**: View enrolled students and course allocations
- **Attendance Tracking**: Monitor student attendance (framework provided)
- **Student Advisory**: Access to student information for guidance

### 👨‍💼 Admin Module
- **System Dashboard**: Comprehensive overview with statistics
- **User Management**: Manage students and staff accounts
- **Course Approvals**: Approve/decline student course registrations
- **Payment Management**: Verify payments and manage fee structures
- **Reports Generation**: Generate academic and financial reports

### 🎨 Design Features
- **Responsive Design**: Mobile-friendly interface using TailwindCSS
- **Nigerian Theme**: Green and white color scheme reflecting national colors
- **Modern UI**: Clean, professional interface with intuitive navigation
- **Print Support**: Print-friendly result sheets and transcripts

## 🛠️ Technology Stack

- **Backend**: PHP 7.4+ with PDO for database operations
- **Database**: MySQL 5.7+ with comprehensive relational schema
- **Frontend**: HTML5, TailwindCSS, Vanilla JavaScript
- **Security**: CSRF tokens, password hashing, input sanitization
- **Architecture**: MVC-inspired structure with separation of concerns

## 📁 Project Structure

```
school/
├── admin/                  # Admin dashboard and functionality
│   └── dashboard.php
├── staff/                  # Staff dashboard and functionality
│   └── dashboard.php
├── student/                # Student dashboard and functionality
│   ├── dashboard.php
│   ├── course-registration.php
│   ├── results.php
│   └── payments.php
├── auth/                   # Authentication system
│   ├── login.php
│   ├── logout.php
│   └── unauthorized.php
├── config/                 # Configuration files
│   ├── database.php
│   └── config.php
├── includes/               # Shared components
│   ├── functions.php
│   ├── header.php
│   └── footer.php
├── sql/                    # Database schema and seeds
│   └── schema.sql
├── assets/                 # Static assets (CSS, JS, images)
└── index.php              # Landing page
```

## 🚀 Installation

### Prerequisites
- XAMPP/WAMP/MAMP or any PHP development environment
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Web browser (Chrome, Firefox, Safari, Edge)

### Step 1: Setup Environment
1. Install XAMPP from [https://www.apachefriends.org/](https://www.apachefriends.org/)
2. Start Apache and MySQL services
3. Clone or download this project to `htdocs/school/`

### Step 2: Database Setup
1. Open phpMyAdmin at `http://localhost/phpmyadmin`
2. Create a new database named `university_portal`
3. Import the database schema:
   ```sql
   -- Run the contents of sql/schema.sql
   ```
4. The schema includes sample data and a default admin user

### Step 3: Configuration
1. Update database credentials in `config/database.php` if needed:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   define('DB_NAME', 'university_portal');
   ```

2. Update site URL in `config/config.php` if needed:
   ```php
   define('SITE_URL', 'http://localhost/school');
   ```

### Step 4: Create Directories
```bash
mkdir -p uploads/{documents,profiles}
chmod 755 uploads/
```

### Step 5: Access the System
1. Visit `http://localhost/school`
2. Use the default admin credentials:
   - Email: `admin@university.edu.ng`
   - Password: `admin123`

## 👥 Default Users

### Admin User
- **Email**: admin@university.edu.ng
- **Password**: admin123
- **Role**: System Administrator

*Note: Passwords are stored in plain text for development purposes*

## 🗄️ Database Schema

### Core Tables
- `users` - Authentication and user roles
- `students` - Student information and academic data
- `staff` - Teaching staff information
- `admins` - Administrative user data
- `departments` - University departments and faculties

### Academic Tables
- `academic_sessions` - Academic years (e.g., 2024/2025)
- `semesters` - Semester information within sessions
- `courses` - Course catalog with units and prerequisites
- `course_registrations` - Student course enrollments
- `results` - Student grades and academic results

### System Tables
- `payment_categories` - Fee types (tuition, library, etc.)
- `student_payments` - Payment tracking and verification
- `course_allocations` - Staff-course assignments
- `attendance` - Student attendance records
- `system_settings` - Configurable system parameters

## 🔧 Key Features Implementation

### GPA Calculation
```php
function calculateGPA($results) {
    $totalPoints = 0;
    $totalUnits = 0;

    foreach ($results as $result) {
        $gradePoints = getGradePoint($result['grade']);
        $totalPoints += $gradePoints * $result['course_units'];
        $totalUnits += $result['course_units'];
    }

    return $totalUnits > 0 ? round($totalPoints / $totalUnits, 2) : 0;
}
```

### Course Registration Validation
- Minimum and maximum unit limits
- Prerequisites checking
- Department and level restrictions
- Registration period enforcement
- Duplicate registration prevention

### Payment Tracking
- Multiple payment categories
- Partial payment support
- Payment verification workflow
- Automated balance calculations
- Overdue payment tracking

## 🛡️ Security Features

1. **Password Security**: Plain text password storage (for development/testing only)
2. **CSRF Protection**: All forms include CSRF tokens
3. **Input Sanitization**: All user inputs are sanitized and validated
4. **SQL Injection Prevention**: Using prepared statements with PDO
5. **Session Security**: Secure session handling with role verification
6. **File Upload Security**: Restricted file types and secure upload handling

## 📱 Responsive Design

The system is fully responsive and mobile-friendly:
- Adaptive grid layouts using TailwindCSS
- Mobile-optimized navigation
- Touch-friendly interface elements
- Scalable typography and spacing
- Cross-browser compatibility

## 🎓 Academic Features

### Grading System
- **A**: 70-100 (5.0 points) - Excellent
- **B**: 60-69 (4.0 points) - Very Good
- **C**: 50-59 (3.0 points) - Good
- **D**: 45-49 (2.0 points) - Fair
- **E**: 40-44 (1.0 points) - Pass
- **F**: 0-39 (0.0 points) - Fail

### Course Registration Rules
- Minimum 15 units per semester
- Maximum 24 units per semester
- Prerequisites must be satisfied
- Department approval required
- Payment verification before registration

## 🔄 System Workflow

### Student Journey
1. **Login** → Student Dashboard
2. **Course Registration** → Select courses within unit limits
3. **Payment** → Pay fees and get verification
4. **Classes** → Attend lectures and submit assignments
5. **Results** → View grades and calculate GPA

### Staff Journey
1. **Login** → Staff Dashboard
2. **Course Allocation** → View assigned courses
3. **Student Management** → Access student lists
4. **Grade Upload** → Enter CA and exam scores
5. **Reports** → Generate class performance reports

### Admin Journey
1. **Login** → Admin Dashboard
2. **User Management** → Add/manage students and staff
3. **Course Approval** → Approve student registrations
4. **Payment Verification** → Verify fee payments
5. **System Reports** → Generate comprehensive reports

## 📊 Reporting Features

### Student Reports
- Individual transcripts
- Semester result sheets
- Payment history
- Course registration summary

### Administrative Reports
- Department enrollment statistics
- Payment status overview
- Academic performance analytics
- Staff course allocation summary

## 🔧 Customization

### Adding New Payment Categories
```sql
INSERT INTO payment_categories (name, description, amount, applicable_levels)
VALUES ('New Fee', 'Description', 5000.00, '[100,200,300,400]');
```

### Configuring System Settings
```sql
UPDATE system_settings
SET setting_value = '20'
WHERE setting_key = 'max_course_units';
```

### Adding New Departments
```sql
INSERT INTO departments (name, code, faculty)
VALUES ('New Department', 'NEW', 'Faculty Name');
```

## 🐛 Troubleshooting

### Common Issues

1. **Database Connection Error**
   - Check MySQL service is running
   - Verify database credentials in `config/database.php`
   - Ensure database `university_portal` exists

2. **Login Issues**
   - Verify user exists in database
   - Check password hash in users table
   - Clear browser cache and cookies

3. **File Upload Errors**
   - Check `uploads/` directory permissions
   - Verify PHP `upload_max_filesize` setting
   - Ensure adequate disk space

4. **Session Issues**
   - Check PHP session configuration
   - Verify session directory permissions
   - Clear browser sessions

## 📈 Future Enhancements

- **Mobile App**: React Native or Flutter mobile application
- **API Integration**: RESTful API for third-party integrations
- **Advanced Reporting**: Charts and analytics dashboard
- **Email Notifications**: Automated email alerts for important events
- **Document Management**: Digital document upload and verification
- **Online Examinations**: CBT (Computer-Based Testing) module
- **Timetable Management**: Automated class scheduling system
- **Library Management**: Book catalog and borrowing system

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

## 📄 License

This project is licensed under the MIT License - see the LICENSE file for details.

## 👨‍💻 Support

For support and inquiries:
- **Email**: support@university.edu.ng
- **Documentation**: This README file
- **Issues**: Create an issue in the repository

## 🙏 Acknowledgments

- **TailwindCSS** for the amazing utility-first CSS framework
- **PHP Community** for excellent documentation and resources
- **Nigerian Universities** for inspiration and requirements gathering
- **Open Source Community** for tools and libraries used

---

**Built with ❤️ for Nigerian Universities**

*Last Updated: December 2024*