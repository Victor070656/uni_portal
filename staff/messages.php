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
    <title>Messages - Staff Portal</title>
    <script src="../assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-green-dark': '#006d42',
                    }
                }
            }
        }
    </script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen flex">
        <!-- Sidebar -->
        <div class="bg-nigeria-green text-white w-64 space-y-6 py-7 px-2 absolute inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-200 ease-in-out">
            <div class="text-center">
                <h2 class="text-2xl font-semibold">Staff Portal</h2>
            </div>
            <nav>
                <a href="dashboard.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                </a>
                <a href="profile.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-user mr-2"></i>Profile
                </a>
                <a href="my-courses.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-book mr-2"></i>Courses
                </a>
                <a href="student-list.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-user-graduate mr-2"></i>Students
                </a>
                <a href="upload-grades.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-chart-line mr-2"></i>Grades
                </a>
                <a href="attendance.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-calendar-check mr-2"></i>Attendance
                </a>
                <a href="messages.php" class="block py-2.5 px-4 rounded transition duration-200 bg-nigeria-green-dark">
                    <i class="fas fa-envelope mr-2"></i>Messages
                    <?php if (isset($unread_count) && $unread_count > 0): ?>
                        <span class="bg-red-500 text-white text-xs rounded-full px-2 py-1 ml-2"><?php echo $unread_count; ?></span>
                    <?php endif; ?>
                </a>
                <a href="../logout.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-red-600 mt-8">
                    <i class="fas fa-sign-out-alt mr-2"></i>Logout
                </a>
            </nav>
        </div>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <header class="bg-white shadow-lg">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between items-center">
                        <h1 class="text-3xl font-bold text-gray-900">Messages</h1>
                        <div class="flex items-center space-x-4">
                            <?php if (isset($unread_count) && $unread_count > 0): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="action" value="mark_all_read">
                                    <button type="submit" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white px-4 py-2 rounded-lg">
                                        <i class="fas fa-check-double mr-2"></i>Mark All Read
                                    </button>
                                </form>
                            <?php endif; ?>
                            <span class="text-gray-700">Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 p-6">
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
            </main>
        </div>
    </div>
</body>
</html>