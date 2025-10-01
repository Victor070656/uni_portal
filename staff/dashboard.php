<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    require_once '../config/config.php';
    require_once '../config/database.php';
    require_once '../includes/functions.php';

    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
        header("Location: ../auth/login.php");
        exit();
    }

    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

} catch (Exception $e) {
    error_log("Staff dashboard initialization error: " . $e->getMessage());
    die("System temporarily unavailable. Please try again later.");
}

// Get staff info
$staff = null;
$courses_taught = 0;
$students_supervised = 0;

try {
    $stmt = $pdo->prepare("
        SELECT s.*, d.name as department_name, d.code as department_code,
               u.email, u.last_login
        FROM staff s
        LEFT JOIN departments d ON s.department_id = d.id
        JOIN users u ON s.user_id = u.id
        WHERE s.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $staff = $stmt->fetch();
} catch (Exception $e) {
    error_log("Staff info query error: " . $e->getMessage());
    $staff = ['first_name' => 'Staff', 'last_name' => '', 'staff_id' => 'N/A'];
}

// Get staff teaching statistics
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM course_allocations WHERE staff_id = ?");
        $stmt->execute([$staff['id']]);
        $courses_taught = $stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Courses taught query error: " . $e->getMessage());
        $courses_taught = 0;
    }

    // Get total students under supervision
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT cr.student_id)
            FROM course_registrations cr
            JOIN course_allocations ca ON cr.course_id = ca.course_id
            WHERE ca.staff_id = ?
        ");
        $stmt->execute([$staff['id']]);
        $students_supervised = $stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Students supervised query error: " . $e->getMessage());
        $students_supervised = 0;
    }
}

// Get results uploaded this semester
$results_uploaded = 0;
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM results r
            JOIN course_allocations ca ON r.course_id = ca.course_id
            WHERE ca.staff_id = ?
        ");
        $stmt->execute([$staff['id']]);
        $results_uploaded = $stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Results uploaded query error: " . $e->getMessage());
        $results_uploaded = 0;
    }
}

// Get average class attendance
$avg_attendance = 75; // Default value
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT AVG(a.attendance_percentage) as avg_attendance
            FROM attendance a
            JOIN course_allocations ca ON a.course_id = ca.course_id
            WHERE ca.staff_id = ?
        ");
        $stmt->execute([$staff['id']]);
        $result = $stmt->fetch();
        $avg_attendance = $result['avg_attendance'] ?? 75;
    } catch (Exception $e) {
        error_log("Average attendance query error: " . $e->getMessage());
        $avg_attendance = 75;
    }
}

// Get assigned courses
$assigned_courses = [];
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.course_title as name, c.course_code as code, c.units, d.name as department,
                   COUNT(cr.student_id) as enrolled_students
            FROM course_allocations ca
            JOIN courses c ON ca.course_id = c.id
            LEFT JOIN departments d ON c.department_id = d.id
            LEFT JOIN course_registrations cr ON c.id = cr.course_id AND cr.status = 'approved'
            WHERE ca.staff_id = ?
            GROUP BY c.id, c.course_title, c.course_code, c.units, d.name
            ORDER BY c.course_code
        ");
        $stmt->execute([$staff['id']]);
        $assigned_courses = $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Assigned courses query error: " . $e->getMessage());
        $assigned_courses = [];
    }
}

// Get recent grade uploads
$recent_grades = [];
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.course_title as name, c.course_code as code, r.grade,
                   CONCAT(s.first_name, ' ', s.last_name) as student_name,
                   s.matric_number
            FROM results r
            JOIN courses c ON r.course_id = c.id
            JOIN students s ON r.student_id = s.id
            JOIN course_allocations ca ON c.id = ca.course_id
            WHERE ca.staff_id = ?
            ORDER BY r.id DESC
            LIMIT 10
        ");
        $stmt->execute([$staff['id']]);
        $recent_grades = $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Recent grades query error: " . $e->getMessage());
        $recent_grades = [];
    }
}

