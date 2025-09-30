<?php
// Staff Report

// Build filters
$where_conditions = ["1=1"];
$params = [];

if ($department_filter) {
    $where_conditions[] = "d.id = ?";
    $params[] = $department_filter;
}

$where_clause = implode(' AND ', $where_conditions);

// Get staff overview
$stmt = $db->prepare("
    SELECT
        COUNT(s.id) as total_staff,
        COUNT(CASE WHEN u.is_active = 1 THEN 1 END) as active_staff,
        COUNT(CASE WHEN u.is_active = 0 THEN 1 END) as inactive_staff,
        COUNT(DISTINCT ca.staff_id) as staff_with_allocations,
        COUNT(DISTINCT r.uploaded_by) as staff_uploaded_results
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
    LEFT JOIN results r ON s.id = r.uploaded_by AND r.session_id = ?
    WHERE $where_clause
");
$params_overview = array_merge([$session_filter, $session_filter], $params);
$stmt->execute($params_overview);
$staff_overview = $stmt->fetch();

// Get staff by department
$stmt = $db->prepare("
    SELECT d.name as department_name,
           COUNT(s.id) as total_staff,
           COUNT(CASE WHEN u.is_active = 1 THEN 1 END) as active_staff,
           COUNT(DISTINCT ca.staff_id) as staff_with_allocations,
           COUNT(DISTINCT ca.course_id) as courses_allocated,
           COUNT(DISTINCT r.uploaded_by) as staff_uploaded_results
    FROM departments d
    LEFT JOIN staff s ON d.id = s.department_id
    LEFT JOIN users u ON s.user_id = u.id
    LEFT JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
    LEFT JOIN results r ON s.id = r.uploaded_by AND r.session_id = ?
    WHERE $where_clause
    GROUP BY d.id, d.name
    ORDER BY total_staff DESC
");
$params_dept = array_merge([$session_filter, $session_filter], $params);
$stmt->execute($params_dept);
$dept_staff = $stmt->fetchAll();

// Get course allocation statistics
$stmt = $db->prepare("
    SELECT s.staff_id, s.first_name, s.last_name, d.name as department_name,
           u.email, s.phone,
           COUNT(ca.course_id) as courses_allocated,
           COUNT(DISTINCT c.level) as levels_teaching,
           GROUP_CONCAT(DISTINCT c.course_code ORDER BY c.course_code SEPARATOR ', ') as course_codes,
           COUNT(DISTINCT r.student_id) as students_graded
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
    LEFT JOIN courses c ON ca.course_id = c.id
    LEFT JOIN results r ON s.id = r.uploaded_by AND r.session_id = ?
    WHERE u.is_active = 1 AND $where_clause
    GROUP BY s.id, s.staff_id, s.first_name, s.last_name, d.name, u.email, s.phone
    ORDER BY courses_allocated DESC
");
$params_allocation = array_merge([$session_filter, $session_filter], $params);
$stmt->execute($params_allocation);
$staff_allocations = $stmt->fetchAll();

// Get staff performance (based on results uploaded)
$stmt = $db->prepare("
    SELECT s.staff_id, s.first_name, s.last_name, d.name as department_name,
           COUNT(DISTINCT r.student_id) as students_graded,
           COUNT(DISTINCT r.course_id) as courses_graded,
           AVG(r.total_score) as avg_score_given,
           COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) as excellent_grades_given,
           COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as fail_grades_given,
           (COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) / COUNT(r.id) * 100) as excellence_rate
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    JOIN results r ON s.id = r.uploaded_by
    WHERE r.session_id = ? AND u.is_active = 1 AND $where_clause
    GROUP BY s.id, s.staff_id, s.first_name, s.last_name, d.name
    HAVING students_graded > 0
    ORDER BY students_graded DESC
");
$params_performance = array_merge([$session_filter], $params);
$stmt->execute($params_performance);
$staff_performance = $stmt->fetchAll();

// Get staff with no allocations
$stmt = $db->prepare("
    SELECT s.staff_id, s.first_name, s.last_name, d.name as department_name,
           u.email, s.phone, s.created_at
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
    WHERE u.is_active = 1 AND ca.id IS NULL AND $where_clause
    ORDER BY s.first_name, s.last_name
");
$params_no_allocation = array_merge([$session_filter], $params);
$stmt->execute($params_no_allocation);
$staff_no_allocations = $stmt->fetchAll();

// Get workload distribution
$stmt = $db->prepare("
    SELECT
        COUNT(CASE WHEN course_count = 0 THEN 1 END) as no_courses,
        COUNT(CASE WHEN course_count BETWEEN 1 AND 2 THEN 1 END) as light_load,
        COUNT(CASE WHEN course_count BETWEEN 3 AND 5 THEN 1 END) as moderate_load,
        COUNT(CASE WHEN course_count >= 6 THEN 1 END) as heavy_load
    FROM (
        SELECT s.id, COUNT(ca.course_id) as course_count
        FROM staff s
        JOIN users u ON s.user_id = u.id
        LEFT JOIN departments d ON s.department_id = d.id
        LEFT JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
        WHERE u.is_active = 1 AND $where_clause
        GROUP BY s.id
    ) workload_stats
");
$params_workload = array_merge([$session_filter], $params);
$stmt->execute($params_workload);
$workload_distribution = $stmt->fetch();

// Get most recent staff additions
$stmt = $db->prepare("
    SELECT s.staff_id, s.first_name, s.last_name, d.name as department_name,
           u.email, s.created_at
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE u.is_active = 1 AND $where_clause
    ORDER BY s.created_at DESC
    LIMIT 10
");
$stmt->execute($params);
$recent_staff = $stmt->fetchAll();

// Get staff with heavy workload
$stmt = $db->prepare("
    SELECT s.staff_id, s.first_name, s.last_name, d.name as department_name,
           COUNT(ca.course_id) as courses_allocated,
           COUNT(DISTINCT c.level) as levels_teaching,
           SUM(c.units) as total_units
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    JOIN course_allocations ca ON s.id = ca.staff_id AND ca.session_id = ?
    JOIN courses c ON ca.course_id = c.id
    WHERE u.is_active = 1 AND $where_clause
    GROUP BY s.id, s.staff_id, s.first_name, s.last_name, d.name
    HAVING courses_allocated >= 6
    ORDER BY courses_allocated DESC
");
$params_heavy = array_merge([$session_filter], $params);
$stmt->execute($params_heavy);
$heavy_workload_staff = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- Staff Report -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">Staff Report</h2>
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
        <p class="text-sm text-gray-500">Generated on: <?= date('F j, Y \a\t g:i A') ?></p>
    </div>

    <!-- Staff Overview -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($staff_overview['total_staff']) ?></p>
                    <p class="text-sm text-gray-600">Total Staff</p>
                    <p class="text-xs text-gray-500"><?= number_format($staff_overview['active_staff']) ?> active</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-green-600"><?= number_format($staff_overview['staff_with_allocations']) ?></p>
                    <p class="text-sm text-gray-600">With Allocations</p>
                    <p class="text-xs text-gray-500"><?= $staff_overview['active_staff'] > 0 ? number_format(($staff_overview['staff_with_allocations'] / $staff_overview['active_staff']) * 100, 1) : 0 ?>%</p>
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
                    <p class="text-2xl font-bold text-purple-600"><?= number_format($staff_overview['staff_uploaded_results']) ?></p>
                    <p class="text-sm text-gray-600">Uploaded Results</p>
                    <p class="text-xs text-gray-500">This session</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-yellow-600"><?= number_format($staff_overview['active_staff'] - $staff_overview['staff_with_allocations']) ?></p>
                    <p class="text-sm text-gray-600">No Allocations</p>
                    <p class="text-xs text-gray-500">Need assignment</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Workload Distribution -->
    <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Staff Workload Distribution</h3>
        <div class="grid md:grid-cols-4 gap-4">
            <div class="text-center">
                <div class="text-3xl font-bold text-red-600"><?= number_format($workload_distribution['no_courses']) ?></div>
                <div class="text-sm text-gray-600">No Courses</div>
                <div class="text-xs text-gray-500">0 courses</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-yellow-600"><?= number_format($workload_distribution['light_load']) ?></div>
                <div class="text-sm text-gray-600">Light Load</div>
                <div class="text-xs text-gray-500">1-2 courses</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-green-600"><?= number_format($workload_distribution['moderate_load']) ?></div>
                <div class="text-sm text-gray-600">Moderate Load</div>
                <div class="text-xs text-gray-500">3-5 courses</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-red-600"><?= number_format($workload_distribution['heavy_load']) ?></div>
                <div class="text-sm text-gray-600">Heavy Load</div>
                <div class="text-xs text-gray-500">6+ courses</div>
            </div>
        </div>
    </div>

    <!-- Staff by Department -->
    <?php if (!empty($dept_staff)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Staff Distribution by Department</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Active Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">With Allocations</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Allocated</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Results Uploaded</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($dept_staff as $dept): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $dept['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['total_staff']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['active_staff']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($dept['staff_with_allocations']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['courses_allocated']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-purple-600"><?= number_format($dept['staff_uploaded_results']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Course Allocations -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-900">Staff Course Allocations</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Staff</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Levels</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students Graded</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course Codes</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($staff_allocations as $staff): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div>
                                    <div class="text-sm font-medium text-gray-900"><?= $staff['first_name'] ?> <?= $staff['last_name'] ?></div>
                                    <div class="text-sm text-gray-500"><?= $staff['staff_id'] ?></div>
                                    <div class="text-sm text-gray-500"><?= $staff['email'] ?></div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $staff['department_name'] ?: 'Not Assigned' ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $staff['courses_allocated'] > 5 ? 'text-red-600' : ($staff['courses_allocated'] > 0 ? 'text-green-600' : 'text-gray-500') ?>">
                                <?= number_format($staff['courses_allocated']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($staff['levels_teaching']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-purple-600"><?= number_format($staff['students_graded']) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-900" style="max-width: 200px;">
                                <div class="truncate" title="<?= $staff['course_codes'] ?>">
                                    <?= $staff['course_codes'] ?: 'None' ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Staff Performance -->
    <?php if (!empty($staff_performance)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Staff Performance (Results Uploaded)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students Graded</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Graded</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Score Given</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Excellence Rate</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fails Given</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($staff_performance as $staff): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $staff['first_name'] ?> <?= $staff['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $staff['staff_id'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $staff['department_name'] ?: 'Not Assigned' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= number_format($staff['students_graded']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($staff['courses_graded']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($staff['avg_score_given'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $staff['excellence_rate'] >= 30 ? 'text-green-600' : ($staff['excellence_rate'] >= 15 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($staff['excellence_rate'], 1) ?>%
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($staff['fail_grades_given']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Staff with Heavy Workload -->
    <?php if (!empty($heavy_workload_staff)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Staff with Heavy Workload</h3>
                <p class="text-sm text-red-700">Staff assigned to 6 or more courses (may need workload redistribution)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Levels Teaching</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Units</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($heavy_workload_staff as $staff): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $staff['first_name'] ?> <?= $staff['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $staff['staff_id'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $staff['department_name'] ?: 'Not Assigned' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= number_format($staff['courses_allocated']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($staff['levels_teaching']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($staff['total_units']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Staff with No Allocations -->
    <?php if (!empty($staff_no_allocations)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-yellow-50">
                <h3 class="text-lg font-semibold text-yellow-900">Staff with No Course Allocations</h3>
                <p class="text-sm text-yellow-700">Active staff members who need course assignments</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Phone</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Joined</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($staff_no_allocations as $staff): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $staff['first_name'] ?> <?= $staff['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $staff['staff_id'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $staff['department_name'] ?: 'Not Assigned' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= $staff['email'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= $staff['phone'] ?: 'N/A' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= date('M d, Y', strtotime($staff['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Recent Staff Additions -->
    <?php if (!empty($recent_staff)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Recent Staff Additions</h3>
                <p class="text-sm text-gray-600">Last 10 staff members added to the system</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Staff</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Added</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($recent_staff as $staff): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $staff['first_name'] ?> <?= $staff['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $staff['staff_id'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $staff['department_name'] ?: 'Not Assigned' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= $staff['email'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= date('M d, Y', strtotime($staff['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>