<?php

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: ../auth/login.php");
    exit();
}

// Initialize database connection
$database = new Database();
$pdo = $database->getConnection();

$success_message = '';
$error_message = '';

// Get staff information
$staff_stmt = $pdo->prepare("
    SELECT s.*, u.email, d.name as department_name, d.code as department_code
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE s.user_id = ?
");
$staff_stmt->execute([$_SESSION['user_id']]);
$staff = $staff_stmt->fetch();

if (!$staff) {
    $error_message = "Staff record not found. Please contact the administrator.";
    // Don't exit - let the page load to show the error
}

// Handle form submissions
if ($_POST) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token";
    } else {
        $action = $_POST['action'];

        if ($action === 'update_profile') {
            try {
                $pdo->beginTransaction();

                // Update staff table (only fields that exist in database)
                $stmt = $pdo->prepare("UPDATE staff SET
                    first_name = ?, last_name = ?, phone = ?, address = ?,
                    qualification = ?
                    WHERE user_id = ?");

                $stmt->execute([
                    $_POST['first_name'],
                    $_POST['last_name'],
                    $_POST['phone'],
                    $_POST['address'],
                    $_POST['qualification'],
                    $_SESSION['user_id']
                ]);

                // Update email in users table
                $stmt = $pdo->prepare("UPDATE users SET email = ? WHERE id = ?");
                $stmt->execute([$_POST['email'], $_SESSION['user_id']]);

                $pdo->commit();
                $success_message = "Profile updated successfully!";

                // Refresh staff data
                $staff_stmt->execute([$_SESSION['user_id']]);
                $staff = $staff_stmt->fetch();

            } catch (Exception $e) {
                $pdo->rollBack();
                $error_message = "Error updating profile: " . $e->getMessage();
            }
        } elseif ($action === 'change_password') {
            try {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();

                if (!password_verify($_POST['current_password'], $user['password_hash'])) {
                    $error_message = "Current password is incorrect";
                } elseif ($_POST['new_password'] !== $_POST['confirm_password']) {
                    $error_message = "New passwords do not match";
                } elseif (strlen($_POST['new_password']) < 6) {
                    $error_message = "New password must be at least 6 characters long";
                } else {
                    // Update password
                    $new_password_hash = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$new_password_hash, $_SESSION['user_id']]);

                    $success_message = "Password changed successfully!";
                }
            } catch (Exception $e) {
                $error_message = "Error changing password: " . $e->getMessage();
            }
        }
    }
}

// Get staff statistics
$stats = [];

