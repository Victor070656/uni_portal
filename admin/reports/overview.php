<?php
// System Overview Report

// Get overall statistics
$stmt = $db->prepare("
    SELECT
        (SELECT COUNT(*) FROM students WHERE NOT is_graduated) as active_students,
        (SELECT COUNT(*) FROM students WHERE is_graduated) as graduated_students,
        (SELECT COUNT(*) FROM staff s JOIN users u ON s.user_id = u.id WHERE u.is_active = 1) as active_staff,
        (SELECT COUNT(*) FROM departments) as total_departments,
        (SELECT COUNT(*) FROM courses) as total_courses,
        (SELECT COUNT(*) FROM course_registrations WHERE session_id = ?) as registrations_this_session,
        (SELECT COUNT(*) FROM results WHERE session_id = ?) as results_this_session,
        (SELECT SUM(amount_due) FROM student_payments WHERE session_id = ?) as total_fees_due,
        (SELECT SUM(amount_paid) FROM student_payments WHERE session_id = ?) as total_fees_paid
");
$stmt->execute([$session_filter, $session_filter, $session_filter, $session_filter]);
$overview_stats = $stmt->fetch();

// Get enrollment by department
$stmt = $db->prepare("
    SELECT d.name as department_name,
           COUNT(s.id) as student_count,
           COUNT(CASE WHEN s.level = 100 THEN 1 END) as level_100,
           COUNT(CASE WHEN s.level = 200 THEN 1 END) as level_200,
           COUNT(CASE WHEN s.level = 300 THEN 1 END) as level_300,
           COUNT(CASE WHEN s.level = 400 THEN 1 END) as level_400
    FROM departments d
    LEFT JOIN students s ON d.id = s.department_id AND NOT s.is_graduated
    GROUP BY d.id, d.name
    ORDER BY student_count DESC
");
$stmt->execute();
$dept_enrollment = $stmt->fetchAll();

// Get registration trends by month
$stmt = $db->prepare("
    SELECT DATE_FORMAT(cr.created_at, '%Y-%m') as month,
           COUNT(*) as registrations
    FROM course_registrations cr
    WHERE cr.session_id = ?
    GROUP BY DATE_FORMAT(cr.created_at, '%Y-%m')
    ORDER BY month
");
$stmt->execute([$session_filter]);
$registration_trends = $stmt->fetchAll();

// Get payment status summary
$stmt = $db->prepare("
    SELECT sp.payment_status,
           COUNT(*) as count,
           SUM(sp.amount_due) as total_due,
           SUM(sp.amount_paid) as total_paid
    FROM student_payments sp
    WHERE sp.session_id = ?
    GROUP BY sp.payment_status
    ORDER BY count DESC
");
$stmt->execute([$session_filter]);
$payment_summary = $stmt->fetchAll();

// Get top performing departments (by average GPA)
$stmt = $db->prepare("
    SELECT d.name as department_name,
           COUNT(DISTINCT r.student_id) as students_with_results,
           AVG(r.gpa_points) as avg_gpa,
           COUNT(r.id) as total_results
    FROM departments d
    JOIN students s ON d.id = s.department_id
    JOIN results r ON s.id = r.student_id
    WHERE r.session_id = ?
    GROUP BY d.id, d.name
    HAVING students_with_results >= 5
    ORDER BY avg_gpa DESC
    LIMIT 10
");
$stmt->execute([$session_filter]);
$dept_performance = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- System Overview -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">System Overview</h2>
        <p class="text-gray-600">Academic Session: <?= $selected_session['session_name'] ?></p>
        <p class="text-sm text-gray-500">Generated on: <?= date('F j, Y \a\t g:i A') ?></p>
    </div>

    <!-- Key Metrics -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($overview_stats['active_students']) ?></p>
                    <p class="text-sm text-gray-600">Active Students</p>
                    <p class="text-xs text-gray-500"><?= number_format($overview_stats['graduated_students']) ?> graduated</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($overview_stats['active_staff']) ?></p>
                    <p class="text-sm text-gray-600">Active Staff</p>
                    <p class="text-xs text-gray-500"><?= number_format($overview_stats['total_departments']) ?> departments</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($overview_stats['registrations_this_session']) ?></p>
                    <p class="text-sm text-gray-600">Course Registrations</p>
                    <p class="text-xs text-gray-500"><?= number_format($overview_stats['total_courses']) ?> total courses</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= formatCurrency($overview_stats['total_fees_paid']) ?></p>
                    <p class="text-sm text-gray-600">Fees Collected</p>
                    <p class="text-xs text-gray-500">of <?= formatCurrency($overview_stats['total_fees_due']) ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Department Enrollment -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-900">Student Enrollment by Department</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Students</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">100L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">200L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">300L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">400L</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($dept_enrollment as $dept): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $dept['department_name'] ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['student_count']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_100']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_200']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_300']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_400']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Payment Status Summary -->
    <?php if (!empty($payment_summary)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Payment Status Summary</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Count</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Due</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Paid</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Collection Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($payment_summary as $payment): ?>
                            <?php $collection_rate = $payment['total_due'] > 0 ? ($payment['total_paid'] / $payment['total_due']) * 100 : 0; ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                        $payment['payment_status'] === 'completed' ? 'bg-green-100 text-green-800' :
                                        ($payment['payment_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                                        <?= ucfirst($payment['payment_status']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($payment['count']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($payment['total_due']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= formatCurrency($payment['total_paid']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($collection_rate, 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Department Performance -->
    <?php if (!empty($dept_performance)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Department Academic Performance</h3>
                <p class="text-sm text-gray-600">Ranked by average GPA (departments with 5+ students only)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students with Results</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Average GPA</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Results</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($dept_performance as $index => $dept): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $index + 1 ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $dept['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['students_with_results']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $dept['avg_gpa'] >= 3.5 ? 'text-green-600' : ($dept['avg_gpa'] >= 2.5 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($dept['avg_gpa'], 2) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['total_results']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Registration Trends -->
    <?php if (!empty($registration_trends)): ?>
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Course Registration Trends</h3>
            <div class="space-y-4">
                <?php
                $max_registrations = max(array_column($registration_trends, 'registrations'));
                foreach ($registration_trends as $trend):
                    $percentage = $max_registrations > 0 ? ($trend['registrations'] / $max_registrations) * 100 : 0;
                ?>
                    <div class="flex items-center">
                        <div class="w-20 text-sm text-gray-600"><?= date('M Y', strtotime($trend['month'] . '-01')) ?></div>
                        <div class="flex-1 mx-4">
                            <div class="bg-gray-200 rounded-full h-4">
                                <div class="bg-nigeria-green h-4 rounded-full" style="width: <?= $percentage ?>%"></div>
                            </div>
                        </div>
                        <div class="w-16 text-sm text-gray-900 text-right"><?= number_format($trend['registrations']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>