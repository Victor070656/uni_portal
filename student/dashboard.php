<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    require_once '../config/config.php';
    require_once '../config/database.php';
    require_once '../includes/functions.php';

    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
        header("Location: ../auth/login.php");
        exit();
    }

    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

} catch (Exception $e) {
    error_log("Student dashboard initialization error: " . $e->getMessage());
    die("System temporarily unavailable. Please try again later.");
}

// Get student info
$student = null;
try {
    $stmt = $pdo->prepare("
        SELECT s.*, d.name as department_name, d.code as department_code,
               u.email, u.last_login
        FROM students s
        LEFT JOIN departments d ON s.department_id = d.id
        JOIN users u ON s.user_id = u.id
        WHERE s.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch();
} catch (Exception $e) {
    error_log("Student info query error: " . $e->getMessage());
    $student = ['first_name' => 'Student', 'last_name' => '', 'matric_number' => 'N/A'];
}

// Get current semester registrations
$registrations = [];
try {
    $stmt = $pdo->prepare("
        SELECT c.name, c.code, c.units, sr.status
        FROM student_registrations sr
        JOIN courses c ON sr.course_id = c.id
        WHERE sr.student_id = ?
        ORDER BY c.code
    ");
    if ($student && isset($student['id'])) {
        $stmt->execute([$student['id']]);
        $registrations = $stmt->fetchAll();
    }
} catch (Exception $e) {
    error_log("Student registrations query error: " . $e->getMessage());
    $registrations = [];
}

$total_units = 0;
if (!empty($registrations)) {
    $total_units = array_sum(array_column($registrations, 'units'));
}

// Get recent results
$stmt = $pdo->prepare("
    SELECT c.name, c.code, r.grade, r.grade_point, r.created_at
    FROM results r
    JOIN courses c ON r.course_id = c.id
    WHERE r.student_id = ?
    ORDER BY r.created_at DESC
    LIMIT 5
");
$stmt->execute([$student['id']]);
$recent_results = $stmt->fetchAll();

// Calculate CGPA
$stmt = $pdo->prepare("
    SELECT AVG(r.grade_point) as cgpa, COUNT(*) as total_courses
    FROM results r
    WHERE r.student_id = ? AND r.grade_point > 0
");
$stmt->execute([$student['id']]);
$cgpa_data = $stmt->fetch();
$cgpa = $cgpa_data['cgpa'] ?? 0;

// Get payment status
$stmt = $pdo->prepare("
    SELECT pc.name as category,
           COALESCE(SUM(p.amount_paid), 0) as paid,
           pc.amount as required
    FROM payment_categories pc
    LEFT JOIN payments p ON pc.id = p.payment_category_id AND p.student_id = ?
    WHERE JSON_CONTAINS(pc.applicable_levels, CAST(? AS JSON))
    GROUP BY pc.id, pc.name, pc.amount
");
$stmt->execute([$student['id'], $student['level']]);
$payment_status = $stmt->fetchAll();

// Calculate total fees
$total_required = array_sum(array_column($payment_status, 'required'));
$total_paid = array_sum(array_column($payment_status, 'paid'));
$payment_percentage = $total_required > 0 ? ($total_paid / $total_required) * 100 : 0;

// Get unread messages count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_type = 'student' AND recipient_id = ? AND is_read = FALSE");
$stmt->execute([$student['id']]);
$unread_messages = $stmt->fetchColumn();

// Get upcoming events/deadlines (mock data for now)
$upcoming_events = [
    ['title' => 'Course Registration Deadline', 'date' => '2024-01-15', 'type' => 'deadline'],
    ['title' => 'Mid-Semester Exams', 'date' => '2024-02-20', 'type' => 'exam'],
    ['title' => 'Payment Due Date', 'date' => '2024-01-30', 'type' => 'payment'],
];

// Get attendance data (mock for visualization)
$attendance_data = [
    'present' => 85,
    'absent' => 15
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Hub - Student Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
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

                            <a href="courses.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-book mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Courses
                            </a>

                            <a href="results.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-chart-line mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Results
                            </a>

                            <a href="payments.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-credit-card mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Finance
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

                            <a href="../logout.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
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
                                <input type="text" placeholder="Search courses, results..." class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-nigeria-green focus:border-nigeria-green sm:text-sm">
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
                                        <?php echo strtoupper(substr($student['first_name'], 0, 1)); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="hidden md:block">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                <div class="text-sm text-gray-500">Student</div>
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
                                <h1 class="text-xl font-semibold mb-2">Welcome back, <?php echo htmlspecialchars($student['first_name']); ?>!</h1>
                                <p class="text-blue-100 mb-4">Your academic journey continues with excellence</p>
                                <div class="flex items-center space-x-6 text-sm">
                                    <div class="flex items-center">
                                        <i class="fas fa-id-card mr-2"></i>
                                        <?php echo htmlspecialchars($student['matric_number']); ?>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-graduation-cap mr-2"></i>
                                        <?php echo htmlspecialchars($student['department_name']); ?>
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-layer-group mr-2"></i>
                                        <?php echo $student['level']; ?> Level
                                    </div>
                                </div>
                            </div>
                            <div class="absolute right-4 top-4 opacity-20">
                                <i class="fas fa-user-graduate text-6xl"></i>
                            </div>
                        </div>

                        <!-- Stats Cards -->
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                            <!-- Registered Courses Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Registered Courses</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo count($registered_courses); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-blue-600 font-medium">
                                                <?php echo $total_units; ?> Units
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-book text-blue-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- CGPA Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Current CGPA</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($cgpa, 2); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-green-600 font-medium">
                                                <?php echo $cgpa_data['total_courses']; ?> Courses
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-chart-line text-green-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Payment Status Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Payment Status</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($payment_percentage, 1); ?>%</p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-purple-600 font-medium">
                                                ₦<?php echo number_format($total_paid); ?> Paid
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-credit-card text-purple-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Attendance Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Attendance Rate</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo $attendance_data['present']; ?>%</p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-orange-600 font-medium">
                                                Good Standing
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
                            <!-- Academic Performance Chart -->
                            <div class="lg:col-span-2">
                                <div class="bg-white rounded-xl shadow-sm p-6">
                                    <div class="flex items-center justify-between mb-6">
                                        <h3 class="text-lg font-semibold text-gray-900">Academic Performance</h3>
                                        <select class="text-sm border border-gray-300 rounded-lg px-3 py-1">
                                            <option>This Semester</option>
                                            <option>Last Semester</option>
                                            <option>All Time</option>
                                        </select>
                                    </div>

                                    <div class="grid grid-cols-2 gap-6 mb-6">
                                        <div class="text-center">
                                            <div class="relative inline-flex items-center justify-center w-24 h-24">
                                                <canvas id="gradeChart" width="96" height="96"></canvas>
                                                <div class="absolute inset-0 flex items-center justify-center">
                                                    <span class="text-xl font-bold text-gray-900"><?php echo number_format($cgpa, 1); ?></span>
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
                                            <h4 class="text-lg font-semibold text-gray-900 mb-4">Recent Results</h4>
                                            <div class="space-y-3">
                                                <?php foreach (array_slice($recent_results, 0, 3) as $result): ?>
                                                <div class="flex items-center justify-between">
                                                    <span class="text-sm text-gray-600"><?php echo htmlspecialchars($result['code']); ?></span>
                                                    <div class="flex items-center space-x-2">
                                                        <span class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($result['grade']); ?></span>
                                                        <div class="w-16 h-2 bg-gray-200 rounded-full">
                                                            <div class="h-2 bg-green-500 rounded-full" style="width: <?php echo min(($result['grade_point'] ?? 0) * 20, 100); ?>%"></div>
                                                        </div>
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

                                <!-- Upcoming Events -->
                                <div class="border-t pt-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-3">Upcoming Events</h4>
                                    <div class="space-y-3">
                                        <?php foreach ($upcoming_events as $event): ?>
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1"><?php echo date('M j', strtotime($event['date'])); ?></div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($event['title']); ?></p>
                                                <p class="text-xs text-gray-500"><?php echo ucfirst($event['type']); ?></p>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Section -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
                            <!-- Registered Courses -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">Current Courses</h3>
                                    <a href="courses.php" class="text-sm text-nigeria-green hover:text-nigeria-green-dark font-medium">View all</a>
                                </div>

                                <div class="space-y-4">
                                    <?php foreach (array_slice($registered_courses, 0, 5) as $course): ?>
                                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                        <div>
                                            <p class="font-medium text-gray-900"><?php echo htmlspecialchars($course['code']); ?></p>
                                            <p class="text-sm text-gray-600"><?php echo htmlspecialchars($course['name']); ?></p>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-sm font-medium text-gray-900"><?php echo $course['units']; ?> Units</p>
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                                                <?php echo ucfirst($course['status'] ?? 'Active'); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>

                                    <?php if (empty($registered_courses)): ?>
                                    <p class="text-gray-500 text-center py-4">No courses registered yet</p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Quick Actions & Payment Status -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">Quick Actions</h3>
                                </div>

                                <div class="grid grid-cols-2 gap-4 mb-6">
                                    <a href="courses.php" class="p-4 bg-blue-50 rounded-lg text-center hover:bg-blue-100 transition-colors">
                                        <i class="fas fa-book text-blue-600 text-xl mb-2"></i>
                                        <p class="text-sm font-medium text-blue-900">Register Courses</p>
                                    </a>

                                    <a href="results.php" class="p-4 bg-green-50 rounded-lg text-center hover:bg-green-100 transition-colors">
                                        <i class="fas fa-chart-line text-green-600 text-xl mb-2"></i>
                                        <p class="text-sm font-medium text-green-900">View Results</p>
                                    </a>

                                    <a href="payments.php" class="p-4 bg-purple-50 rounded-lg text-center hover:bg-purple-100 transition-colors">
                                        <i class="fas fa-credit-card text-purple-600 text-xl mb-2"></i>
                                        <p class="text-sm font-medium text-purple-900">Make Payment</p>
                                    </a>

                                    <a href="profile.php" class="p-4 bg-orange-50 rounded-lg text-center hover:bg-orange-100 transition-colors">
                                        <i class="fas fa-user text-orange-600 text-xl mb-2"></i>
                                        <p class="text-sm font-medium text-orange-900">Edit Profile</p>
                                    </a>
                                </div>

                                <!-- Payment Status -->
                                <div class="border-t pt-4">
                                    <h4 class="text-sm font-semibold text-gray-900 mb-3">Payment Status</h4>
                                    <div class="space-y-3">
                                        <?php foreach (array_slice($payment_status, 0, 3) as $payment): ?>
                                        <div class="flex items-center justify-between">
                                            <span class="text-sm text-gray-600"><?php echo htmlspecialchars($payment['category']); ?></span>
                                            <div class="flex items-center space-x-2">
                                                <div class="w-16 h-2 bg-gray-200 rounded-full">
                                                    <div class="h-2 bg-purple-500 rounded-full" style="width: <?php echo $payment['required'] > 0 ? min(($payment['paid'] / $payment['required']) * 100, 100) : 0; ?>%"></div>
                                                </div>
                                                <span class="text-sm font-medium text-gray-900"><?php echo number_format($payment['required'] > 0 ? ($payment['paid'] / $payment['required']) * 100 : 0, 0); ?>%</span>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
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
        // Grade Performance Donut Chart
        const gradeCtx = document.getElementById('gradeChart').getContext('2d');
        new Chart(gradeCtx, {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: [<?php echo max($cgpa * 20, 1); ?>, <?php echo 100 - max($cgpa * 20, 1); ?>],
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