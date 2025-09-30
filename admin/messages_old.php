<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();

$success_message = '';
$error_message = '';

// Handle form submission for new message
if ($_POST && isset($_POST['action']) && $_POST['action'] === 'send_message') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token";
    } else {
        try {
            $db->beginTransaction();

            // Insert the message
            $stmt = $db->prepare("INSERT INTO messages (subject, content, sender_id, recipient_type, recipient_id, priority)
                                 VALUES (?, ?, ?, ?, ?, ?)");

            $recipient_type = $_POST['recipient_type'];
            $priority = $_POST['priority'];
            $subject = $_POST['subject'];
            $content = $_POST['content'];

            if ($recipient_type === 'all_students') {
                // Send to all students
                $students = $db->query("SELECT id FROM students")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($students as $student_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'student', $student_id, $priority]);
                }
            } elseif ($recipient_type === 'all_staff') {
                // Send to all staff
                $staff = $db->query("SELECT id FROM staff")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($staff as $staff_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'staff', $staff_id, $priority]);
                }
            } elseif ($recipient_type === 'all_users') {
                // Send to all users (students and staff)
                $students = $db->query("SELECT id FROM students")->fetchAll(PDO::FETCH_COLUMN);
                $staff = $db->query("SELECT id FROM staff")->fetchAll(PDO::FETCH_COLUMN);

                foreach ($students as $student_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'student', $student_id, $priority]);
                }
                foreach ($staff as $staff_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'staff', $staff_id, $priority]);
                }
            } elseif ($recipient_type === 'department') {
                // Send to specific department
                $dept_id = $_POST['department_id'];
                $students = $db->prepare("SELECT id FROM students WHERE department_id = ?");
                $students->execute([$dept_id]);
                foreach ($students->fetchAll(PDO::FETCH_COLUMN) as $student_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'student', $student_id, $priority]);
                }

                $staff = $db->prepare("SELECT id FROM staff WHERE department_id = ?");
                $staff->execute([$dept_id]);
                foreach ($staff->fetchAll(PDO::FETCH_COLUMN) as $staff_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'staff', $staff_id, $priority]);
                }
            } elseif ($recipient_type === 'level') {
                // Send to specific level
                $level = $_POST['level'];
                $students = $db->prepare("SELECT id FROM students WHERE level = ?");
                $students->execute([$level]);
                foreach ($students->fetchAll(PDO::FETCH_COLUMN) as $student_id) {
                    $stmt->execute([$subject, $content, $_SESSION['user_id'], 'student', $student_id, $priority]);
                }
            } elseif ($recipient_type === 'individual') {
                // Send to individual user
                $user_type = $_POST['user_type'];
                $user_id = $_POST['user_id'];
                $stmt->execute([$subject, $content, $_SESSION['user_id'], $user_type, $user_id, $priority]);
            }

            $db->commit();
            $success_message = "Message sent successfully!";
        } catch (Exception $e) {
            $db->rollBack();
            $error_message = "Error sending message: " . $e->getMessage();
        }
    }
}

// Handle message deletion
if ($_POST && isset($_POST['action']) && $_POST['action'] === 'delete_message') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token";
    } else {
        try {
            $stmt = $db->prepare("DELETE FROM messages WHERE id = ? AND sender_id = ?");
            $stmt->execute([$_POST['message_id'], $_SESSION['user_id']]);
            $success_message = "Message deleted successfully!";
        } catch (Exception $e) {
            $error_message = "Error deleting message: " . $e->getMessage();
        }
    }
}