if ($staff && isset($staff['id'])) {
    // Courses taught
    $courses_taught = $pdo->prepare("SELECT COUNT(*) FROM course_allocations WHERE staff_id = ?");
    $courses_taught->execute([$staff['id']]);
    $stats['courses_taught'] = $courses_taught->fetchColumn();

    // Students under supervision
    $students_supervised = $pdo->prepare("
        SELECT COUNT(DISTINCT cr.student_id)
        FROM course_registrations cr
        JOIN course_allocations ca ON cr.course_id = ca.course_id
        WHERE ca.staff_id = ?
    ");
    $students_supervised->execute([$staff['id']]);
    $stats['students_supervised'] = $students_supervised->fetchColumn();

    // Results uploaded this semester
    $results_uploaded = $pdo->prepare("
        SELECT COUNT(*) FROM results r
        JOIN course_allocations ca ON r.course_id = ca.course_id
        WHERE ca.staff_id = ? AND YEAR(r.created_at) = YEAR(NOW())
    ");
    $results_uploaded->execute([$staff['id']]);
    $stats['results_uploaded'] = $results_uploaded->fetchColumn();

    // Average class attendance (for courses taught)
    $avg_attendance = $pdo->prepare("
        SELECT AVG(a.attendance_percentage) as avg_attendance
        FROM attendance a
        JOIN course_allocations ca ON a.course_id = ca.course_id
        WHERE ca.staff_id = ?
    ");
    $avg_attendance->execute([$staff['id']]);
    $avg_attendance_result = $avg_attendance->fetch();
    $stats['avg_attendance'] = round($avg_attendance_result['avg_attendance'] ?? 0, 1);

    // Recent courses
    $recent_courses = $pdo->prepare("
        SELECT c.course_title as name, c.course_code as code, c.units, d.name as department
        FROM courses c
        JOIN course_allocations ca ON c.id = ca.course_id
        JOIN departments d ON c.department_id = d.id
        WHERE ca.staff_id = ?
        ORDER BY ca.created_at DESC
        LIMIT 5
    ");
    $recent_courses->execute([$staff['id']]);
} else {
    // Set default values if no staff found
    $stats = ['courses_taught' => 0, 'students_supervised' => 0, 'results_uploaded' => 0, 'avg_attendance' => 0];
    $recent_courses = null;
}

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Staff Portal</title>
    <script src="../assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-green-dark': '#006d42',
                        'sidebar-bg': '#f8fafc',
                        'card-bg': '#ffffff',
                    }
                }
            }
        }
    </script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50">
    <div class="flex h-screen overflow-hidden">
        <!-- Mobile sidebar overlay -->
        <div id="sidebar-overlay" class="fixed inset-0 z-40 bg-gray-600 bg-opacity-75 transition-opacity md:hidden hidden"></div>

        <!-- Sidebar -->
        <div id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-sidebar-bg border-r border-gray-200 transform -translate-x-full transition-transform md:translate-x-0 md:static md:inset-0 md:flex md:flex-shrink-0">
            <div class="flex flex-col w-64">
                <div class="flex flex-col h-0 flex-1 bg-sidebar-bg border-r border-gray-200">
                    <!-- Logo -->
                    <div class="flex-1 flex flex-col pt-5 pb-4 overflow-y-auto">
                        <div class="flex items-center flex-shrink-0 px-4">
                            <div class="flex items-center">
                                <div class="w-8 h-8 bg-nigeria-green rounded-lg flex items-center justify-center">
                                    <i class="fas fa-graduation-cap text-white text-sm"></i>
                                </div>
                                <span class="ml-3 text-lg font-semibold text-gray-900">UniversityHub</span>
                            </div>
                        </div>

                        <!-- Navigation -->
                        <nav class="mt-8 flex-1 px-2 space-y-1">
                            <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide px-3 mb-3">MENU</div>

                            <a href="dashboard.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-th-large mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Dashboard
                            </a>

                            <a href="profile.php" class="bg-nigeria-green text-white group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-user mr-3 text-sm"></i>
                                Profile
                            </a>

                            <a href="my-courses.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-book mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Courses
                            </a>

                            <a href="student-list.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-user-graduate mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Students
                            </a>

                            <a href="upload-grades.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-chart-line mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Grades
                            </a>

                            <a href="attendance.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-calendar-check mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Attendance
                            </a>

                            <a href="messages.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-envelope mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Messages
                            </a>

                            <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide px-3 mb-3 mt-8">OTHER</div>

                            <a href="../auth/logout.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-sign-out-alt mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Log out
                            </a>
                        </nav>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex flex-col w-0 flex-1 overflow-hidden">
            <!-- Top Header -->
            <div class="relative z-10 flex-shrink-0 flex h-16 bg-white shadow-sm border-b border-gray-200">
                <div class="flex-1 px-4 flex justify-between items-center">
                    <!-- Mobile menu button -->
                    <button id="mobile-menu-button" class="p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-nigeria-green md:hidden">
                        <i class="fas fa-bars text-lg"></i>
                    </button>

                    <div class="flex-1 flex">
                        <div class="w-full flex md:ml-0">
                            <div class="relative w-full max-w-md">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fas fa-search text-gray-400"></i>
                                </div>
                                <input type="text" placeholder="Search students, courses..." class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-nigeria-green focus:border-nigeria-green sm:text-sm">
                            </div>
                        </div>
                    </div>

                    <div class="ml-4 flex items-center md:ml-6 space-x-4">
                        <button class="p-2 rounded-lg text-gray-400 hover:text-gray-500 hover:bg-gray-100 relative">
                            <i class="fas fa-bell text-lg"></i>
                        </button>

                        <div class="flex items-center space-x-3">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-nigeria-green rounded-full flex items-center justify-center">
                                    <span class="text-sm font-medium text-white">
                                        <?php echo $staff && isset($staff['first_name']) ? strtoupper(substr($staff['first_name'], 0, 1)) : 'S'; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="hidden md:block">
                                <div class="text-sm font-medium text-gray-900"><?php echo $staff ? htmlspecialchars(($staff['first_name'] ?? '') . ' ' . ($staff['last_name'] ?? '')) : 'Staff Member'; ?></div>
                                <div class="text-sm text-gray-500">Staff</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Profile Content -->
            <main class="flex-1 relative overflow-y-auto focus:outline-none">
                <div class="py-6">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 md:px-8">
                <?php if ($success_message): ?>
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                        <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <!-- Staff Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-book text-2xl text-blue-500"></i>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-500 truncate">Courses Taught</dt>
                                        <dd class="text-lg font-medium text-gray-900"><?php echo $stats['courses_taught']; ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-user-graduate text-2xl text-green-500"></i>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-500 truncate">Students Supervised</dt>
                                        <dd class="text-lg font-medium text-gray-900"><?php echo $stats['students_supervised']; ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-chart-line text-2xl text-purple-500"></i>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-500 truncate">Results Uploaded</dt>
                                        <dd class="text-lg font-medium text-gray-900"><?php echo $stats['results_uploaded']; ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="p-5">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-calendar-check text-2xl text-orange-500"></i>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-500 truncate">Avg. Attendance</dt>
                                        <dd class="text-lg font-medium text-gray-900"><?php echo $stats['avg_attendance']; ?>%</dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Profile Information -->
                    <div class="lg:col-span-2">
                        <div class="bg-white shadow-md rounded-lg">
                            <div class="px-6 py-4 bg-gray-50 border-b">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-user mr-2 text-nigeria-green"></i>Profile Information
                                </h3>
                            </div>
                            <div class="p-6">
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="action" value="update_profile">

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Staff ID</label>
                                            <input type="text" value="<?php echo htmlspecialchars($staff['staff_id']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-100" readonly>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                                            <input type="email" name="email" value="<?php echo htmlspecialchars($staff['email']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">First Name</label>
                                            <input type="text" name="first_name" value="<?php echo htmlspecialchars($staff['first_name']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Last Name</label>
                                            <input type="text" name="last_name" value="<?php echo htmlspecialchars($staff['last_name']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Phone</label>
                                            <input type="tel" name="phone" value="<?php echo htmlspecialchars($staff['phone']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Designation</label>
                                            <input type="text" name="designation" value="<?php echo htmlspecialchars($staff['designation'] ?? ''); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                                        </div>

                                        <div class="md:col-span-2">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Address</label>
                                            <textarea name="address" rows="3"
                                                      class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"><?php echo htmlspecialchars($staff['address']); ?></textarea>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Highest Qualification</label>
                                            <select name="qualification" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                                                <option value="">Select qualification</option>
                                                <option value="B.Sc" <?php echo $staff['qualification'] === 'B.Sc' ? 'selected' : ''; ?>>B.Sc</option>
                                                <option value="M.Sc" <?php echo $staff['qualification'] === 'M.Sc' ? 'selected' : ''; ?>>M.Sc</option>
                                                <option value="Ph.D" <?php echo $staff['qualification'] === 'Ph.D' ? 'selected' : ''; ?>>Ph.D</option>
                                                <option value="Professor" <?php echo $staff['qualification'] === 'Professor' ? 'selected' : ''; ?>>Professor</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                                            <input type="text" value="<?php echo htmlspecialchars($staff['department_name']); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-100" readonly>
                                        </div>

                                        <div class="md:col-span-2">
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Middle Name</label>
                                            <input type="text" name="middle_name" value="<?php echo htmlspecialchars($staff['middle_name'] ?? ''); ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"
                                                   placeholder="Optional">
                                        </div>
                                    </div>

                                    <div class="mt-6 flex justify-end">
                                        <button type="submit" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white font-bold py-2 px-6 rounded-lg">
                                            <i class="fas fa-save mr-2"></i>Update Profile
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Change Password -->
                        <div class="bg-white shadow-md rounded-lg mt-8">
                            <div class="px-6 py-4 bg-gray-50 border-b">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-lock mr-2 text-nigeria-green"></i>Change Password
                                </h3>
                            </div>
                            <div class="p-6">
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="action" value="change_password">

                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                                            <input type="password" name="current_password"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                                            <input type="password" name="new_password" minlength="6"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                                            <input type="password" name="confirm_password" minlength="6"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                        </div>
                                    </div>

                                    <div class="mt-6 flex justify-end">
                                        <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-6 rounded-lg">
                                            <i class="fas fa-key mr-2"></i>Change Password
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Courses -->
                    <div>
                        <div class="bg-white shadow-md rounded-lg">
                            <div class="px-6 py-4 bg-gray-50 border-b">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-book mr-2 text-nigeria-green"></i>Recent Courses
                                </h3>
                            </div>
                            <div class="p-6">
                                <?php
                                $courses = ($recent_courses !== null) ? $recent_courses->fetchAll() : [];
                                if (empty($courses)):
                                ?>
                                    <p class="text-gray-500 text-center py-4">No courses assigned yet</p>
                                <?php else: ?>
                                    <div class="space-y-4">
                                        <?php foreach ($courses as $course): ?>
                                            <div class="border-l-4 border-nigeria-green pl-4">
                                                <h4 class="font-semibold text-gray-900"><?php echo htmlspecialchars($course['name']); ?></h4>
                                                <p class="text-sm text-gray-600"><?php echo htmlspecialchars($course['code']); ?> • <?php echo $course['units']; ?> Units</p>
                                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($course['department']); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="mt-4 text-center">
                                        <a href="my-courses.php" class="text-nigeria-green hover:text-nigeria-green-dark text-sm font-medium">
                                            View All Courses →
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        // Password confirmation validation
        document.addEventListener('DOMContentLoaded', function() {
            const newPassword = document.querySelector('input[name="new_password"]');
            const confirmPassword = document.querySelector('input[name="confirm_password"]');

            function validatePassword() {
                if (newPassword.value !== confirmPassword.value) {
                    confirmPassword.setCustomValidity('Passwords do not match');
                } else {
                    confirmPassword.setCustomValidity('');
                }
            }

            newPassword.addEventListener('change', validatePassword);
            confirmPassword.addEventListener('keyup', validatePassword);
        });

        // Mobile sidebar toggle functionality
        const mobileMenuButton = document.getElementById('mobile-menu-button');
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebar-overlay');

        function toggleSidebar() {
            const isOpen = sidebar.classList.contains('translate-x-0');

            if (isOpen) {
                // Close sidebar
                sidebar.classList.remove('translate-x-0');
                sidebar.classList.add('-translate-x-full');
                sidebarOverlay.classList.add('hidden');
            } else {
                // Open sidebar
                sidebar.classList.remove('-translate-x-full');
                sidebar.classList.add('translate-x-0');
                sidebarOverlay.classList.remove('hidden');
            }
        }

        // Toggle sidebar when mobile menu button is clicked
        mobileMenuButton.addEventListener('click', toggleSidebar);

        // Close sidebar when overlay is clicked
        sidebarOverlay.addEventListener('click', toggleSidebar);

        // Close sidebar on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
                toggleSidebar();
            }
        });
    </script>
</body>
</html>