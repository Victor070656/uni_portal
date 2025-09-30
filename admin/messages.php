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

            if ($_POST['recipient_type'] === 'all_students') {
                $students = $db->query("SELECT id FROM students")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($students as $student_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'student', $student_id, $_POST['priority']]);
                }
            } elseif ($_POST['recipient_type'] === 'all_staff') {
                $staff = $db->query("SELECT id FROM staff")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($staff as $staff_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'staff', $staff_id, $_POST['priority']]);
                }
            } elseif ($_POST['recipient_type'] === 'all_users') {
                $students = $db->query("SELECT id FROM students")->fetchAll(PDO::FETCH_COLUMN);
                $staff = $db->query("SELECT id FROM staff")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($students as $student_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'student', $student_id, $_POST['priority']]);
                }
                foreach ($staff as $staff_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'staff', $staff_id, $_POST['priority']]);
                }
            } elseif ($_POST['recipient_type'] === 'department_students') {
                $students = $db->prepare("SELECT id FROM students WHERE department_id = ?");
                $students->execute([$_POST['department_id']]);
                $student_ids = $students->fetchAll(PDO::FETCH_COLUMN);
                foreach ($student_ids as $student_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'student', $student_id, $_POST['priority']]);
                }
            } elseif ($_POST['recipient_type'] === 'department_staff') {
                $staff = $db->prepare("SELECT id FROM staff WHERE department_id = ?");
                $staff->execute([$_POST['department_id']]);
                $staff_ids = $staff->fetchAll(PDO::FETCH_COLUMN);
                foreach ($staff_ids as $staff_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'staff', $staff_id, $_POST['priority']]);
                }
            } elseif ($_POST['recipient_type'] === 'level_students') {
                $students = $db->prepare("SELECT id FROM students WHERE level = ?");
                $students->execute([$_POST['level']]);
                $student_ids = $students->fetchAll(PDO::FETCH_COLUMN);
                foreach ($student_ids as $student_id) {
                    $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], 'student', $student_id, $_POST['priority']]);
                }
            } else {
                $stmt->execute([$_POST['subject'], $_POST['content'], $_SESSION['user_id'], $_POST['recipient_type'], $_POST['recipient_id'], $_POST['priority']]);
            }

            $db->commit();
            $success_message = "Message sent successfully";
        } catch (Exception $e) {
            $db->rollBack();
            $error_message = "Error sending message: " . $e->getMessage();
        }
    }
}

// Handle delete message
if ($_POST && isset($_POST['action']) && $_POST['action'] === 'delete_message') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token";
    } else {
        try {
            $stmt = $db->prepare("DELETE FROM messages WHERE id = ? AND sender_id = ?");
            $stmt->execute([$_POST['message_id'], $_SESSION['user_id']]);
            $success_message = "Message deleted successfully";
        } catch (Exception $e) {
            $error_message = "Error deleting message: " . $e->getMessage();
        }
    }
}

// Get sent messages
$stmt = $db->prepare("
    SELECT m.*,
           CASE
               WHEN m.recipient_type = 'student' THEN CONCAT(s.first_name, ' ', s.last_name)
               WHEN m.recipient_type = 'staff' THEN CONCAT(st.first_name, ' ', st.last_name)
               ELSE 'System'
           END as recipient_name
    FROM messages m
    LEFT JOIN students s ON m.recipient_type = 'student' AND m.recipient_id = s.id
    LEFT JOIN staff st ON m.recipient_type = 'staff' AND m.recipient_id = st.id
    WHERE m.sender_id = ?
    ORDER BY m.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$sent_messages = $stmt->fetchAll();

// Get data for form options
$departments = $db->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
$students = $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name, ' (', s.matric_number, ')') as name
                        FROM students s ORDER BY s.first_name, s.last_name")->fetchAll();
$staff = $db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name, ' (', s.staff_id, ')') as name
                     FROM staff s ORDER BY s.first_name, s.last_name")->fetchAll();

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pageTitle = 'Messages & Notifications';
include '../includes/dashboard-layout.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <h2 class="text-lg font-medium text-gray-900">Messages & Notifications</h2>
        <p class="text-gray-600">Send and manage system messages</p>
    </div>
    <button onclick="showNewMessageModal()" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>New Message
    </button>
</div>

<!-- Success/Error Messages -->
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

