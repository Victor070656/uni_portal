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

// Get staff ID
$staff_stmt = $pdo->prepare("SELECT id FROM staff WHERE user_id = ?");
$staff_stmt->execute([$_SESSION['user_id']]);
$staff = $staff_stmt->fetch();

if (!$staff) {
    $error_message = "Staff record not found";
} else {
    $staff_id = $staff['id'];

    // Handle mark as read
    if ($_POST && isset($_POST['action']) && $_POST['action'] === 'mark_read') {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $error_message = "Invalid CSRF token";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE messages SET is_read = TRUE, read_at = NOW()
                                     WHERE id = ? AND recipient_type = 'staff' AND recipient_id = ?");
                $stmt->execute([$_POST['message_id'], $staff_id]);
                $success_message = "Message marked as read";
            } catch (Exception $e) {
                $error_message = "Error updating message: " . $e->getMessage();
            }
        }
    }

    // Handle mark all as read
    if ($_POST && isset($_POST['action']) && $_POST['action'] === 'mark_all_read') {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $error_message = "Invalid CSRF token";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE messages SET is_read = TRUE, read_at = NOW()
                                     WHERE recipient_type = 'staff' AND recipient_id = ? AND is_read = FALSE");
                $stmt->execute([$staff_id]);
                $success_message = "All messages marked as read";
            } catch (Exception $e) {
                $error_message = "Error updating messages: " . $e->getMessage();
            }
        }
    }

    // Fetch messages
    $filter = $_GET['filter'] ?? 'all';
    $where_clause = "WHERE m.recipient_type = 'staff' AND m.recipient_id = ?";
    $params = [$staff_id];

    if ($filter === 'unread') {
        $where_clause .= " AND m.is_read = FALSE";
    } elseif ($filter === 'high') {
        $where_clause .= " AND m.priority = 'high'";
    }

    $messages_stmt = $pdo->prepare("
        SELECT m.*,
               CONCAT(a.first_name, ' ', a.last_name) as sender_name,
               a.first_name as sender_first_name
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        LEFT JOIN admins a ON u.id = a.user_id
        $where_clause
        ORDER BY m.created_at DESC
    ");
    $messages_stmt->execute($params);
    $messages = $messages_stmt->fetchAll();

    // Get message counts
    $unread_count = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_type = 'staff' AND recipient_id = ? AND is_read = FALSE");
    $unread_count->execute([$staff_id]);
    $unread_count = $unread_count->fetchColumn();

    $total_count = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_type = 'staff' AND recipient_id = ?");
    $total_count->execute([$staff_id]);
    $total_count = $total_count->fetchColumn();

    $high_priority_count = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE recipient_type = 'staff' AND recipient_id = ? AND priority = 'high'");
    $high_priority_count->execute([$staff_id]);
    $high_priority_count = $high_priority_count->fetchColumn();
}

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - University Hub</title>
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

                            <a href="messages.php" class="bg-nigeria-green text-white group flex items-center px-3 py-2 text-sm font-medium rounded-lg">
                                <i class="fas fa-envelope mr-3 text-sm"></i>
                                Messages
                                <?php if (isset($unread_count) && $unread_count > 0): ?>
                                    <span class="ml-auto bg-red-100 text-red-800 text-xs font-medium px-2 py-1 rounded-full"><?php echo $unread_count; ?></span>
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

                    <div class="flex-1 flex items-center justify-between md:justify-end">
                        <h1 class="text-xl font-semibold text-gray-900 md:hidden">Messages</h1>

                        <div class="ml-4 flex items-center md:ml-6 space-x-4">
                            <?php if (isset($unread_count) && $unread_count > 0): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="action" value="mark_all_read">
                                    <button type="submit" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white px-3 py-1.5 rounded-lg text-sm">
                                        <i class="fas fa-check-double mr-2"></i>Mark All Read
                                    </button>
                                </form>
                            <?php endif; ?>

                            <button class="p-2 rounded-lg text-gray-400 hover:text-gray-500 hover:bg-gray-100 relative">
                                <i class="fas fa-bell text-lg"></i>
                                <?php if (isset($unread_count) && $unread_count > 0): ?>
                                    <span class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center"><?php echo min($unread_count, 9); ?></span>
                                <?php endif; ?>
                            </button>

                            <div class="flex items-center space-x-3">
                                <div class="flex-shrink-0">
                                    <div class="w-8 h-8 bg-nigeria-green rounded-full flex items-center justify-center">
                                        <span class="text-sm font-medium text-white">
                                            <?php echo isset($_SESSION['user_name']) ? strtoupper(substr($_SESSION['user_name'], 0, 1)) : 'S'; ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="hidden md:block">
                                    <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($_SESSION['user_name']); ?></div>
                                    <div class="text-sm text-gray-500">Staff</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Dashboard Content -->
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

                <!-- Message Stats -->
                <?php if (isset($total_count)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                        <div class="bg-white overflow-hidden shadow rounded-lg">
                            <div class="p-5">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-envelope text-2xl text-gray-400"></i>
                                    </div>
                                    <div class="ml-5 w-0 flex-1">
                                        <dl>
                                            <dt class="text-sm font-medium text-gray-500 truncate">Total Messages</dt>
                                            <dd class="text-lg font-medium text-gray-900"><?php echo $total_count; ?></dd>
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white overflow-hidden shadow rounded-lg">
                            <div class="p-5">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-envelope-open text-2xl text-blue-400"></i>
                                    </div>
                                    <div class="ml-5 w-0 flex-1">
                                        <dl>
                                            <dt class="text-sm font-medium text-gray-500 truncate">Unread Messages</dt>
                                            <dd class="text-lg font-medium text-gray-900"><?php echo $unread_count; ?></dd>
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white overflow-hidden shadow rounded-lg">
                            <div class="p-5">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <i class="fas fa-exclamation-triangle text-2xl text-red-400"></i>
                                    </div>
                                    <div class="ml-5 w-0 flex-1">
                                        <dl>
                                            <dt class="text-sm font-medium text-gray-500 truncate">High Priority</dt>
                                            <dd class="text-lg font-medium text-gray-900"><?php echo $high_priority_count; ?></dd>
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Filter Tabs -->
                    <div class="bg-white shadow-md rounded-lg mb-6">
                        <div class="border-b border-gray-200">
                            <nav class="-mb-px flex space-x-8 px-6">
                                <a href="?filter=all" class="<?php echo ($filter === 'all') ? 'border-nigeria-green text-nigeria-green' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                                    All Messages
                                </a>
                                <a href="?filter=unread" class="<?php echo ($filter === 'unread') ? 'border-nigeria-green text-nigeria-green' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                                    Unread
                                    <?php if ($unread_count > 0): ?>
                                        <span class="bg-red-500 text-white text-xs rounded-full px-2 py-1 ml-1"><?php echo $unread_count; ?></span>
                                    <?php endif; ?>
                                </a>
                                <a href="?filter=high" class="<?php echo ($filter === 'high') ? 'border-nigeria-green text-nigeria-green' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                                    High Priority
                                    <?php if ($high_priority_count > 0): ?>
                                        <span class="bg-red-500 text-white text-xs rounded-full px-2 py-1 ml-1"><?php echo $high_priority_count; ?></span>
                                    <?php endif; ?>
                                </a>
                            </nav>
                        </div>
                    </div>

                    <!-- Messages List -->
                    <div class="bg-white shadow-md rounded-lg overflow-hidden">
                        <?php if (empty($messages)): ?>
                            <div class="p-8 text-center">
                                <i class="fas fa-inbox text-4xl text-gray-400 mb-4"></i>
                                <h3 class="text-lg font-medium text-gray-900 mb-2">No messages found</h3>
                                <p class="text-gray-500">
                                    <?php if ($filter === 'unread'): ?>
                                        You have no unread messages.
                                    <?php elseif ($filter === 'high'): ?>
                                        You have no high priority messages.
                                    <?php else: ?>
                                        You haven't received any messages yet.
                                    <?php endif; ?>
                                </p>
                            </div>
                        <?php else: ?>
                            <div class="divide-y divide-gray-200">
                                <?php foreach ($messages as $message): ?>
                                    <div class="p-6 <?php echo !$message['is_read'] ? 'bg-blue-50 border-l-4 border-nigeria-green' : ''; ?> hover:bg-gray-50 transition-colors duration-200">
                                        <div class="flex items-start justify-between">
                                            <div class="flex-1">
                                                <div class="flex items-center mb-2">
                                                    <h4 class="text-lg font-semibold text-gray-900 mr-3">
                                                        <?php echo htmlspecialchars($message['subject']); ?>
                                                    </h4>
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full
                                                        <?php echo $message['priority'] === 'high' ? 'bg-red-100 text-red-800' :
                                                                 ($message['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800'); ?>">
                                                        <?php echo ucfirst($message['priority']); ?>
                                                    </span>
                                                    <?php if (!$message['is_read']): ?>
                                                        <span class="ml-2 px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                                            New
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-sm text-gray-600 mb-2">
                                                    From: <span class="font-medium"><?php echo htmlspecialchars($message['sender_name']); ?></span>
                                                    <span class="mx-2">•</span>
                                                    <?php echo date('M j, Y \a\t g:i A', strtotime($message['created_at'])); ?>
                                                    <?php if ($message['is_read'] && $message['read_at']): ?>
                                                        <span class="mx-2">•</span>
                                                        Read: <?php echo date('M j, Y \a\t g:i A', strtotime($message['read_at'])); ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-gray-800 whitespace-pre-wrap">
                                                    <?php echo htmlspecialchars($message['content']); ?>
                                                </div>
                                            </div>
                                            <div class="ml-4 flex-shrink-0">
                                                <?php if (!$message['is_read']): ?>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                        <input type="hidden" name="action" value="mark_read">
                                                        <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                                        <button type="submit" class="text-nigeria-green hover:text-nigeria-green-dark text-sm">
                                                            <i class="fas fa-check mr-1"></i>Mark as Read
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-green-600 text-sm">
                                                        <i class="fas fa-check-circle mr-1"></i>Read
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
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
</body>
</html>