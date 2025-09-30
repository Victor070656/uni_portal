<?php
// Financial Report

// Build filters
$where_conditions = ["1=1"];
$params = [$session_filter];

if ($department_filter) {
    $where_conditions[] = "d.id = ?";
    $params[] = $department_filter;
}

if ($level_filter) {
    $where_conditions[] = "s.level = ?";
    $params[] = $level_filter;
}

$where_clause = implode(' AND ', $where_conditions);

// Get financial overview
$stmt = $db->prepare("
    SELECT
        SUM(sp.amount_due) as total_fees_due,
        SUM(sp.amount_paid) as total_fees_paid,
        SUM(sp.balance) as total_outstanding,
        COUNT(sp.id) as total_payment_records,
        COUNT(CASE WHEN sp.payment_status = 'completed' THEN 1 END) as completed_payments,
        COUNT(CASE WHEN sp.payment_status = 'partial' THEN 1 END) as partial_payments,
        COUNT(CASE WHEN sp.payment_status = 'pending' THEN 1 END) as pending_payments,
        COUNT(CASE WHEN sp.verified = 1 THEN 1 END) as verified_payments,
        COUNT(CASE WHEN sp.verified = 0 THEN 1 END) as unverified_payments
    FROM student_payments sp
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    WHERE sp.session_id = ? AND $where_clause
");
$stmt->execute($params);
$financial_overview = $stmt->fetch();

// Calculate collection rate
$collection_rate = $financial_overview['total_fees_due'] > 0 ?
    ($financial_overview['total_fees_paid'] / $financial_overview['total_fees_due']) * 100 : 0;

// Get payment status by department
$stmt = $db->prepare("
    SELECT d.name as department_name,
           SUM(sp.amount_due) as total_due,
           SUM(sp.amount_paid) as total_paid,
           SUM(sp.balance) as outstanding,
           COUNT(sp.id) as payment_records,
           COUNT(CASE WHEN sp.payment_status = 'completed' THEN 1 END) as completed_count,
           (SUM(sp.amount_paid) / NULLIF(SUM(sp.amount_due), 0) * 100) as collection_rate
    FROM departments d
    JOIN students s ON d.id = s.department_id
    JOIN student_payments sp ON s.id = sp.student_id
    WHERE sp.session_id = ? AND $where_clause
    GROUP BY d.id, d.name
    ORDER BY collection_rate DESC
");
$stmt->execute($params);
$dept_financial = $stmt->fetchAll();

// Get payment category breakdown
$stmt = $db->prepare("
    SELECT pc.name as category_name,
           SUM(sp.amount_due) as total_due,
           SUM(sp.amount_paid) as total_paid,
           SUM(sp.balance) as outstanding,
           COUNT(sp.id) as payment_records,
           (SUM(sp.amount_paid) / NULLIF(SUM(sp.amount_due), 0) * 100) as collection_rate
    FROM payment_categories pc
    JOIN student_payments sp ON pc.id = sp.payment_category_id
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    WHERE sp.session_id = ? AND $where_clause
    GROUP BY pc.id, pc.name
    ORDER BY total_due DESC
");
$stmt->execute($params);
$category_financial = $stmt->fetchAll();

// Get payment trends by month
$stmt = $db->prepare("
    SELECT DATE_FORMAT(sp.created_at, '%Y-%m') as month,
           DATE_FORMAT(sp.created_at, '%M %Y') as month_name,
           SUM(sp.amount_paid) as monthly_collection,
           COUNT(sp.id) as payment_count
    FROM student_payments sp
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    WHERE sp.session_id = ? AND sp.amount_paid > 0 AND $where_clause
    GROUP BY DATE_FORMAT(sp.created_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");
$stmt->execute($params);
$payment_trends = $stmt->fetchAll();

// Get outstanding payments by level
$stmt = $db->prepare("
    SELECT s.level,
           COUNT(DISTINCT s.id) as students,
           SUM(sp.amount_due) as total_due,
           SUM(sp.amount_paid) as total_paid,
           SUM(sp.balance) as outstanding,
           COUNT(CASE WHEN sp.balance > 0 THEN 1 END) as students_with_debt
    FROM students s
    JOIN student_payments sp ON s.id = sp.student_id
    JOIN departments d ON s.department_id = d.id
    WHERE sp.session_id = ? AND $where_clause
    GROUP BY s.level
    ORDER BY s.level
");
$stmt->execute($params);
$level_financial = $stmt->fetchAll();

// Get top debtors
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name, s.level,
           SUM(sp.amount_due) as total_due,
           SUM(sp.amount_paid) as total_paid,
           SUM(sp.balance) as outstanding,
           COUNT(sp.id) as payment_records
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN student_payments sp ON s.id = sp.student_id
    WHERE sp.session_id = ? AND sp.balance > 0 AND $where_clause
    GROUP BY s.id, s.matric_number, s.first_name, s.last_name, d.name, s.level
    ORDER BY outstanding DESC
    LIMIT 20
");
$stmt->execute($params);
$top_debtors = $stmt->fetchAll();

// Get recent payments
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name,
           pc.name as category_name, sp.amount_paid, sp.payment_reference,
           sp.verified_at, sp.created_at
    FROM student_payments sp
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    JOIN payment_categories pc ON sp.payment_category_id = pc.id
    WHERE sp.session_id = ? AND sp.amount_paid > 0 AND $where_clause
    ORDER BY sp.verified_at DESC, sp.created_at DESC
    LIMIT 20
");
$stmt->execute($params);
$recent_payments = $stmt->fetchAll();

// Get overdue payments
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name,
           pc.name as category_name, sp.amount_due, sp.amount_paid, sp.balance,
           sp.due_date, DATEDIFF(CURDATE(), sp.due_date) as days_overdue
    FROM student_payments sp
    JOIN students s ON sp.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    JOIN payment_categories pc ON sp.payment_category_id = pc.id
    WHERE sp.session_id = ? AND sp.balance > 0 AND sp.due_date < CURDATE() AND $where_clause
    ORDER BY days_overdue DESC
    LIMIT 20
");
$stmt->execute($params);
$overdue_payments = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- Financial Report -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">Financial Report</h2>
        <p class="text-gray-600">Academic Session: <?= $selected_session['session_name'] ?></p>
        <?php if ($department_filter): ?>
            <p class="text-sm text-gray-500">Department: <?php
                foreach ($departments as $dept) {
                    if ($dept['id'] == $department_filter) {
                        echo $dept['name'];
                        break;
                    }
                }
            ?></p>
        <?php endif; ?>
        <?php if ($level_filter): ?>
            <p class="text-sm text-gray-500">Level: <?= $level_filter ?></p>
        <?php endif; ?>
        <p class="text-sm text-gray-500">Generated on: <?= date('F j, Y \a\t g:i A') ?></p>
    </div>

    <!-- Financial Overview -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-lg font-bold text-gray-900"><?= formatCurrency($financial_overview['total_fees_due']) ?></p>
                    <p class="text-sm text-gray-600">Total Fees Due</p>
                    <p class="text-xs text-gray-500"><?= number_format($financial_overview['total_payment_records']) ?> records</p>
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
                    <p class="text-lg font-bold text-green-600"><?= formatCurrency($financial_overview['total_fees_paid']) ?></p>
                    <p class="text-sm text-gray-600">Total Collected</p>
                    <p class="text-xs text-gray-500"><?= number_format($collection_rate, 1) ?>% collection rate</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-lg font-bold text-red-600"><?= formatCurrency($financial_overview['total_outstanding']) ?></p>
                    <p class="text-sm text-gray-600">Outstanding</p>
                    <p class="text-xs text-gray-500"><?= number_format($financial_overview['pending_payments']) ?> pending</p>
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
                    <p class="text-lg font-bold text-purple-600"><?= number_format($financial_overview['verified_payments']) ?></p>
                    <p class="text-sm text-gray-600">Verified Payments</p>
                    <p class="text-xs text-gray-500"><?= number_format($financial_overview['unverified_payments']) ?> unverified</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Status Summary -->
    <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Payment Status Distribution</h3>
        <div class="grid md:grid-cols-3 gap-4">
            <div class="text-center">
                <div class="text-3xl font-bold text-green-600"><?= number_format($financial_overview['completed_payments']) ?></div>
                <div class="text-sm text-gray-600">Completed</div>
                <div class="text-xs text-gray-500"><?= $financial_overview['total_payment_records'] > 0 ? number_format(($financial_overview['completed_payments'] / $financial_overview['total_payment_records']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-yellow-600"><?= number_format($financial_overview['partial_payments']) ?></div>
                <div class="text-sm text-gray-600">Partial</div>
                <div class="text-xs text-gray-500"><?= $financial_overview['total_payment_records'] > 0 ? number_format(($financial_overview['partial_payments'] / $financial_overview['total_payment_records']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-red-600"><?= number_format($financial_overview['pending_payments']) ?></div>
                <div class="text-sm text-gray-600">Pending</div>
                <div class="text-xs text-gray-500"><?= $financial_overview['total_payment_records'] > 0 ? number_format(($financial_overview['pending_payments'] / $financial_overview['total_payment_records']) * 100, 1) : 0 ?>%</div>
            </div>
        </div>
    </div>

    <!-- Department Financial Performance -->
    <?php if (!empty($dept_financial)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Financial Performance by Department</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Due</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Paid</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Collection Rate</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Records</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($dept_financial as $dept): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $dept['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($dept['total_due']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= formatCurrency($dept['total_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= formatCurrency($dept['outstanding']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $dept['collection_rate'] >= 80 ? 'text-green-600' : ($dept['collection_rate'] >= 60 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($dept['collection_rate'], 1) ?>%
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['payment_records']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Payment Category Breakdown -->
    <?php if (!empty($category_financial)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Revenue by Payment Category</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Due</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Collected</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Collection Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($category_financial as $category): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $category['category_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($category['total_due']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= formatCurrency($category['total_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= formatCurrency($category['outstanding']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $category['collection_rate'] >= 80 ? 'text-green-600' : ($category['collection_rate'] >= 60 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($category['collection_rate'], 1) ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Financial Performance by Level -->
    <?php if (!empty($level_financial)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Financial Status by Student Level</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Due</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Paid</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students with Debt</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($level_financial as $level): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $level['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($level['students']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($level['total_due']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= formatCurrency($level['total_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= formatCurrency($level['outstanding']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($level['students_with_debt']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Top Debtors -->
    <?php if (!empty($top_debtors)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Top 20 Outstanding Debts</h3>
                <p class="text-sm text-red-700">Students with highest outstanding balances</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Due</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paid</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($top_debtors as $debtor): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $debtor['first_name'] ?> <?= $debtor['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $debtor['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $debtor['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $debtor['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($debtor['total_due']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= formatCurrency($debtor['total_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= formatCurrency($debtor['outstanding']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Payment Trends -->
    <?php if (!empty($payment_trends)): ?>
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Monthly Payment Collections</h3>
            <div class="space-y-4">
                <?php
                $max_collection = max(array_column($payment_trends, 'monthly_collection'));
                foreach ($payment_trends as $trend):
                    $percentage = $max_collection > 0 ? ($trend['monthly_collection'] / $max_collection) * 100 : 0;
                ?>
                    <div class="flex items-center">
                        <div class="w-24 text-sm text-gray-600"><?= $trend['month_name'] ?></div>
                        <div class="flex-1 mx-4">
                            <div class="bg-gray-200 rounded-full h-4">
                                <div class="bg-green-600 h-4 rounded-full" style="width: <?= $percentage ?>%"></div>
                            </div>
                        </div>
                        <div class="w-32 text-sm text-gray-900 text-right">
                            <?= formatCurrency($trend['monthly_collection']) ?>
                            <span class="text-xs text-gray-500">(<?= $trend['payment_count'] ?> payments)</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Recent Payments -->
    <?php if (!empty($recent_payments)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Recent Payments (Last 20)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($recent_payments as $payment): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $payment['first_name'] ?> <?= $payment['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $payment['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $payment['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $payment['category_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-green-600"><?= formatCurrency($payment['amount_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= $payment['payment_reference'] ?: 'N/A' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('M d, Y', strtotime($payment['verified_at'] ?: $payment['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Overdue Payments -->
    <?php if (!empty($overdue_payments)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Overdue Payments</h3>
                <p class="text-sm text-red-700">Payments past due date with outstanding balance</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Due Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Days Overdue</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Outstanding</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($overdue_payments as $payment): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $payment['first_name'] ?> <?= $payment['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $payment['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $payment['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $payment['category_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= date('M d, Y', strtotime($payment['due_date'])) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $payment['days_overdue'] > 90 ? 'text-red-600' : ($payment['days_overdue'] > 30 ? 'text-yellow-600' : 'text-orange-600') ?>">
                                    <?= $payment['days_overdue'] ?> days
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= formatCurrency($payment['balance']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>