<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    require_once '../config/config.php';
    require_once '../config/database.php';
    require_once '../includes/functions.php';

    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
        header("Location: ../auth/login.php");
        exit();
    }

    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

} catch (Exception $e) {
    error_log("Dashboard initialization error: " . $e->getMessage());
    die("System temporarily unavailable. Please try again later.");
}

// Initialize stats array
$stats = [
    'total_students' => 0,
    'active_students' => 0,
    'total_staff' => 0,
    'total_revenue' => 0
];

try {
    // Total students
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students");
    $stmt->execute();
    $stats['total_students'] = $stmt->fetchColumn();

    // Active students (fallback to total if no registrations table)
    try {
        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT student_id) FROM student_registrations");
        $stmt->execute();
        $stats['active_students'] = $stmt->fetchColumn();
    } catch (Exception $e) {
        $stats['active_students'] = $stats['total_students'];
    }

    // Total staff
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff");
    $stmt->execute();
    $stats['total_staff'] = $stmt->fetchColumn();

    // Total revenue (with fallback)
    try {
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM payments WHERE YEAR(created_at) = YEAR(NOW())");
        $stmt->execute();
        $stats['total_revenue'] = $stmt->fetchColumn();
    } catch (Exception $e) {
        $stats['total_revenue'] = 0;
    }

} catch (Exception $e) {
    // If any query fails, use default values
    error_log("Dashboard query error: " . $e->getMessage());
}

// Set default values for growth calculations
$student_growth = 5.2; // Mock data
$revenue_growth = 12.3; // Mock data

