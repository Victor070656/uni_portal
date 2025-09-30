<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$success = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['bulk_action'])) {
            $action = $_POST['bulk_action'];
            $registration_ids = $_POST['registration_ids'] ?? [];

            if (empty($registration_ids)) {
                $error = 'Please select at least one registration.';
            } elseif (in_array($action, ['approve', 'decline'])) {
                try {
                    $db->getConnection()->beginTransaction();

                    $status = $action === 'approve' ? 'approved' : 'declined';
                    $placeholders = implode(',', array_fill(0, count($registration_ids), '?'));

                    $stmt = $db->prepare("
                        UPDATE course_registrations
                        SET status = ?, approved_by = ?, approved_at = NOW()
                        WHERE id IN ($placeholders)
                    ");
                    $params = array_merge([$status, $_SESSION['user_id']], $registration_ids);
                    $stmt->execute($params);

                    $db->getConnection()->commit();
                    $success = count($registration_ids) . " registration(s) {$action}d successfully.";
                } catch (Exception $e) {
                    $db->getConnection()->rollback();
                    $error = 'An error occurred. Please try again.';
                }
            }
        } elseif (isset($_POST['single_action'])) {
            $registration_id = (int)$_POST['registration_id'];
            $action = $_POST['single_action'];

            if (in_array($action, ['approve', 'decline'])) {
                try {
                    $status = $action === 'approve' ? 'approved' : 'declined';

                    $stmt = $db->prepare("
                        UPDATE course_registrations
                        SET status = ?, approved_by = ?, approved_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$status, $_SESSION['user_id'], $registration_id]);

                    $success = "Registration {$action}d successfully.";
                } catch (Exception $e) {
                    $error = 'An error occurred. Please try again.';
                }
            }
        }
    }
}

// Get filters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'pending';
$department_filter = isset($_GET['department']) ? (int)$_GET['department'] : 0;
$session_filter = isset($_GET['session']) ? (int)$_GET['session'] : 0;
$semester_filter = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;

// Build query
$where_conditions = ["1=1"];
$params = [];

if ($status_filter && $status_filter !== 'all') {
    $where_conditions[] = "cr.status = ?";
    $params[] = $status_filter;
}

if ($department_filter) {
    $where_conditions[] = "s.department_id = ?";
    $params[] = $department_filter;
}

if ($session_filter) {
    $where_conditions[] = "cr.session_id = ?";
    $params[] = $session_filter;
} else {
    // Default to current session
    $where_conditions[] = "sess.is_current = 1";
}

if ($semester_filter) {
    $where_conditions[] = "cr.semester_id = ?";
    $params[] = $semester_filter;
}

$where_clause = implode(' AND ', $where_conditions);

