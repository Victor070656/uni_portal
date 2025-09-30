<?php
// Attendance Report

// Build filters
$where_conditions = ["1=1"];
$params = [$session_filter];

if ($department_filter) {
    $where_conditions[] = "d.id = ?";
    $params[] = $department_filter;
}

if ($level_filter) {
    $where_conditions[] = "c.level = ?";
    $params[] = $level_filter;
}

$where_clause = implode(' AND ', $where_conditions);

// Get attendance overview
$stmt = $db->prepare("
    SELECT
        COUNT(DISTINCT a.student_id) as students_with_attendance,
        AVG(a.attendance_percentage) as avg_attendance,
        COUNT(CASE WHEN a.attendance_percentage >= 75 THEN 1 END) as students_above_75,
        COUNT(CASE WHEN a.attendance_percentage < 75 AND a.attendance_percentage >= 50 THEN 1 END) as students_50_75,
        COUNT(CASE WHEN a.attendance_percentage < 50 THEN 1 END) as students_below_50,
        SUM(a.total_classes) as total_classes_conducted,
        SUM(a.classes_attended) as total_classes_attended
    FROM attendance a
    JOIN students s ON a.student_id = s.id
    JOIN courses c ON a.course_id = c.id
    JOIN departments d ON s.department_id = d.id
    WHERE a.session_id = ? AND $where_clause
");
$stmt->execute($params);
$attendance_overview = $stmt->fetch();

// Get attendance by department
$stmt = $db->prepare("
    SELECT d.name as department_name,
           COUNT(DISTINCT a.student_id) as students,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(CASE WHEN a.attendance_percentage >= 75 THEN 1 END) as students_above_75,
           COUNT(CASE WHEN a.attendance_percentage < 75 THEN 1 END) as students_below_75,
           SUM(a.total_classes) as total_classes,
           SUM(a.classes_attended) as classes_attended
    FROM departments d
    JOIN students s ON d.id = s.department_id
    JOIN attendance a ON s.id = a.student_id
    JOIN courses c ON a.course_id = c.id
    WHERE a.session_id = ? AND $where_clause
    GROUP BY d.id, d.name
    ORDER BY avg_attendance DESC
");
$stmt->execute($params);
$dept_attendance = $stmt->fetchAll();

// Get attendance by course level
$stmt = $db->prepare("
    SELECT c.level,
           COUNT(DISTINCT a.student_id) as students,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(CASE WHEN a.attendance_percentage >= 75 THEN 1 END) as students_above_75,
           COUNT(CASE WHEN a.attendance_percentage < 75 THEN 1 END) as students_below_75
    FROM attendance a
    JOIN courses c ON a.course_id = c.id
    JOIN students s ON a.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    WHERE a.session_id = ? AND $where_clause
    GROUP BY c.level
    ORDER BY c.level
");
$stmt->execute($params);
$level_attendance = $stmt->fetchAll();

// Get courses with poor attendance
$stmt = $db->prepare("
    SELECT c.course_code, c.course_title, c.level, d.name as department_name,
           COUNT(a.student_id) as students_enrolled,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(CASE WHEN a.attendance_percentage < 75 THEN 1 END) as students_below_75,
           (COUNT(CASE WHEN a.attendance_percentage < 75 THEN 1 END) / COUNT(a.student_id) * 100) as poor_attendance_rate
    FROM courses c
    JOIN departments d ON c.department_id = d.id
    JOIN attendance a ON c.id = a.course_id
    JOIN students s ON a.student_id = s.id
    WHERE a.session_id = ? AND $where_clause
    GROUP BY c.id, c.course_code, c.course_title, c.level, d.name
    HAVING students_enrolled >= 5
    ORDER BY poor_attendance_rate DESC
    LIMIT 15
");
$stmt->execute($params);
$poor_attendance_courses = $stmt->fetchAll();

// Get students with poor attendance
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name, s.level,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(a.course_id) as courses_tracked,
           COUNT(CASE WHEN a.attendance_percentage < 75 THEN 1 END) as courses_below_75
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN attendance a ON s.id = a.student_id
    JOIN courses c ON a.course_id = c.id
    WHERE a.session_id = ? AND $where_clause
    GROUP BY s.id, s.matric_number, s.first_name, s.last_name, d.name, s.level
    HAVING courses_tracked >= 2 AND avg_attendance < 75
    ORDER BY avg_attendance ASC
    LIMIT 20
");
$stmt->execute($params);
$poor_attendance_students = $stmt->fetchAll();

// Get attendance trends by month (based on when attendance was recorded)
$stmt = $db->prepare("
    SELECT DATE_FORMAT(a.updated_at, '%Y-%m') as month,
           DATE_FORMAT(a.updated_at, '%M %Y') as month_name,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(DISTINCT a.student_id) as students_tracked
    FROM attendance a
    JOIN students s ON a.student_id = s.id
    JOIN courses c ON a.course_id = c.id
    JOIN departments d ON s.department_id = d.id
    WHERE a.session_id = ? AND a.updated_at IS NOT NULL AND $where_clause
    GROUP BY DATE_FORMAT(a.updated_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");
$stmt->execute($params);
$attendance_trends = $stmt->fetchAll();

// Get best attending students
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name, s.level,
           AVG(a.attendance_percentage) as avg_attendance,
           COUNT(a.course_id) as courses_tracked,
           COUNT(CASE WHEN a.attendance_percentage >= 90 THEN 1 END) as excellent_attendance_courses
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN attendance a ON s.id = a.student_id
    JOIN courses c ON a.course_id = c.id
    WHERE a.session_id = ? AND $where_clause
    GROUP BY s.id, s.matric_number, s.first_name, s.last_name, d.name, s.level
    HAVING courses_tracked >= 3 AND avg_attendance >= 85
    ORDER BY avg_attendance DESC
    LIMIT 15
");
$stmt->execute($params);
$excellent_attendance_students = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- Attendance Report -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">Attendance Report</h2>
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

    <!-- Attendance Overview -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($attendance_overview['students_with_attendance']) ?></p>
                    <p class="text-sm text-gray-600">Students Tracked</p>
                    <p class="text-xs text-gray-500"><?= number_format($attendance_overview['total_classes_conducted']) ?> classes total</p>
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
                    <p class="text-2xl font-bold text-green-600"><?= number_format($attendance_overview['avg_attendance'], 1) ?>%</p>
                    <p class="text-sm text-gray-600">Average Attendance</p>
                    <p class="text-xs text-gray-500">Overall average</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-yellow-600"><?= number_format($attendance_overview['students_above_75']) ?></p>
                    <p class="text-sm text-gray-600">Above 75%</p>
                    <p class="text-xs text-gray-500">Eligible for exams</p>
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
                    <p class="text-2xl font-bold text-red-600"><?= number_format($attendance_overview['students_below_50']) ?></p>
                    <p class="text-sm text-gray-600">Below 50%</p>
                    <p class="text-xs text-gray-500">Critical attendance</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Attendance Distribution -->
    <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Attendance Distribution</h3>
        <div class="grid md:grid-cols-3 gap-4">
            <div class="text-center">
                <div class="text-3xl font-bold text-green-600"><?= number_format($attendance_overview['students_above_75']) ?></div>
                <div class="text-sm text-gray-600">Above 75% (Good)</div>
                <div class="text-xs text-gray-500"><?= $attendance_overview['students_with_attendance'] > 0 ? number_format(($attendance_overview['students_above_75'] / $attendance_overview['students_with_attendance']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-yellow-600"><?= number_format($attendance_overview['students_50_75']) ?></div>
                <div class="text-sm text-gray-600">50-75% (Fair)</div>
                <div class="text-xs text-gray-500"><?= $attendance_overview['students_with_attendance'] > 0 ? number_format(($attendance_overview['students_50_75'] / $attendance_overview['students_with_attendance']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-red-600"><?= number_format($attendance_overview['students_below_50']) ?></div>
                <div class="text-sm text-gray-600">Below 50% (Poor)</div>
                <div class="text-xs text-gray-500"><?= $attendance_overview['students_with_attendance'] > 0 ? number_format(($attendance_overview['students_below_50'] / $attendance_overview['students_with_attendance']) * 100, 1) : 0 ?>%</div>
            </div>
        </div>
    </div>

    <!-- Attendance by Department -->
    <?php if (!empty($dept_attendance)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Attendance by Department</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Attendance</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Above 75%</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Below 75%</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Classes Attended</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($dept_attendance as $dept): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $dept['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['students']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $dept['avg_attendance'] >= 75 ? 'text-green-600' : ($dept['avg_attendance'] >= 50 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($dept['avg_attendance'], 1) ?>%
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($dept['students_above_75']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($dept['students_below_75']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['classes_attended']) ?>/<?= number_format($dept['total_classes']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Attendance by Level -->
    <?php if (!empty($level_attendance)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Attendance by Student Level</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Average Attendance</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Above 75%</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Below 75%</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Compliance Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($level_attendance as $level): ?>
                            <?php $compliance_rate = $level['students'] > 0 ? ($level['students_above_75'] / $level['students']) * 100 : 0; ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $level['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($level['students']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $level['avg_attendance'] >= 75 ? 'text-green-600' : ($level['avg_attendance'] >= 50 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($level['avg_attendance'], 1) ?>%
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($level['students_above_75']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($level['students_below_75']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $compliance_rate >= 80 ? 'text-green-600' : ($compliance_rate >= 60 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($compliance_rate, 1) ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Courses with Poor Attendance -->
    <?php if (!empty($poor_attendance_courses)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Courses with Poor Attendance</h3>
                <p class="text-sm text-red-700">Courses with highest percentage of students below 75% attendance</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Attendance</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Below 75%</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Poor Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($poor_attendance_courses as $course): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $course['course_code'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $course['course_title'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $course['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $course['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($course['students_enrolled']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-red-600"><?= number_format($course['avg_attendance'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($course['students_below_75']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= number_format($course['poor_attendance_rate'], 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Students with Excellent Attendance -->
    <?php if (!empty($excellent_attendance_students)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-green-50">
                <h3 class="text-lg font-semibold text-green-900">Students with Excellent Attendance</h3>
                <p class="text-sm text-green-700">Students with 85%+ average attendance (3+ courses)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Attendance</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Tracked</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Excellent (90%+)</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($excellent_attendance_students as $index => $student): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $index + 1 ?></td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $student['first_name'] ?> <?= $student['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $student['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-green-600"><?= number_format($student['avg_attendance'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($student['courses_tracked']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($student['excellent_attendance_courses']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Students with Poor Attendance -->
    <?php if (!empty($poor_attendance_students)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Students with Poor Attendance</h3>
                <p class="text-sm text-red-700">Students with less than 75% average attendance (requires intervention)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Attendance</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Tracked</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Below 75%</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($poor_attendance_students as $student): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $student['first_name'] ?> <?= $student['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $student['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= number_format($student['avg_attendance'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($student['courses_tracked']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($student['courses_below_75']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Attendance Trends -->
    <?php if (!empty($attendance_trends)): ?>
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Attendance Trends by Month</h3>
            <div class="space-y-4">
                <?php
                $max_attendance = max(array_column($attendance_trends, 'avg_attendance'));
                foreach ($attendance_trends as $trend):
                    $percentage = $max_attendance > 0 ? ($trend['avg_attendance'] / $max_attendance) * 100 : 0;
                ?>
                    <div class="flex items-center">
                        <div class="w-24 text-sm text-gray-600"><?= $trend['month_name'] ?></div>
                        <div class="flex-1 mx-4">
                            <div class="bg-gray-200 rounded-full h-4">
                                <div class="<?= $trend['avg_attendance'] >= 75 ? 'bg-green-600' : ($trend['avg_attendance'] >= 50 ? 'bg-yellow-600' : 'bg-red-600') ?> h-4 rounded-full" style="width: <?= $percentage ?>%"></div>
                            </div>
                        </div>
                        <div class="w-32 text-sm text-gray-900 text-right">
                            <?= number_format($trend['avg_attendance'], 1) ?>%
                            <span class="text-xs text-gray-500">(<?= $trend['students_tracked'] ?> students)</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>