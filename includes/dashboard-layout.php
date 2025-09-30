<?php
if (!defined('SITE_URL')) {
    require_once __DIR__ . '/../config/config.php';
}

// Get current role and set appropriate navigation menu
$user_role = $_SESSION['user_role'] ?? 'admin';
$menus = [
    'admin' => [
        ['icon' => 'fas fa-th-large', 'name' => 'Dashboard', 'url' => 'dashboard.php'],
        ['icon' => 'fas fa-user-graduate', 'name' => 'Students', 'url' => 'students.php'],
        ['icon' => 'fas fa-chalkboard-teacher', 'name' => 'Staff', 'url' => 'staff.php'],
        ['icon' => 'fas fa-book-open', 'name' => 'Courses', 'url' => 'courses.php'],
        ['icon' => 'fas fa-building', 'name' => 'Departments', 'url' => 'departments.php'],
        ['icon' => 'fas fa-credit-card', 'name' => 'Payments', 'url' => 'payments.php'],
        ['icon' => 'fas fa-chart-line', 'name' => 'Reports', 'url' => 'reports.php'],
        ['icon' => 'fas fa-envelope', 'name' => 'Messages', 'url' => 'messages.php'],
        ['icon' => 'fas fa-cog', 'name' => 'Settings', 'url' => 'settings.php'],
    ],
    'student' => [
        ['icon' => 'fas fa-th-large', 'name' => 'Dashboard', 'url' => 'dashboard.php'],
        ['icon' => 'fas fa-book', 'name' => 'Course Registration', 'url' => 'course-registration.php'],
        ['icon' => 'fas fa-chart-bar', 'name' => 'Results', 'url' => 'results.php'],
        ['icon' => 'fas fa-credit-card', 'name' => 'Payments', 'url' => 'payments.php'],
        ['icon' => 'fas fa-envelope', 'name' => 'Messages', 'url' => 'messages.php'],
        ['icon' => 'fas fa-user', 'name' => 'Profile', 'url' => 'profile.php'],
    ],
    'staff' => [
        ['icon' => 'fas fa-th-large', 'name' => 'Dashboard', 'url' => 'dashboard.php'],
        ['icon' => 'fas fa-book-open', 'name' => 'My Courses', 'url' => 'my-courses.php'],
        ['icon' => 'fas fa-users', 'name' => 'Student List', 'url' => 'student-list.php'],
        ['icon' => 'fas fa-upload', 'name' => 'Upload Grades', 'url' => 'upload-grades.php'],
        ['icon' => 'fas fa-calendar-check', 'name' => 'Attendance', 'url' => 'attendance.php'],
        ['icon' => 'fas fa-envelope', 'name' => 'Messages', 'url' => 'messages.php'],
        ['icon' => 'fas fa-user', 'name' => 'Profile', 'url' => 'profile.php'],
    ]
];

$navigation = $menus[$user_role] ?? $menus['admin'];
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? $pageTitle . ' - ' : '' ?>Nigerian University Portal</title>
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

                            <?php foreach ($navigation as $item): ?>
                                <a href="<?= $item['url'] ?>" class="<?= $current_page === $item['url'] ? 'bg-nigeria-green text-white' : 'text-gray-700 hover:bg-gray-100' ?> group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                    <i class="<?= $item['icon'] ?> mr-3 text-sm <?= $current_page === $item['url'] ? '' : 'text-gray-400 group-hover:text-gray-500' ?>"></i>
                                    <?= $item['name'] ?>
                                </a>
                            <?php endforeach; ?>

                            <div class="border-t border-gray-200 mt-6 pt-6">
                                <a href="<?= SITE_URL ?>/auth/logout.php" class="text-gray-700 hover:bg-gray-100 group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                    <i class="fas fa-sign-out-alt mr-3 text-sm text-gray-400 group-hover:text-gray-500"></i>
                                    Log out
                                </a>
                            </div>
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
                                <input type="text" placeholder="Search..." class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-nigeria-green focus:border-nigeria-green sm:text-sm">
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
                                        <?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="hidden md:block">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></div>
                                <div class="text-sm text-gray-500"><?= ucfirst($user_role) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Page Content -->
            <main class="flex-1 relative overflow-y-auto focus:outline-none">
                <div class="py-6">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 md:px-8">
                        <?php if (isset($pageTitle)): ?>
                            <h1 class="text-2xl font-semibold text-gray-900 mb-6"><?= $pageTitle ?></h1>
                        <?php endif; ?>

                        <!-- Content will be inserted here -->