<!-- Messages Content -->
<div class="bg-white rounded-lg shadow p-6">
    <h3 class="text-lg font-medium text-gray-900 mb-4">Sent Messages</h3>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Subject</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Recipient</th>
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
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($message['recipient_name'] ?: 'Multiple Recipients'); ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo
                                ($message['priority'] === 'high' ? 'bg-red-100 text-red-800' :
                                ($message['priority'] === 'medium' ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800')); ?>">
                                <?php echo ucfirst($message['priority']); ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo date('M j, Y g:i A', strtotime($message['created_at'])); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this message?')">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <input type="hidden" name="action" value="delete_message">
                                <input type="hidden" name="message_id" value="<?php echo $message['id']; ?>">
                                <button type="submit" class="text-red-600 hover:text-red-900">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($sent_messages)): ?>
                    <tr>
                        <td colspan="5" class="px-6 py-4 text-center text-gray-500">No messages sent yet</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- New Message Modal -->
<div id="newMessageModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-2xl shadow-lg rounded-md bg-white">
        <div class="mt-3">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-medium text-gray-900">Send New Message</h3>
                <button onclick="hideNewMessageModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="action" value="send_message">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Subject</label>
                    <input type="text" name="subject" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Recipient Type</label>
                    <select name="recipient_type" id="recipientType" onchange="toggleRecipientOptions()" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="">Select Recipient Type</option>
                        <option value="all_students">All Students</option>
                        <option value="all_staff">All Staff</option>
                        <option value="all_users">All Users</option>
                        <option value="department_students">Department Students</option>
                        <option value="department_staff">Department Staff</option>
                        <option value="level_students">Level Students</option>
                        <option value="student">Individual Student</option>
                        <option value="staff">Individual Staff</option>
                    </select>
                </div>

                <div id="departmentSelect" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                    <select name="department_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="">Select Department</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="levelSelect" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Level</label>
                    <select name="level" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="">Select Level</option>
                        <option value="100">100 Level</option>
                        <option value="200">200 Level</option>
                        <option value="300">300 Level</option>
                        <option value="400">400 Level</option>
                        <option value="500">500 Level</option>
                    </select>
                </div>

                <div id="studentSelect" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Student</label>
                    <select name="recipient_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="">Select Student</option>
                        <?php foreach ($students as $student): ?>
                            <option value="<?php echo $student['id']; ?>"><?php echo htmlspecialchars($student['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="staffSelect" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Staff</label>
                    <select name="recipient_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="">Select Staff</option>
                        <?php foreach ($staff as $staff_member): ?>
                            <option value="<?php echo $staff_member['id']; ?>"><?php echo htmlspecialchars($staff_member['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Priority</label>
                    <select name="priority" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green">
                        <option value="low">Low</option>
                        <option value="medium" selected>Medium</option>
                        <option value="high">High</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                    <textarea name="content" required rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"></textarea>
                </div>

                <div class="flex justify-end space-x-3 pt-4">
                    <button type="button" onclick="hideNewMessageModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-nigeria-green text-white rounded-md hover:bg-nigeria-green-dark">
                        Send Message
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showNewMessageModal() {
    document.getElementById('newMessageModal').classList.remove('hidden');
}

function hideNewMessageModal() {
    document.getElementById('newMessageModal').classList.add('hidden');
}

function toggleRecipientOptions() {
    const recipientType = document.getElementById('recipientType').value;

    // Hide all optional selects
    document.getElementById('departmentSelect').classList.add('hidden');
    document.getElementById('levelSelect').classList.add('hidden');
    document.getElementById('studentSelect').classList.add('hidden');
    document.getElementById('staffSelect').classList.add('hidden');

    // Show relevant select based on recipient type
    if (recipientType === 'department_students' || recipientType === 'department_staff') {
        document.getElementById('departmentSelect').classList.remove('hidden');
    } else if (recipientType === 'level_students') {
        document.getElementById('levelSelect').classList.remove('hidden');
    } else if (recipientType === 'student') {
        document.getElementById('studentSelect').classList.remove('hidden');
    } else if (recipientType === 'staff') {
        document.getElementById('staffSelect').classList.remove('hidden');
    }
}

// Close modal when clicking outside
document.getElementById('newMessageModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideNewMessageModal();
    }
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>