<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('student');

$db = new Database();

// Get student info
$stmt = $db->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get current session
$stmt = $db->prepare("SELECT * FROM academic_sessions WHERE is_current = 1");
$stmt->execute();
$currentSession = $stmt->fetch();

// Get payment history
$stmt = $db->prepare("
    SELECT sp.*, pc.name as category_name, pc.description, sess.session_name
    FROM student_payments sp
    JOIN payment_categories pc ON sp.payment_category_id = pc.id
    JOIN academic_sessions sess ON sp.session_id = sess.id
    WHERE sp.student_id = ?
    ORDER BY sess.session_name DESC, sp.due_date ASC
");
$stmt->execute([$student['id']]);
$payments = $stmt->fetchAll();

// Calculate totals
$totalDue = 0;
$totalPaid = 0;
$totalBalance = 0;

foreach ($payments as $payment) {
    $totalDue += $payment['amount_due'];
    $totalPaid += $payment['amount_paid'];
    $totalBalance += ($payment['amount_due'] - $payment['amount_paid']);
}

// Group payments by session
$groupedPayments = [];
foreach ($payments as $payment) {
    $groupedPayments[$payment['session_name']][] = $payment;
}

$pageTitle = 'Payment Records';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h1 class="text-2xl font-bold text-gray-900 mb-2">Payment Records</h1>
            <div class="grid md:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-gray-600">Student Name</p>
                    <p class="font-semibold"><?= $student['first_name'] ?> <?= $student['last_name'] ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Matric Number</p>
                    <p class="font-semibold"><?= $student['matric_number'] ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Current Session</p>
                    <p class="font-semibold"><?= $currentSession['session_name'] ?></p>
                </div>
            </div>
        </div>

        <!-- Payment Summary -->
        <div class="grid md:grid-cols-4 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-lg font-bold text-gray-900"><?= formatCurrency($totalDue) ?></p>
                        <p class="text-gray-600">Total Due</p>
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
                        <p class="text-lg font-bold text-gray-900"><?= formatCurrency($totalPaid) ?></p>
                        <p class="text-gray-600">Total Paid</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-<?= $totalBalance > 0 ? 'red' : 'green' ?>-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-<?= $totalBalance > 0 ? 'red' : 'green' ?>-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-lg font-bold text-gray-900"><?= formatCurrency($totalBalance) ?></p>
                        <p class="text-gray-600">Balance</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-lg font-bold text-gray-900"><?= count($payments) ?></p>
                        <p class="text-gray-600">Payment Items</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Records by Session -->
        <?php if (empty($payments)): ?>
            <div class="bg-white rounded-lg shadow p-12 text-center">
                <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                </svg>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No Payment Records</h3>
                <p class="text-gray-600">Your payment records will appear here once fees are assigned by the administration.</p>
            </div>
        <?php else: ?>
            <?php foreach ($groupedPayments as $session => $sessionPayments): ?>
                <div class="bg-white rounded-lg shadow mb-6">
                    <div class="p-6 border-b bg-gradient-to-r from-purple-50 to-purple-100">
                        <div class="flex justify-between items-center">
                            <div>
                                <h3 class="text-xl font-bold text-gray-900"><?= $session ?> Session</h3>
                                <p class="text-purple-700">Payment Records</p>
                            </div>
                            <div class="text-right">
                                <?php
                                $sessionTotalDue = array_sum(array_column($sessionPayments, 'amount_due'));
                                $sessionTotalPaid = array_sum(array_column($sessionPayments, 'amount_paid'));
                                $sessionBalance = $sessionTotalDue - $sessionTotalPaid;
                                ?>
                                <p class="text-lg font-bold text-purple-800"><?= formatCurrency($sessionBalance) ?></p>
                                <p class="text-purple-600 text-sm">Outstanding Balance</p>
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Item</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount Due</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount Paid</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($sessionPayments as $payment): ?>
                                    <?php $balance = $payment['amount_due'] - $payment['amount_paid']; ?>
                                    <tr>
                                        <td class="px-6 py-4">
                                            <div>
                                                <p class="text-sm font-medium text-gray-900"><?= $payment['category_name'] ?></p>
                                                <?php if ($payment['description']): ?>
                                                    <p class="text-sm text-gray-600"><?= $payment['description'] ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?= formatCurrency($payment['amount_due']) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= formatCurrency($payment['amount_paid']) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-<?= $balance > 0 ? 'red' : 'green' ?>-600">
                                            <?= formatCurrency($balance) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= date('M d, Y', strtotime($payment['due_date'])) ?>
                                            <?php if (strtotime($payment['due_date']) < time() && $balance > 0): ?>
                                                <span class="block text-xs text-red-600">(Overdue)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                                $payment['payment_status'] === 'completed' ? 'bg-green-100 text-green-800' :
                                                ($payment['payment_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' :
                                                ($payment['payment_status'] === 'overpaid' ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800')) ?>">
                                                <?= ucfirst($payment['payment_status']) ?>
                                            </span>
                                            <?php if ($payment['verified']): ?>
                                                <div class="flex items-center mt-1">
                                                    <svg class="w-3 h-3 text-green-500 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                                    </svg>
                                                    <span class="text-xs text-green-600">Verified</span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $payment['payment_reference'] ?: '-' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Payment Instructions -->
            <div class="bg-blue-50 rounded-lg p-6">
                <h4 class="font-semibold text-blue-900 mb-3">Payment Instructions</h4>
                <div class="text-sm text-blue-800 space-y-2">
                    <p>• Payments can be made at any commercial bank or through online banking</p>
                    <p>• Use your matric number <strong><?= $student['matric_number'] ?></strong> as reference</p>
                    <p>• Submit payment receipt to the bursary office for verification</p>
                    <p>• Contact the bursary office for payment assistance: bursary@university.edu.ng</p>
                    <p>• All payments must be verified before course registration</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/dashboard-layout-footer.php'; ?>