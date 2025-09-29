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
        if (isset($_POST['verify_payment'])) {
            $payment_id = (int)$_POST['payment_id'];
            $amount_paid = (float)$_POST['amount_paid'];
            $payment_reference = sanitize($_POST['payment_reference']);

            try {
                $stmt = $db->prepare("
                    UPDATE student_payments
                    SET amount_paid = ?, payment_reference = ?, verified = 1,
                        verified_by = ?, verified_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$amount_paid, $payment_reference, $_SESSION['user_id'], $payment_id]);
                $success = 'Payment verified successfully.';
            } catch (Exception $e) {
                $error = 'An error occurred while verifying payment.';
            }
        } elseif (isset($_POST['bulk_verify'])) {
            $payment_ids = $_POST['payment_ids'] ?? [];

            if (empty($payment_ids)) {
                $error = 'Please select at least one payment to verify.';
            } else {
                try {
                    $db->getConnection()->beginTransaction();

                    $placeholders = implode(',', array_fill(0, count($payment_ids), '?'));
                    $stmt = $db->prepare("
                        UPDATE student_payments
                        SET verified = 1, verified_by = ?, verified_at = NOW()
                        WHERE id IN ($placeholders) AND verified = 0
                    ");
                    $params = array_merge([$_SESSION['user_id']], $payment_ids);
                    $stmt->execute($params);

                    $db->getConnection()->commit();
                    $success = count($payment_ids) . ' payment(s) verified successfully.';
                } catch (Exception $e) {
                    $db->getConnection()->rollback();
                    $error = 'An error occurred during bulk verification.';
                }
            }
        } elseif (isset($_POST['generate_fees'])) {
            $session_id = (int)$_POST['session_id'];
            $student_level = (int)$_POST['student_level'];
            $department_id = (int)$_POST['department_id'];

            try {
                $db->getConnection()->beginTransaction();

                // Get students based on criteria
                $where_conditions = ["s.is_graduated = 0"];
                $params = [];

                if ($student_level) {
                    $where_conditions[] = "s.level = ?";
                    $params[] = $student_level;
                }

                if ($department_id) {
                    $where_conditions[] = "s.department_id = ?";
                    $params[] = $department_id;
                }

                $where_clause = implode(' AND ', $where_conditions);

                $stmt = $db->prepare("
                    SELECT s.id, s.level
                    FROM students s
                    JOIN users u ON s.user_id = u.id
                    WHERE $where_clause AND u.is_active = 1
                ");
                $stmt->execute($params);
                $students = $stmt->fetchAll();

                // Get payment categories
                $stmt = $db->prepare("SELECT * FROM payment_categories WHERE is_mandatory = 1");
                $stmt->execute();
                $categories = $stmt->fetchAll();

                $generated_count = 0;

                foreach ($students as $student) {
                    foreach ($categories as $category) {
                        $applicable_levels = json_decode($category['applicable_levels'], true);

                        if (in_array($student['level'], $applicable_levels)) {
                            // Check if payment already exists
                            $stmt = $db->prepare("
                                SELECT id FROM student_payments
                                WHERE student_id = ? AND payment_category_id = ? AND session_id = ?
                            ");
                            $stmt->execute([$student['id'], $category['id'], $session_id]);

                            if (!$stmt->fetch()) {
                                // Generate payment record
                                $due_date = date('Y-m-d', strtotime('+3 months'));

                                $stmt = $db->prepare("
                                    INSERT INTO student_payments
                                    (student_id, payment_category_id, session_id, amount_due, due_date)
                                    VALUES (?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $student['id'], $category['id'], $session_id,
                                    $category['amount'], $due_date
                                ]);
                                $generated_count++;
                            }
                        }
                    }
                }

                $db->getConnection()->commit();
                $success = "Generated $generated_count payment records successfully.";
            } catch (Exception $e) {
                $db->getConnection()->rollback();
                $error = 'An error occurred while generating payment records.';
            }
        }
    }
}

// Get filters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'pending';
$department_filter = isset($_GET['department']) ? (int)$_GET['department'] : 0;
$session_filter = isset($_GET['session']) ? (int)$_GET['session'] : 0;
$category_filter = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build query
$where_conditions = ["1=1"];
$params = [];

if ($status_filter && $status_filter !== 'all') {
    if ($status_filter === 'verified') {
        $where_conditions[] = "sp.verified = 1";
    } elseif ($status_filter === 'unverified') {
        $where_conditions[] = "sp.verified = 0";
    } else {
        $where_conditions[] = "sp.payment_status = ?";
        $params[] = $status_filter;
    }
}

if ($department_filter) {
    $where_conditions[] = "s.department_id = ?";
    $params[] = $department_filter;
}

if ($session_filter) {
    $where_conditions[] = "sp.session_id = ?";
    $params[] = $session_filter;
} else {
    // Default to current session
    $where_conditions[] = "sess.is_current = 1";
}

if ($category_filter) {
    $where_conditions[] = "sp.payment_category_id = ?";
    $params[] = $category_filter;
}

if ($search) {
    $where_conditions[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR s.matric_number LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

$where_clause = implode(' AND ', $where_conditions);

// Get payments
$stmt = $db->prepare("
    SELECT sp.*, s.first_name, s.last_name, s.matric_number, s.level,
           d.name as department_name, pc.name as category_name,
           sess.session_name, verifier.email as verified_by_email
    FROM student_payments sp
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    JOIN payment_categories pc ON sp.payment_category_id = pc.id
    JOIN academic_sessions sess ON sp.session_id = sess.id
    LEFT JOIN users verifier ON sp.verified_by = verifier.id
    WHERE $where_clause
    ORDER BY sp.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$payments = $stmt->fetchAll();

// Get statistics
$stmt = $db->prepare("
    SELECT
        COUNT(*) as total_payments,
        SUM(amount_due) as total_due,
        SUM(amount_paid) as total_paid,
        COUNT(CASE WHEN verified = 1 THEN 1 END) as verified_count,
        COUNT(CASE WHEN verified = 0 THEN 1 END) as unverified_count,
        COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as completed_count
    FROM student_payments sp
    JOIN academic_sessions sess ON sp.session_id = sess.id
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

$stmt = $db->prepare("SELECT * FROM payment_categories ORDER BY name");
$stmt->execute();
$categories = $stmt->fetchAll();

$pageTitle = 'Payment Management';
include '../includes/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Payment Management</h1>
                <p class="text-gray-600">Manage and verify student payments</p>
            </div>
            <button id="generateFeesBtn" class="bg-nigeria-green text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors">
                Generate Fees
            </button>
        </div>

        <!-- Statistics Cards -->
        <div class="grid md:grid-cols-5 gap-4 mb-6">
            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_payments']) ?></p>
                        <p class="text-xs text-gray-600">Total Records</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['verified_count']) ?></p>
                        <p class="text-xs text-gray-600">Verified</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['unverified_count']) ?></p>
                        <p class="text-xs text-gray-600">Unverified</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-bold text-gray-900"><?= formatCurrency($stats['total_due']) ?></p>
                        <p class="text-xs text-gray-600">Total Due</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 0h10a2 2 0 002-2v-2M7 15a2 2 0 100-4 2 2 0 000 4z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-bold text-gray-900"><?= formatCurrency($stats['total_paid']) ?></p>
                        <p class="text-xs text-gray-600">Total Paid</p>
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
            <form method="GET" class="grid md:grid-cols-6 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Name, matric number..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="verified" <?= $status_filter === 'verified' ? 'selected' : '' ?>>Verified</option>
                        <option value="unverified" <?= $status_filter === 'unverified' ? 'selected' : '' ?>>Unverified</option>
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
                    <label class="block text-sm font-medium text-gray-700 mb-1">Category</label>
                    <select name="category" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= $category['id'] ?>" <?= $category_filter == $category['id'] ? 'selected' : '' ?>>
                                <?= $category['name'] ?>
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

                <div class="flex items-end">
                    <button type="submit" class="w-full bg-nigeria-green text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Bulk Actions -->
        <?php if ($status_filter === 'unverified' || $status_filter === 'all'): ?>
            <div class="bg-white rounded-lg shadow p-4 mb-6">
                <form method="POST" id="bulkForm" class="flex items-center space-x-4">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <span class="text-sm font-medium text-gray-700">Bulk Actions:</span>
                    <button type="submit" name="bulk_verify" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 text-sm">
                        Verify Selected
                    </button>
                    <span class="text-sm text-gray-500" id="selectedCount">0 selected</span>
                </form>
            </div>
        <?php endif; ?>

        <!-- Payments Table -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <?php if ($status_filter === 'unverified' || $status_filter === 'all'): ?>
                                <th class="px-6 py-3 text-left">
                                    <input type="checkbox" id="selectAll" class="rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                </th>
                            <?php endif; ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($payments)): ?>
                            <tr>
                                <td colspan="<?= ($status_filter === 'unverified' || $status_filter === 'all') ? '7' : '6' ?>" class="px-6 py-12 text-center text-gray-500">
                                    No payments found for the selected filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($payments as $payment): ?>
                                <tr class="hover:bg-gray-50">
                                    <?php if ($status_filter === 'unverified' || $status_filter === 'all'): ?>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php if (!$payment['verified']): ?>
                                                <input type="checkbox" name="payment_ids[]" value="<?= $payment['id'] ?>"
                                                       form="bulkForm" class="payment-checkbox rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900">
                                                <?= $payment['first_name'] ?> <?= $payment['last_name'] ?>
                                            </p>
                                            <p class="text-sm text-gray-500"><?= $payment['matric_number'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $payment['department_name'] ?> - <?= $payment['level'] ?>L</p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900"><?= $payment['category_name'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $payment['session_name'] ?></p>
                                            <?php if ($payment['payment_reference']): ?>
                                                <p class="text-sm text-gray-500">Ref: <?= $payment['payment_reference'] ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm text-gray-900">Due: <?= formatCurrency($payment['amount_due']) ?></p>
                                            <p class="text-sm text-gray-600">Paid: <?= formatCurrency($payment['amount_paid']) ?></p>
                                            <p class="text-sm font-medium <?= $payment['balance'] > 0 ? 'text-red-600' : 'text-green-600' ?>">
                                                Balance: <?= formatCurrency($payment['balance']) ?>
                                            </p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="space-y-1">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                                $payment['payment_status'] === 'completed' ? 'bg-green-100 text-green-800' :
                                                ($payment['payment_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                                                <?= ucfirst($payment['payment_status']) ?>
                                            </span>
                                            <div>
                                                <?php if ($payment['verified']): ?>
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                                        Verified
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                                                        Unverified
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= date('M d, Y', strtotime($payment['due_date'])) ?>
                                        <?php if (strtotime($payment['due_date']) < time() && $payment['balance'] > 0): ?>
                                            <span class="block text-xs text-red-600">(Overdue)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <?php if (!$payment['verified']): ?>
                                            <button
                                                onclick="openVerifyModal(<?= htmlspecialchars(json_encode($payment)) ?>)"
                                                class="text-green-600 hover:text-green-900">
                                                Verify
                                            </button>
                                        <?php else: ?>
                                            <span class="text-gray-500">Verified</span>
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

<!-- Verify Payment Modal -->
<div id="verifyModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-md shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-900">Verify Payment</h3>
            <button onclick="closeVerifyModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form method="POST" id="verifyForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="payment_id" id="verify_payment_id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Student</label>
                    <p id="verify_student_name" class="text-sm text-gray-900"></p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Payment Category</label>
                    <p id="verify_category" class="text-sm text-gray-900"></p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Amount Due</label>
                    <p id="verify_amount_due" class="text-sm text-gray-900"></p>
                </div>

                <div>
                    <label for="amount_paid" class="block text-sm font-medium text-gray-700 mb-1">Amount Paid *</label>
                    <input
                        type="number"
                        name="amount_paid"
                        id="amount_paid"
                        step="0.01"
                        required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="payment_reference" class="block text-sm font-medium text-gray-700 mb-1">Payment Reference</label>
                    <input
                        type="text"
                        name="payment_reference"
                        id="payment_reference"
                        placeholder="Bank reference number"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>
            </div>

            <div class="flex justify-end space-x-4 pt-6">
                <button type="button" onclick="closeVerifyModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" name="verify_payment" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">
                    Verify Payment
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Generate Fees Modal -->
<div id="generateFeesModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-md shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-900">Generate Fee Records</h3>
            <button onclick="closeGenerateModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

            <div class="space-y-4">
                <div>
                    <label for="session_id" class="block text-sm font-medium text-gray-700 mb-1">Academic Session *</label>
                    <select name="session_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?= $session['id'] ?>"><?= $session['session_name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="student_level" class="block text-sm font-medium text-gray-700 mb-1">Student Level</label>
                    <select name="student_level" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Levels</option>
                        <option value="100">100 Level</option>
                        <option value="200">200 Level</option>
                        <option value="300">300 Level</option>
                        <option value="400">400 Level</option>
                    </select>
                </div>

                <div>
                    <label for="department_id" class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                    <select name="department_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>"><?= $dept['name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="bg-yellow-50 border border-yellow-200 rounded p-3">
                    <p class="text-sm text-yellow-800">
                        This will generate payment records for all mandatory fees for the selected criteria.
                        Existing records will not be duplicated.
                    </p>
                </div>
            </div>

            <div class="flex justify-end space-x-4 pt-6">
                <button type="button" onclick="closeGenerateModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" name="generate_fees" class="px-4 py-2 bg-nigeria-green text-white rounded-md hover:bg-green-700">
                    Generate Fees
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Bulk selection functionality
const selectAllCheckbox = document.getElementById('selectAll');
const paymentCheckboxes = document.querySelectorAll('.payment-checkbox');
const selectedCountElement = document.getElementById('selectedCount');
const bulkForm = document.getElementById('bulkForm');

function updateSelectedCount() {
    const checkedBoxes = document.querySelectorAll('.payment-checkbox:checked');
    const count = checkedBoxes.length;
    if (selectedCountElement) {
        selectedCountElement.textContent = `${count} selected`;
    }

    // Update bulk action buttons state
    if (bulkForm) {
        const bulkButtons = bulkForm.querySelectorAll('button[name="bulk_verify"]');
        bulkButtons.forEach(button => {
            button.disabled = count === 0;
            button.classList.toggle('opacity-50', count === 0);
        });
    }
}

if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
        paymentCheckboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
        });
        updateSelectedCount();
    });
}

paymentCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', function() {
        if (selectAllCheckbox) {
            const allChecked = Array.from(paymentCheckboxes).every(cb => cb.checked);
            const noneChecked = Array.from(paymentCheckboxes).every(cb => !cb.checked);

            selectAllCheckbox.checked = allChecked;
            selectAllCheckbox.indeterminate = !allChecked && !noneChecked;
        }

        updateSelectedCount();
    });
});

// Verify payment modal
function openVerifyModal(payment) {
    document.getElementById('verify_payment_id').value = payment.id;
    document.getElementById('verify_student_name').textContent = `${payment.first_name} ${payment.last_name} (${payment.matric_number})`;
    document.getElementById('verify_category').textContent = payment.category_name;
    document.getElementById('verify_amount_due').textContent = `₦${parseFloat(payment.amount_due).toLocaleString()}`;
    document.getElementById('amount_paid').value = payment.amount_due;
    document.getElementById('payment_reference').value = payment.payment_reference || '';
    document.getElementById('verifyModal').classList.remove('hidden');
}

function closeVerifyModal() {
    document.getElementById('verifyModal').classList.add('hidden');
}

// Generate fees modal
document.getElementById('generateFeesBtn').addEventListener('click', function() {
    document.getElementById('generateFeesModal').classList.remove('hidden');
});

function closeGenerateModal() {
    document.getElementById('generateFeesModal').classList.add('hidden');
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.id === 'verifyModal') {
        closeVerifyModal();
    }
    if (e.target.id === 'generateFeesModal') {
        closeGenerateModal();
    }
});

// Initial state
updateSelectedCount();
</script>

<?php include '../includes/footer.php'; ?>