// Get unread messages count
$unread_messages = 0;
if ($staff && isset($staff['id'])) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_type = 'staff' AND recipient_id = ? AND is_read = FALSE");
        $stmt->execute([$staff['id']]);
        $unread_messages = $stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Unread messages query error: " . $e->getMessage());
        $unread_messages = 0;
    }
}

// Mock data for charts and activities
$teaching_activity = [
    'jan' => 120, 'feb' => 140, 'mar' => 160, 'apr' => 150,
    'may' => 180, 'jun' => 170, 'jul' => 190, 'aug' => 185,
    'sep' => 195, 'oct' => 200, 'nov' => 210, 'dec' => 220
];

// Calculate performance percentage
$performance_percentage = min(($courses_taught * 20) + ($results_uploaded * 15) + ($avg_attendance * 0.5), 100);

// Upcoming tasks/deadlines
$upcoming_tasks = [
    ['title' => 'Grade Midterm Exams', 'date' => '2024-01-15', 'priority' => 'high'],
    ['title' => 'Submit Course Reports', 'date' => '2024-01-20', 'priority' => 'medium'],
    ['title' => 'Faculty Meeting', 'date' => '2024-01-25', 'priority' => 'low'],
    ['title' => 'Update Attendance Records', 'date' => '2024-01-18', 'priority' => 'medium'],
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Hub - Staff Dashboard</title>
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

                            <a href="dashboard.php" class="bg-nigeria-green text-white group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-th-large mr-3 text-sm"></i>
                                Dashboard
                            </a>

                            <a href="profile.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-user mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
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
                                <?php if ($unread_messages > 0): ?>
                                    <span class="ml-auto bg-red-100 text-red-800 text-xs font-medium px-2 py-1 rounded-full"><?php echo $unread_messages; ?></span>
                                <?php endif; ?>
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
                            <?php if ($unread_messages > 0): ?>
                                <span class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center"><?php echo min($unread_messages, 9); ?></span>
                            <?php endif; ?>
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

            <!-- Main Dashboard Content -->
            <main class="flex-1 relative overflow-y-auto focus:outline-none">
                <div class="py-6">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 md:px-8">
                        <!-- Hero Banner -->
                        <div class="bg-gradient-to-r from-cyan-400 to-blue-500 rounded-2xl p-6 mb-8 text-white relative overflow-hidden">
                            <div class="relative z-10">
                                <h1 class="text-xl font-semibold mb-2">Your teaching excellence is inspiring</h1>
                                <p class="text-blue-100 mb-4">great performance with <?php echo number_format($performance_percentage, 1); ?>% efficiency this semester</p>
                                <div class="flex items-center space-x-6 text-sm">
                                    <div class="flex items-center">
                                        <i class="fas fa-id-badge mr-2"></i>
                                        <?php echo $staff && isset($staff['staff_id']) ? htmlspecialchars($staff['staff_id']) : 'N/A'; ?>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-building mr-2"></i>
                                        <?php echo $staff && isset($staff['department_name']) ? htmlspecialchars($staff['department_name']) : 'N/A'; ?>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-graduation-cap mr-2"></i>
                                        <?php echo $staff && isset($staff['qualification']) ? htmlspecialchars($staff['qualification']) : 'Faculty'; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="absolute right-4 top-4 opacity-20">
                                <i class="fas fa-chalkboard-teacher text-6xl"></i>
                            </div>
                        </div>

                        <!-- Stats Cards -->
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                            <!-- Courses Taught Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Courses Taught</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo $courses_taught; ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-blue-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i>Active
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-book text-blue-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Students Supervised Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Students Supervised</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo $students_supervised; ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-green-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i>Active
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-user-graduate text-green-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Results Uploaded Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Results Uploaded</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo $results_uploaded; ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-purple-600 font-medium">
                                                This Semester
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-chart-line text-purple-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Class Attendance Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Avg Class Attendance</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($avg_attendance, 1); ?>%</p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-orange-600 font-medium">
                                                <?php echo $avg_attendance >= 75 ? 'Excellent' : 'Good'; ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-calendar-check text-orange-600"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                            <!-- Teaching Performance Chart -->
                            <div class="lg:col-span-2">
                                <div class="bg-white rounded-xl shadow-sm p-6">
                                    <div class="flex items-center justify-between mb-6">
                                        <h3 class="text-lg font-semibold text-gray-900">Teaching Performance</h3>
                                        <select class="text-sm border border-gray-300 rounded-lg px-3 py-1">
                                            <option>This Year</option>
                                            <option>Last Year</option>
                                            <option>All Time</option>
                                        </select>
                                    </div>

                                    <div class="grid grid-cols-2 gap-6 mb-6">
                                        <div class="text-center">
                                            <div class="relative inline-flex items-center justify-center w-24 h-24">
                                                <canvas id="performanceChart" width="96" height="96"></canvas>
                                                <div class="absolute inset-0 flex items-center justify-center">
                                                    <span class="text-xl font-bold text-gray-900"><?php echo number_format($performance_percentage, 0); ?>%</span>
                                                </div>
                                            </div>
                                            <div class="mt-2 flex items-center justify-center space-x-4 text-sm">
                                                <div class="flex items-center">
                                                    <div class="w-3 h-3 bg-green-500 rounded-full mr-2"></div>
                                                    <span class="text-gray-600">Excellent</span>
                                                </div>
                                                <div class="flex items-center">
                                                    <div class="w-3 h-3 bg-yellow-400 rounded-full mr-2"></div>
                                                    <span class="text-gray-600">Good</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <h4 class="text-lg font-semibold text-gray-900 mb-4">Course Overview</h4>
                                            <div class="space-y-3">
                                                <?php foreach (array_slice($assigned_courses, 0, 3) as $course): ?>
                                                <div class="flex items-center justify-between">
                                                    <span class="text-sm text-gray-600"><?php echo htmlspecialchars($course['code']); ?></span>
                                                    <div class="flex items-center space-x-2">
                                                        <div class="w-16 h-2 bg-gray-200 rounded-full">
                                                            <div class="h-2 bg-green-500 rounded-full" style="width: <?php echo min(($course['enrolled_students'] ?? 0) * 2, 100); ?>%"></div>
                                                        </div>
                                                        <span class="text-sm font-medium text-gray-900"><?php echo $course['enrolled_students'] ?? 0; ?> students</span>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Academic Calendar -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">December 2024</h3>
                                    <div class="flex items-center space-x-2">
                                        <button class="p-1 hover:bg-gray-100 rounded">
                                            <i class="fas fa-chevron-left text-gray-400"></i>
                                        </button>
                                        <button class="p-1 hover:bg-gray-100 rounded">
                                            <i class="fas fa-chevron-right text-gray-400"></i>
                                        </button>
                                    </div>
                                </div>

                                <!-- Calendar Grid -->
                                <div class="grid grid-cols-7 gap-1 mb-4 text-center">
                                    <div class="text-xs font-medium text-gray-500 py-2">Sun</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Mon</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Tue</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Wed</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Thu</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Fri</div>
                                    <div class="text-xs font-medium text-gray-500 py-2">Sat</div>

                                    <!-- Calendar dates -->
                                    <?php
                                    $today = date('j');
                                    for ($i = 1; $i <= 31; $i++):
                                        $isToday = $i == $today;
                                        $class = $isToday ? 'bg-nigeria-green text-white' : 'hover:bg-gray-100';
                                    ?>
                                    <div class="w-8 h-8 flex items-center justify-center text-sm rounded-lg <?php echo $class; ?> cursor-pointer">
                                        <?php echo $i; ?>
                                    </div>
                                    <?php endfor; ?>
                                </div>

                                <!-- Agenda -->
                                <div class="border-t pt-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-3">Agenda</h4>
                                    <div class="space-y-3">
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1">8:00 AM - 9:00 AM</div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">CS101 Lecture</p>
                                                <p class="text-xs text-gray-500">Hall A</p>
                                            </div>
                                        </div>
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1">10:00 AM - 11:30 AM</div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">Grade Submissions</p>
                                                <p class="text-xs text-gray-500">Office</p>
                                            </div>
                                        </div>
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1">2:30 PM - 4:00 PM</div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">Student Consultation</p>
                                                <p class="text-xs text-gray-500">Office Hours</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Section -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
                            <!-- Teaching Activity Chart -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">Teaching Activity</h3>
                                    <select class="text-sm border border-gray-300 rounded-lg px-3 py-1">
                                        <option>Monthly</option>
                                        <option>Weekly</option>
                                        <option>Daily</option>
                                    </select>
                                </div>

                                <div class="h-64">
                                    <canvas id="activityChart"></canvas>
                                </div>
                            </div>

                            <!-- Tasks & Recent Activities -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">Tasks</h3>
                                    <button class="text-sm text-nigeria-green hover:text-nigeria-green-dark font-medium">Add new</button>
                                </div>

                                <div class="space-y-4 mb-6">
                                    <?php foreach ($upcoming_tasks as $task): ?>
                                    <div class="flex items-start space-x-3">
                                        <input type="checkbox" class="mt-1 rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($task['title']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo date('M j, Y', strtotime($task['date'])); ?></p>
                                        </div>
                                        <span class="text-xs px-2 py-1 rounded-full
                                            <?php echo $task['priority'] === 'high' ? 'bg-red-100 text-red-800' :
                                                     ($task['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800'); ?>">
                                            <?php echo ucfirst($task['priority']); ?>
                                        </span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Recent Grade Uploads -->
                                <div class="border-t pt-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-3">Recent Grade Uploads</h4>
                                    <div class="space-y-3">
                                        <?php foreach (array_slice($recent_grades, 0, 3) as $grade): ?>
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($grade['student_name']); ?></p>
                                                <p class="text-xs text-gray-500"><?php echo htmlspecialchars($grade['code']); ?></p>
                                            </div>
                                            <div class="text-right">
                                                <span class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($grade['grade']); ?></span>
                                                <p class="text-xs text-gray-500">Recent</p>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-8">
                            <a href="my-courses.php" class="p-4 bg-blue-50 rounded-lg text-center hover:bg-blue-100 transition-colors">
                                <i class="fas fa-book text-blue-600 text-xl mb-2"></i>
                                <p class="text-sm font-medium text-blue-900">My Courses</p>
                            </a>

                            <a href="upload-grades.php" class="p-4 bg-green-50 rounded-lg text-center hover:bg-green-100 transition-colors">
                                <i class="fas fa-chart-line text-green-600 text-xl mb-2"></i>
                                <p class="text-sm font-medium text-green-900">Upload Grades</p>
                            </a>

                            <a href="attendance.php" class="p-4 bg-purple-50 rounded-lg text-center hover:bg-purple-100 transition-colors">
                                <i class="fas fa-calendar-check text-purple-600 text-xl mb-2"></i>
                                <p class="text-sm font-medium text-purple-900">Take Attendance</p>
                            </a>

                            <a href="student-list.php" class="p-4 bg-orange-50 rounded-lg text-center hover:bg-orange-100 transition-colors">
                                <i class="fas fa-user-graduate text-orange-600 text-xl mb-2"></i>
                                <p class="text-sm font-medium text-orange-900">View Students</p>
                            </a>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        // Performance Donut Chart
        const performanceCtx = document.getElementById('performanceChart').getContext('2d');
        new Chart(performanceCtx, {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: [<?php echo $performance_percentage; ?>, <?php echo 100 - $performance_percentage; ?>],
                    backgroundColor: ['#10B981', '#FCD34D'],
                    borderWidth: 0,
                    cutout: '70%'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });

        // Teaching Activity Chart
        const activityCtx = document.getElementById('activityChart').getContext('2d');
        new Chart(activityCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Teaching Hours',
                    data: [<?php echo implode(',', $teaching_activity); ?>],
                    borderColor: '#FCD34D',
                    backgroundColor: 'rgba(252, 211, 77, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#FCD34D',
                    pointBorderColor: '#FCD34D',
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        }
                    },
                    y: {
                        grid: {
                            color: '#F3F4F6'
                        },
                        ticks: {
                            stepSize: 40
                        }
                    }
                }
            }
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