// Fetch sent messages
$sent_messages = $db->prepare("
    SELECT m.*,
           CASE
               WHEN m.recipient_type = 'student' THEN CONCAT(s.first_name, ' ', s.last_name)
               WHEN m.recipient_type = 'staff' THEN CONCAT(st.first_name, ' ', st.last_name)
               ELSE 'Multiple Recipients'
           END as recipient_name,
           COUNT(*) as total_recipients,
           SUM(CASE WHEN m.is_read = 1 THEN 1 ELSE 0 END) as read_count
    FROM messages m
    LEFT JOIN students s ON m.recipient_type = 'student' AND m.recipient_id = s.id
    LEFT JOIN staff st ON m.recipient_type = 'staff' AND m.recipient_id = st.id
    WHERE m.sender_id = ?
    GROUP BY m.subject, m.content, m.created_at
    ORDER BY m.created_at DESC
    LIMIT 50
");
$sent_messages->execute([$_SESSION['user_id']]);

// Fetch departments for dropdown
$departments = $db->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();

// Fetch students and staff for individual messaging
$students = $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name, ' (', s.matric_number, ')') as name
                        FROM students s ORDER BY s.first_name, s.last_name")->fetchAll();
$staff = $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name, ' (', s.staff_id, ')') as name
                     FROM staff s ORDER BY s.first_name, s.last_name")->fetchAll();

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pageTitle = 'Messages & Notifications';
include '../includes/dashboard-layout.php';
?>
    <div class="min-h-screen flex">
        <!-- Sidebar -->
        <div class="bg-nigeria-green text-white w-64 space-y-6 py-7 px-2 absolute inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-200 ease-in-out">
            <div class="text-center">
                <h2 class="text-2xl font-semibold">Admin Portal</h2>
            </div>
            <nav>
                <a href="dashboard.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                </a>
                <a href="students.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-user-graduate mr-2"></i>Students
                </a>
                <a href="staff.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-chalkboard-teacher mr-2"></i>Staff
                </a>
                <a href="departments.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-building mr-2"></i>Departments
                </a>
                <a href="courses.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-book mr-2"></i>Courses
                </a>
                <a href="payments.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-credit-card mr-2"></i>Payments
                </a>
                <a href="reports.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-chart-bar mr-2"></i>Reports
                </a>
                <a href="messages.php" class="block py-2.5 px-4 rounded transition duration-200 bg-nigeria-green-dark">
                    <i class="fas fa-envelope mr-2"></i>Messages
                </a>
                <a href="settings.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-cog mr-2"></i>Settings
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
                        <h1 class="text-3xl font-bold text-gray-900">Messages & Notifications</h1>
                        <div class="flex items-center">
                            <button onclick="showNewMessageModal()" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white px-4 py-2 rounded-lg mr-4">
                                <i class="fas fa-plus mr-2"></i>New Message
                            </button>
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

                <!-- Sent Messages -->
                <div class="bg-white shadow-md rounded-lg overflow-hidden">
                    <div class="px-6 py-4 bg-gray-50 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">
                            <i class="fas fa-paper-plane mr-2 text-nigeria-green"></i>Sent Messages
                        </h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Subject</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Recipients</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Read Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Priority</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($sent_messages as $message): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($message['subject']); ?></div>
                                            <div class="text-sm text-gray-500"><?php echo substr(htmlspecialchars($message['content']), 0, 100) . '...'; ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo $message['total_recipients']; ?> recipient(s)
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-900">
                                                <?php echo $message['read_count']; ?>/<?php echo $message['total_recipients']; ?> read
                                            </div>
                                            <div class="w-full bg-gray-200 rounded-full h-2">
                                                <div class="bg-nigeria-green h-2 rounded-full" style="width: <?php echo ($message['read_count'] / $message['total_recipients']) * 100; ?>%"></div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full
                                                <?php echo $message['priority'] === 'high' ? 'bg-red-100 text-red-800' :
                                                         ($message['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800'); ?>">
                                                <?php echo ucfirst($message['priority']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y H:i', strtotime($message['created_at'])); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <button onclick="viewMessage(<?php echo $message['id']; ?>)" class="text-nigeria-green hover:text-nigeria-green-dark mr-3">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button onclick="deleteMessage(<?php echo $message['id']; ?>)" class="text-red-600 hover:text-red-900">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php if (empty($sent_messages)): ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-4 text-center text-gray-500">No messages sent yet</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- New Message Modal -->
    <div id="newMessageModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 max-w-4xl shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold text-gray-900">
                        <i class="fas fa-envelope mr-2 text-nigeria-green"></i>Send New Message
                    </h3>
                    <button onclick="hideNewMessageModal()" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form method="POST" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="send_message">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Recipient Type</label>
                            <select name="recipient_type" id="recipient_type" onchange="toggleRecipientOptions()"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                <option value="">Select recipient type</option>
                                <option value="all_students">All Students</option>
                                <option value="all_staff">All Staff</option>
                                <option value="all_users">All Users (Students & Staff)</option>
                                <option value="department">Specific Department</option>
                                <option value="level">Specific Level</option>
                                <option value="individual">Individual User</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Priority</label>
                            <select name="priority" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                <option value="low">Low Priority</option>
                                <option value="medium" selected>Medium Priority</option>
                                <option value="high">High Priority</option>
                            </select>
                        </div>
                    </div>

                    <!-- Department Selection -->
                    <div id="departmentSection" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                        <select name="department_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                            <option value="">Select department</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Level Selection -->
                    <div id="levelSection" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Level</label>
                        <select name="level" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                            <option value="">Select level</option>
                            <option value="100">100 Level</option>
                            <option value="200">200 Level</option>
                            <option value="300">300 Level</option>
                            <option value="400">400 Level</option>
                            <option value="500">500 Level</option>
                        </select>
                    </div>

                    <!-- Individual User Selection -->
                    <div id="individualSection" class="hidden">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">User Type</label>
                                <select name="user_type" id="user_type" onchange="toggleUserList()"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                                    <option value="">Select user type</option>
                                    <option value="student">Student</option>
                                    <option value="staff">Staff</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Select User</label>
                                <select name="user_id" id="userList" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                                    <option value="">Select user</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Subject</label>
                        <input type="text" name="subject" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Message Content</label>
                        <textarea name="content" rows="6" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required></textarea>
                    </div>

                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="hideNewMessageModal()" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 bg-nigeria-green text-white rounded-md hover:bg-nigeria-green-dark">
                            <i class="fas fa-paper-plane mr-2"></i>Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const students = <?php echo json_encode($students); ?>;
        const staff = <?php echo json_encode($staff); ?>;

        function showNewMessageModal() {
            document.getElementById('newMessageModal').classList.remove('hidden');
        }

        function hideNewMessageModal() {
            document.getElementById('newMessageModal').classList.add('hidden');
        }

        function toggleRecipientOptions() {
            const recipientType = document.getElementById('recipient_type').value;

            // Hide all sections first
            document.getElementById('departmentSection').classList.add('hidden');
            document.getElementById('levelSection').classList.add('hidden');
            document.getElementById('individualSection').classList.add('hidden');

            // Show relevant section
            if (recipientType === 'department') {
                document.getElementById('departmentSection').classList.remove('hidden');
            } else if (recipientType === 'level') {
                document.getElementById('levelSection').classList.remove('hidden');
            } else if (recipientType === 'individual') {
                document.getElementById('individualSection').classList.remove('hidden');
            }
        }

        function toggleUserList() {
            const userType = document.getElementById('user_type').value;
            const userList = document.getElementById('userList');

            userList.innerHTML = '<option value="">Select user</option>';

            if (userType === 'student') {
                students.forEach(student => {
                    userList.innerHTML += `<option value="${student.id}">${student.name}</option>`;
                });
            } else if (userType === 'staff') {
                staff.forEach(staffMember => {
                    userList.innerHTML += `<option value="${staffMember.id}">${staffMember.name}</option>`;
                });
            }
        }

        function viewMessage(messageId) {
            // Implementation for viewing message details
            alert('View message functionality would be implemented here');
        }

        function deleteMessage(messageId) {
            if (confirm('Are you sure you want to delete this message?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="action" value="delete_message">
                    <input type="hidden" name="message_id" value="${messageId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>