// Get registrations
$stmt = $db->prepare("
    SELECT cr.*,
           s.first_name, s.last_name, s.matric_number, s.level,
           d.name as department_name, d.code as department_code,
           c.course_code, c.course_title, c.units,
           sess.session_name, sem.semester_name,
           approver.email as approved_by_email
    FROM course_registrations cr
    JOIN students s ON cr.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    JOIN courses c ON cr.course_id = c.id
    JOIN academic_sessions sess ON cr.session_id = sess.id
    JOIN semesters sem ON cr.semester_id = sem.id
    LEFT JOIN users approver ON cr.approved_by = approver.id
    WHERE $where_clause
    ORDER BY cr.registration_date DESC
    LIMIT 100
");
$stmt->execute($params);
$registrations = $stmt->fetchAll();

// Get statistics
$stmt = $db->prepare("
    SELECT
        COUNT(CASE WHEN cr.status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN cr.status = 'approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN cr.status = 'declined' THEN 1 END) as declined_count,
        COUNT(*) as total_count
    FROM course_registrations cr
    JOIN academic_sessions sess ON cr.session_id = sess.id
    WHERE sess.is_current = 1
");
$stmt->execute();
$stats = $stmt->fetch();

// Get filter options
$stmt = $db->prepare("SELECT * FROM departments ORDER BY name");
$stmt->execute();
$departments = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM academic_sessions ORDER BY session_name DESC");
$stmt->execute();
$sessions = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM semesters ORDER BY id");
$stmt->execute();
$semesters = $stmt->fetchAll();

$pageTitle = 'Course Registration Approvals';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Course Registration Approvals</h1>
                <p class="text-gray-600">Review and approve student course registrations</p>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="grid md:grid-cols-4 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['pending_count']) ?></p>
                        <p class="text-gray-600">Pending</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['approved_count']) ?></p>
                        <p class="text-gray-600">Approved</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['declined_count']) ?></p>
                        <p class="text-gray-600">Declined</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_count']) ?></p>
                        <p class="text-gray-600">Total</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alerts -->
        <?php if ($success): ?>
            <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded mb-6">
                <?= $success ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-6">
                <?= $error ?>
            </div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <form method="GET" class="grid md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="approved" <?= $status_filter === 'approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="declined" <?= $status_filter === 'declined' ? 'selected' : '' ?>>Declined</option>
                        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                    <select name="department" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= $department_filter == $dept['id'] ? 'selected' : '' ?>>
                                <?= $dept['name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Session</label>
                    <select name="session" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Current Session</option>
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?= $session['id'] ?>" <?= $session_filter == $session['id'] ? 'selected' : '' ?>>
                                <?= $session['session_name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Semester</label>
                    <select name="semester" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Semesters</option>
                        <?php foreach ($semesters as $semester): ?>
                            <option value="<?= $semester['id'] ?>" <?= $semester_filter == $semester['id'] ? 'selected' : '' ?>>
                                <?= $semester['semester_name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="submit" class="w-full bg-nigeria-green text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Bulk Actions -->
        <?php if ($status_filter === 'pending'): ?>
            <div class="bg-white rounded-lg shadow p-4 mb-6">
                <form method="POST" id="bulkForm" class="flex items-center space-x-4">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <span class="text-sm font-medium text-gray-700">Bulk Actions:</span>
                    <button type="submit" name="bulk_action" value="approve" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 text-sm">
                        Approve Selected
                    </button>
                    <button type="submit" name="bulk_action" value="decline" class="bg-red-600 text-white px-4 py-2 rounded-md hover:bg-red-700 text-sm">
                        Decline Selected
                    </button>
                    <span class="text-sm text-gray-500" id="selectedCount">0 selected</span>
                </form>
            </div>
        <?php endif; ?>

        <!-- Registrations Table -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <?php if ($status_filter === 'pending'): ?>
                                <th class="px-6 py-3 text-left">
                                    <input type="checkbox" id="selectAll" class="rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                </th>
                            <?php endif; ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($registrations)): ?>
                            <tr>
                                <td colspan="<?= $status_filter === 'pending' ? '8' : '7' ?>" class="px-6 py-12 text-center text-gray-500">
                                    No registrations found for the selected filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($registrations as $registration): ?>
                                <tr class="hover:bg-gray-50">
                                    <?php if ($status_filter === 'pending'): ?>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <input type="checkbox" name="registration_ids[]" value="<?= $registration['id'] ?>"
                                                   form="bulkForm" class="registration-checkbox rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                        </td>
                                    <?php endif; ?>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900">
                                                <?= $registration['first_name'] ?> <?= $registration['last_name'] ?>
                                            </p>
                                            <p class="text-sm text-gray-500"><?= $registration['matric_number'] ?></p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900"><?= $registration['course_code'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $registration['course_title'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $registration['units'] ?> units</p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <p class="text-sm text-gray-900"><?= $registration['department_name'] ?></p>
                                        <p class="text-sm text-gray-500"><?= $registration['department_code'] ?></p>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        <?= $registration['level'] ?> Level
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= date('M d, Y', strtotime($registration['registration_date'])) ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                            $registration['status'] === 'approved' ? 'bg-green-100 text-green-800' :
                                            ($registration['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                                            <?= ucfirst($registration['status']) ?>
                                        </span>
                                        <?php if ($registration['approved_at']): ?>
                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= date('M d, Y', strtotime($registration['approved_at'])) ?>
                                            </p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <?php if ($registration['status'] === 'pending'): ?>
                                            <div class="flex space-x-2">
                                                <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to approve this registration?')">
                                                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                                    <input type="hidden" name="registration_id" value="<?= $registration['id'] ?>">
                                                    <button type="submit" name="single_action" value="approve" class="text-green-600 hover:text-green-900">
                                                        Approve
                                                    </button>
                                                </form>
                                                <span class="text-gray-300">|</span>
                                                <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to decline this registration?')">
                                                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                                    <input type="hidden" name="registration_id" value="<?= $registration['id'] ?>">
                                                    <button type="submit" name="single_action" value="decline" class="text-red-600 hover:text-red-900">
                                                        Decline
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-gray-500">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Bulk selection functionality
const selectAllCheckbox = document.getElementById('selectAll');
const registrationCheckboxes = document.querySelectorAll('.registration-checkbox');
const selectedCountElement = document.getElementById('selectedCount');
const bulkForm = document.getElementById('bulkForm');

function updateSelectedCount() {
    const checkedBoxes = document.querySelectorAll('.registration-checkbox:checked');
    const count = checkedBoxes.length;
    selectedCountElement.textContent = `${count} selected`;

    // Update bulk action buttons state
    const bulkButtons = bulkForm.querySelectorAll('button[name="bulk_action"]');
    bulkButtons.forEach(button => {
        button.disabled = count === 0;
        button.classList.toggle('opacity-50', count === 0);
    });
}

if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
        registrationCheckboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
        updateSelectedCount();
    });
}

registrationCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', function() {
        // Update select all checkbox
        if (selectAllCheckbox) {
            const allChecked = Array.from(registrationCheckboxes).every(cb => cb.checked);
            const noneChecked = Array.from(registrationCheckboxes).every(cb => !cb.checked);

            selectAllCheckbox.checked = allChecked;
            selectAllCheckbox.indeterminate = !allChecked && !noneChecked;
        }

        updateSelectedCount();
    });
});

// Bulk form submission confirmation
if (bulkForm) {
    bulkForm.addEventListener('submit', function(e) {
        const checkedBoxes = document.querySelectorAll('.registration-checkbox:checked');
        if (checkedBoxes.length === 0) {
            e.preventDefault();
            alert('Please select at least one registration.');
            return;
        }

        const action = e.submitter.value;
        const message = `Are you sure you want to ${action} ${checkedBoxes.length} registration(s)?`;

        if (!confirm(message)) {
            e.preventDefault();
        }
    });
}

// Initial state
updateSelectedCount();
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>