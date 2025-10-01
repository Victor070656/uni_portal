<?php

require_once '../config/database.php';
require_once '../config/config.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get staff ID from user_id
$staff_query = "SELECT id FROM staff WHERE user_id = ?";
$staff_stmt = $db->prepare($staff_query);
$staff_stmt->execute([$_SESSION['user_id']]);
$staff_result = $staff_stmt->fetch(PDO::FETCH_ASSOC);
$staff_id = $staff_result['id'] ?? null;

if (!$staff_id) {
    die("Staff record not found. Please contact the administrator.");
}

// Get current academic session and semester
$session_query = "SELECT * FROM academic_sessions WHERE is_current = 1 LIMIT 1";
$session_stmt = $db->prepare($session_query);
$session_stmt->execute();
$current_session = $session_stmt->fetch(PDO::FETCH_ASSOC);

// Get current semester
$semester_query = "SELECT * FROM semesters WHERE is_current = 1 LIMIT 1";
$semester_stmt = $db->prepare($semester_query);
$semester_stmt->execute();
$current_semester = $semester_stmt->fetch(PDO::FETCH_ASSOC);

// Get filter parameters
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$selected_level = isset($_GET['level']) ? $_GET['level'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get staff's assigned courses with detailed information
$courses_query = "SELECT c.id, c.course_code, c.course_title, c.units, c.level, c.is_elective,
                         d.name as department_name, d.id as department_id,
                         COUNT(DISTINCT cr.student_id) as enrolled_students,
                         COUNT(DISTINCT r.student_id) as graded_students,
                         ca.created_at as allocation_date,
                         CASE
                             WHEN COUNT(DISTINCT cr.student_id) = 0 THEN 'No Enrollments'
                             WHEN COUNT(DISTINCT r.student_id) = 0 THEN 'Not Started'
                             WHEN COUNT(DISTINCT r.student_id) = COUNT(DISTINCT cr.student_id) THEN 'Completed'
                             ELSE 'In Progress'
                         END as grading_status
                  FROM courses c
                  JOIN course_allocations ca ON c.id = ca.course_id
                  JOIN departments d ON c.department_id = d.id
                  LEFT JOIN course_registrations cr ON c.id = cr.course_id
                      AND cr.session_id = ? AND cr.status = 'approved'
                  LEFT JOIN results r ON c.id = r.course_id
                      AND r.session_id = ? AND r.semester_id = ?
                  WHERE ca.staff_id = ? AND ca.session_id = ?";

$params = [$current_session['id'], $current_session['id'], $current_semester['id'] ?? 1, $staff_id, $current_session['id']];

if ($selected_department) {
    $courses_query .= " AND c.department_id = ?";
    $params[] = $selected_department;
}

if ($selected_level) {
    $courses_query .= " AND c.level = ?";
    $params[] = $selected_level;
}

if ($search_query) {
    $courses_query .= " AND (c.course_code LIKE ? OR c.course_title LIKE ?)";
    $search_param = "%$search_query%";
    $params = array_merge($params, [$search_param, $search_param]);
}

$courses_query .= " GROUP BY c.id ORDER BY c.course_code";

$courses_stmt = $db->prepare($courses_query);
$courses_stmt->execute($params);
$courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get departments for filter
$dept_query = "SELECT DISTINCT d.id, d.name
               FROM departments d
               JOIN courses c ON d.id = c.department_id
               JOIN course_allocations ca ON c.id = ca.course_id
               WHERE ca.staff_id = ?";
$dept_stmt = $db->prepare($dept_query);
$dept_stmt->execute([$staff_id]);
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats_query = "SELECT
                    COUNT(DISTINCT c.id) as total_courses,
                    SUM(c.units) as total_credit_units,
                    COUNT(DISTINCT cr.student_id) as total_students,
                    COUNT(DISTINCT CASE WHEN r.id IS NOT NULL THEN cr.student_id END) as graded_students,
                    COUNT(DISTINCT c.department_id) as departments_count
                FROM courses c
                JOIN course_allocations ca ON c.id = ca.course_id
                LEFT JOIN course_registrations cr ON c.id = cr.course_id
                    AND cr.session_id = ? AND cr.status = 'approved'
                LEFT JOIN results r ON c.id = r.course_id
                    AND r.session_id = ? AND r.semester_id = ?
                WHERE ca.staff_id = ? AND ca.session_id = ?";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute([$current_session['id'], $current_session['id'], $current_semester['id'] ?? 1, $staff_id, $current_session['id']]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Calculate grading completion percentage
$grading_completion = $stats['total_students'] > 0 ? round(($stats['graded_students'] / $stats['total_students']) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Courses - Staff Portal</title>
    <script src="../assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-green-light': '#00A86B',
                        'nigeria-green-dark': '#006340'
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

                            <a href="profile.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-user mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Profile
                            </a>

                            <a href="my-courses.php" class="bg-nigeria-green text-white group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-book mr-3 text-sm"></i>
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
                                <input type="text" placeholder="Search courses..." class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-nigeria-green focus:border-nigeria-green sm:text-sm">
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
                                    <span class="text-sm font-medium text-white">S</span>
                                </div>
                            </div>
                            <div class="hidden md:block">
                                <div class="text-sm font-medium text-gray-900">Staff Member</div>
                                <div class="text-sm text-gray-500">Staff</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Dashboard Content -->
            <main class="flex-1 relative overflow-y-auto focus:outline-none">
                <div class="py-6">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 md:px-8">
            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex justify-between items-start">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">My Courses</h1>
                        <p class="text-gray-600">Manage your assigned courses and track grading progress</p>
                        <div class="mt-2 text-sm text-nigeria-green font-medium">
                            Academic Session: <?= htmlspecialchars($current_session['session_name']) ?>
                            (<?= $current_semester ? htmlspecialchars($current_semester['semester_name']) : 'Current Semester' ?>)
                        </div>
                    </div>
                    <div class="flex space-x-3">
                        <a href="upload-grades.php" class="px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                            <i class="fas fa-upload mr-2"></i>Upload Grades
                        </a>
                        <a href="student-list.php" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-users mr-2"></i>View Students
                        </a>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Courses</p>
                            <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_courses']) ?></p>
                        </div>
                        <div class="p-3 bg-blue-100 rounded-lg">
                            <i class="fas fa-book text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Credit Units</p>
                            <p class="text-2xl font-bold text-nigeria-green"><?= number_format($stats['total_credit_units']) ?></p>
                        </div>
                        <div class="p-3 bg-nigeria-green bg-opacity-10 rounded-lg">
                            <i class="fas fa-star text-nigeria-green text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Students</p>
                            <p class="text-2xl font-bold text-purple-600"><?= number_format($stats['total_students']) ?></p>
                        </div>
                        <div class="p-3 bg-purple-100 rounded-lg">
                            <i class="fas fa-users text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Graded Students</p>
                            <p class="text-2xl font-bold text-green-600"><?= number_format($stats['graded_students']) ?></p>
                        </div>
                        <div class="p-3 bg-green-100 rounded-lg">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Completion</p>
                            <p class="text-2xl font-bold text-orange-600"><?= $grading_completion ?>%</p>
                        </div>
                        <div class="p-3 bg-orange-100 rounded-lg">
                            <i class="fas fa-chart-pie text-orange-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-8">
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search Courses</label>
                            <div class="relative">
                                <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>"
                                       placeholder="Course code or name..."
                                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                            <select name="department" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['id'] ?>" <?= $selected_department == $dept['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Level</label>
                            <select name="level" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Levels</option>
                                <option value="100" <?= $selected_level == '100' ? 'selected' : '' ?>>100 Level</option>
                                <option value="200" <?= $selected_level == '200' ? 'selected' : '' ?>>200 Level</option>
                                <option value="300" <?= $selected_level == '300' ? 'selected' : '' ?>>300 Level</option>
                                <option value="400" <?= $selected_level == '400' ? 'selected' : '' ?>>400 Level</option>
                                <option value="500" <?= $selected_level == '500' ? 'selected' : '' ?>>500 Level</option>
                            </select>
                        </div>

                        <div class="flex items-end space-x-2">
                            <button type="submit" class="px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                <i class="fas fa-search mr-2"></i>Filter
                            </button>
                            <a href="my-courses.php" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                                <i class="fas fa-refresh mr-2"></i>Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Courses Grid -->
            <?php if (empty($courses)): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-12 text-center">
                    <i class="fas fa-book-open text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-900 mb-2">No Courses Assigned</h3>
                    <p class="text-gray-600">You don't have any courses assigned for this academic session.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
                    <?php foreach ($courses as $course): ?>
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 hover:shadow-md transition-shadow">
                            <div class="p-6">
                                <!-- Course Header -->
                                <div class="flex justify-between items-start mb-4">
                                    <div>
                                        <h3 class="text-lg font-semibold text-gray-900 mb-1">
                                            <?= htmlspecialchars($course['course_code']) ?>
                                        </h3>
                                        <p class="text-sm text-gray-600 font-medium">
                                            <?= htmlspecialchars($course['course_title']) ?>
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-nigeria-green bg-opacity-10 text-nigeria-green">
                                            <?= $course['units'] ?> Units
                                        </span>
                                    </div>
                                </div>

                                <!-- Course Details -->
                                <div class="space-y-3 mb-4">
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Department:</span>
                                        <span class="font-medium text-gray-900"><?= htmlspecialchars($course['department_name']) ?></span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Level:</span>
                                        <span class="font-medium text-gray-900"><?= $course['level'] ?>L</span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Type:</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                            <?= $course['is_elective'] ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800' ?>">
                                            <?= $course['is_elective'] ? 'Elective' : 'Core' ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Enrollment Stats -->
                                <div class="bg-gray-50 rounded-lg p-4 mb-4">
                                    <div class="grid grid-cols-2 gap-4 text-center">
                                        <div>
                                            <p class="text-2xl font-bold text-blue-600"><?= $course['enrolled_students'] ?></p>
                                            <p class="text-xs text-gray-600">Enrolled Students</p>
                                        </div>
                                        <div>
                                            <p class="text-2xl font-bold text-green-600"><?= $course['graded_students'] ?></p>
                                            <p class="text-xs text-gray-600">Graded Students</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Grading Status -->
                                <div class="flex justify-between items-center mb-4">
                                    <span class="text-sm text-gray-600">Grading Status:</span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                        <?php
                                        switch($course['grading_status']) {
                                            case 'Completed':
                                                echo 'bg-green-100 text-green-800';
                                                break;
                                            case 'In Progress':
                                                echo 'bg-yellow-100 text-yellow-800';
                                                break;
                                            case 'Not Started':
                                                echo 'bg-gray-100 text-gray-800';
                                                break;
                                            default:
                                                echo 'bg-red-100 text-red-800';
                                        }
                                        ?>">
                                        <?= $course['grading_status'] ?>
                                    </span>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex space-x-2">
                                    <a href="upload-grades.php?course_id=<?= $course['id'] ?>"
                                       class="flex-1 px-3 py-2 bg-nigeria-green text-white text-sm text-center rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                        <i class="fas fa-upload mr-1"></i>Grades
                                    </a>
                                    <a href="student-list.php?course=<?= $course['id'] ?>"
                                       class="flex-1 px-3 py-2 bg-blue-600 text-white text-sm text-center rounded-lg hover:bg-blue-700 transition-colors">
                                        <i class="fas fa-users mr-1"></i>Students
                                    </a>
                                    <button onclick="viewCourseDetails(<?= $course['id'] ?>)"
                                            class="px-3 py-2 bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700 transition-colors">
                                        <i class="fas fa-info"></i>
                                    </button>
                                </div>

                                <!-- Allocation Date -->
                                <div class="mt-4 pt-4 border-t border-gray-200">
                                    <p class="text-xs text-gray-500">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Assigned: <?= date('M j, Y', strtotime($course['allocation_date'])) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Course Details Modal -->
    <div id="courseDetailsModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-screen overflow-y-auto">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-gray-900">Course Details</h3>
                        <button onclick="closeModal('courseDetailsModal')" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                <div id="courseDetailsContent" class="p-6">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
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

    <script>
        function viewCourseDetails(courseId) {
            document.getElementById('courseDetailsModal').classList.remove('hidden');
            document.getElementById('courseDetailsContent').innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin text-nigeria-green text-2xl"></i><p class="mt-2">Loading...</p></div>';

            // Here you would fetch course details via AJAX
            // For now, we'll just show a placeholder
            setTimeout(() => {
                document.getElementById('courseDetailsContent').innerHTML = `
                    <div class="space-y-6">
                        <div>
                            <h4 class="font-semibold text-gray-900 mb-2">Course Information</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600 mb-2">Detailed course information would be loaded here via AJAX.</p>
                                <p class="text-sm text-gray-600">This would include course objectives, prerequisites, grading scheme, and assessment breakdown.</p>
                            </div>
                        </div>

                        <div>
                            <h4 class="font-semibold text-gray-900 mb-2">Recent Activity</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600">Recent grading activity and student interactions would be shown here.</p>
                            </div>
                        </div>

                        <div class="flex space-x-3">
                            <button onclick="window.location.href='upload-grades.php?course_id=${courseId}'"
                                    class="flex-1 px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                Upload Grades
                            </button>
                            <button onclick="window.location.href='student-list.php?course=${courseId}'"
                                    class="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                View Students
                            </button>
                        </div>
                    </div>
                `;
            }, 1000);
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(event) {
            const modal = document.getElementById('courseDetailsModal');
            if (event.target === modal) {
                closeModal('courseDetailsModal');
            }
        });
    </script>
</body>
</html>