// Department performance (with error handling)
$department_performance = [];
try {
    $stmt = $pdo->prepare("
        SELECT d.name, d.code, COUNT(s.id) as student_count,
               0 as avg_gpa
        FROM departments d
        LEFT JOIN students s ON d.id = s.department_id
        GROUP BY d.id, d.name, d.code
        ORDER BY student_count DESC
        LIMIT 6
    ");
    $stmt->execute();
    $department_performance = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Department performance query error: " . $e->getMessage());
    $department_performance = [];
}

// Recent activities (with error handling)
$recent_activities = [];
try {
    $stmt = $pdo->prepare("
        SELECT 'payment' as type, CONCAT(s.first_name, ' ', s.last_name) as name,
               0 as amount, NOW() as created_at, 'Payment Received' as activity
        FROM students s
        LIMIT 5
    ");
    $stmt->execute();
    $recent_activities = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Recent activities query error: " . $e->getMessage());
    $recent_activities = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Hub - Admin Dashboard</title>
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

                            <a href="students.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-user-graduate mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Students
                            </a>

                            <a href="staff.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-chalkboard-teacher mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Teachers
                            </a>

                            <a href="departments.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-building mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Departments
                            </a>

                            <a href="courses.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-book mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Courses
                            </a>

                            <a href="payments.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-credit-card mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Finance
                            </a>

                            <a href="reports.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-chart-bar mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Reports
                            </a>

                            <a href="messages.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-envelope mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Message
                            </a>

                            <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide px-3 mb-3 mt-8">OTHER</div>

                            <a href="settings.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-cog mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                Setting
                            </a>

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
                                <input type="text" placeholder="Search" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-nigeria-green focus:border-nigeria-green sm:text-sm">
                            </div>
                        </div>
                    </div>

                    <div class="ml-4 flex items-center md:ml-6 space-x-4">
                        <button class="p-2 rounded-lg text-gray-400 hover:text-gray-500 hover:bg-gray-100">
                            <i class="fas fa-bell text-lg"></i>
                        </button>

                        <div class="flex items-center space-x-3">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-nigeria-green rounded-full flex items-center justify-center">
                                    <span class="text-sm font-medium text-white">
                                        <?php echo strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1)); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="hidden md:block">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?></div>
                                <div class="text-sm text-gray-500">Admin</div>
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
                                <h1 class="text-xl font-semibold mb-2">Your university performance is increasing</h1>
                                <p class="text-blue-100 mb-4">great about <?php echo number_format($student_growth, 1); ?>% than last semester</p>
                                <div class="flex items-center space-x-6 text-sm">
                                    <div class="flex items-center">
                                        <i class="fas fa-envelope mr-2"></i>
                                        admin@university.edu.ng
                                    </div>
                                    <div class="flex items-center">
                                        <i class="fas fa-phone mr-2"></i>
                                        +234 XXX XXX XXXX
                                    </div>
                                </div>
                            </div>
                            <div class="absolute right-4 top-4 opacity-20">
                                <i class="fas fa-graduation-cap text-6xl"></i>
                            </div>
                        </div>

                        <!-- Stats Cards -->
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                            <!-- Total Classes Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Total Classes</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total_staff']); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-orange-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i>5.3%
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-chalkboard text-orange-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Students Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Total Students</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['active_students']); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-green-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i><?php echo number_format(abs($student_growth), 1); ?>%
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-user-graduate text-green-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Teachers Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Total Teachers</p>
                                        <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total_staff']); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-blue-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i>2.1%
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-chalkboard-teacher text-blue-600"></i>
                                    </div>
                                </div>
                            </div>

                            <!-- Total Income Card -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-gray-600 mb-1">Total Income</p>
                                        <p class="text-2xl font-bold text-gray-900">₦<?php echo number_format($stats['total_revenue']); ?></p>
                                        <div class="flex items-center mt-2">
                                            <span class="text-sm text-green-600 font-medium">
                                                <i class="fas fa-arrow-up mr-1"></i><?php echo number_format(abs($revenue_growth), 1); ?>%
                                            </span>
                                        </div>
                                    </div>
                                    <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-naira-sign text-purple-600"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                            <!-- Student Attendance Chart -->
                            <div class="lg:col-span-2">
                                <div class="bg-white rounded-xl shadow-sm p-6">
                                    <div class="flex items-center justify-between mb-6">
                                        <h3 class="text-lg font-semibold text-gray-900">Student Attendance</h3>
                                        <select class="text-sm border border-gray-300 rounded-lg px-3 py-1">
                                            <option>Weekly</option>
                                            <option>Monthly</option>
                                            <option>Yearly</option>
                                        </select>
                                    </div>

                                    <div class="grid grid-cols-2 gap-6 mb-6">
                                        <div class="text-center">
                                            <div class="relative inline-flex items-center justify-center w-24 h-24">
                                                <canvas id="attendanceChart" width="96" height="96"></canvas>
                                                <div class="absolute inset-0 flex items-center justify-center">
                                                    <span class="text-xl font-bold text-gray-900">85%</span>
                                                </div>
                                            </div>
                                            <div class="mt-2 flex items-center justify-center space-x-4 text-sm">
                                                <div class="flex items-center">
                                                    <div class="w-3 h-3 bg-blue-500 rounded-full mr-2"></div>
                                                    <span class="text-gray-600">Present</span>
                                                </div>
                                                <div class="flex items-center">
                                                    <div class="w-3 h-3 bg-yellow-400 rounded-full mr-2"></div>
                                                    <span class="text-gray-600">Absent</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <h4 class="text-lg font-semibold text-gray-900 mb-4">Student Performance</h4>
                                            <div class="space-y-3">
                                                <?php foreach (array_slice($department_performance, 0, 3) as $dept): ?>
                                                <div class="flex items-center justify-between">
                                                    <span class="text-sm text-gray-600"><?php echo htmlspecialchars($dept['code']); ?></span>
                                                    <div class="flex items-center space-x-2">
                                                        <div class="w-16 h-2 bg-gray-200 rounded-full">
                                                            <div class="h-2 bg-blue-500 rounded-full" style="width: <?php echo min(($dept['avg_gpa'] ?? 0) * 20, 100); ?>%"></div>
                                                        </div>
                                                        <span class="text-sm font-medium text-gray-900"><?php echo number_format($dept['avg_gpa'] ?? 0, 1); ?>%</span>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Teaching Activity Calendar -->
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
                                                <p class="text-sm font-medium text-gray-900">Staff Meeting</p>
                                                <p class="text-xs text-gray-500">Department Heads</p>
                                            </div>
                                        </div>
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1">10:00 AM - 11:30 AM</div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">Curriculum Review</p>
                                                <p class="text-xs text-gray-500">Academic Committee</p>
                                            </div>
                                        </div>
                                        <div class="flex items-start space-x-3">
                                            <div class="text-xs text-gray-500 mt-1">4:30 PM - 5:30 PM</div>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">Budget Review</p>
                                                <p class="text-xs text-gray-500">Finance Committee</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Section -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
                            <!-- Recent Activities -->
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

                            <!-- Quick Tasks -->
                            <div class="bg-white rounded-xl shadow-sm p-6">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-lg font-semibold text-gray-900">Tasks</h3>
                                    <button class="text-sm text-nigeria-green hover:text-nigeria-green-dark font-medium">Add new</button>
                                </div>

                                <div class="space-y-4">
                                    <div class="flex items-start space-x-3">
                                        <input type="checkbox" class="mt-1 rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900">Grade Student Essays</p>
                                            <p class="text-xs text-gray-500">April 22, 2024</p>
                                        </div>
                                        <span class="text-xs bg-orange-100 text-orange-800 px-2 py-1 rounded-full">High</span>
                                    </div>

                                    <div class="flex items-start space-x-3">
                                        <input type="checkbox" checked class="mt-1 rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900 line-through">Update Lesson Plans</p>
                                            <p class="text-xs text-gray-500">April 25, 2024</p>
                                        </div>
                                        <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full">Medium</span>
                                    </div>

                                    <div class="flex items-start space-x-3">
                                        <input type="checkbox" class="mt-1 rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900">Attend Department Meeting</p>
                                            <p class="text-xs text-gray-500">April 28, 2024</p>
                                        </div>
                                        <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full">Medium</span>
                                    </div>

                                    <div class="flex items-start space-x-3">
                                        <input type="checkbox" class="mt-1 rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-gray-900">Prepare Budget Report</p>
                                            <p class="text-xs text-gray-500">April 28, 2024</p>
                                        </div>
                                        <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded-full">Low</span>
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
        // Attendance Donut Chart
        const attendanceCtx = document.getElementById('attendanceChart').getContext('2d');
        new Chart(attendanceCtx, {
            type: 'doughnut',
            data: {
                datasets: [{
                    data: [85, 15],
                    backgroundColor: ['#3B82F6', '#FCD34D'],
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
                    label: 'Working Hours',
                    data: [120, 140, 160, 150, 180, 170, 190, 185, 195, 200, 210, 220],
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