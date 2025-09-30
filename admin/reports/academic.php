<?php
// Academic Performance Report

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

// Get overall academic statistics
$stmt = $db->prepare("
    SELECT
        COUNT(DISTINCT r.student_id) as students_with_results,
        COUNT(r.id) as total_results,
        AVG(r.total_score) as avg_total_score,
        AVG(r.gpa_points) as avg_gpa,
        COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) as excellent_grades,
        COUNT(CASE WHEN r.grade IN ('C', 'D') THEN 1 END) as good_grades,
        COUNT(CASE WHEN r.grade = 'E' THEN 1 END) as pass_grades,
        COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as fail_grades
    FROM results r
    JOIN students s ON r.student_id = s.id
    JOIN courses c ON r.course_id = c.id
    JOIN departments d ON s.department_id = d.id
    WHERE r.session_id = ? AND $where_clause
");
$stmt->execute($params);
$academic_stats = $stmt->fetch();

// Get performance by department
$stmt = $db->prepare("
    SELECT d.name as department_name,
           COUNT(DISTINCT r.student_id) as students_with_results,
           COUNT(r.id) as total_results,
           AVG(r.total_score) as avg_score,
           AVG(r.gpa_points) as avg_gpa,
           COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) as excellent_count,
           COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as fail_count,
           (COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) / COUNT(r.id) * 100) as excellence_rate,
           (COUNT(CASE WHEN r.grade = 'F' THEN 1 END) / COUNT(r.id) * 100) as failure_rate
    FROM departments d
    JOIN students s ON d.id = s.department_id
    JOIN results r ON s.id = r.student_id
    JOIN courses c ON r.course_id = c.id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY d.id, d.name
    HAVING total_results > 0
    ORDER BY avg_gpa DESC
");
$stmt->execute($params);
$dept_performance = $stmt->fetchAll();

// Get performance by course level
$stmt = $db->prepare("
    SELECT c.level,
           COUNT(r.id) as total_results,
           AVG(r.total_score) as avg_score,
           AVG(r.gpa_points) as avg_gpa,
           COUNT(CASE WHEN r.grade IN ('A', 'B') THEN 1 END) as excellent_count,
           COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as fail_count
    FROM results r
    JOIN courses c ON r.course_id = c.id
    JOIN students s ON r.student_id = s.id
    JOIN departments d ON s.department_id = d.id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY c.level
    ORDER BY c.level
");
$stmt->execute($params);
$level_performance = $stmt->fetchAll();

// Get top performing students
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name, s.level,
           AVG(r.gpa_points) as avg_gpa,
           COUNT(r.id) as courses_taken,
           SUM(CASE WHEN r.grade IN ('A', 'B') THEN 1 ELSE 0 END) as excellent_grades
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN results r ON s.id = r.student_id
    JOIN courses c ON r.course_id = c.id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY s.id, s.matric_number, s.first_name, s.last_name, d.name, s.level
    HAVING courses_taken >= 3
    ORDER BY avg_gpa DESC
    LIMIT 20
");
$stmt->execute($params);
$top_students = $stmt->fetchAll();

// Get courses with highest failure rates
$stmt = $db->prepare("
    SELECT c.course_code, c.course_title, c.level, d.name as department_name,
           COUNT(r.id) as total_students,
           COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as failed_students,
           (COUNT(CASE WHEN r.grade = 'F' THEN 1 END) / COUNT(r.id) * 100) as failure_rate,
           AVG(r.total_score) as avg_score
    FROM courses c
    JOIN departments d ON c.department_id = d.id
    JOIN results r ON c.id = r.course_id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY c.id, c.course_code, c.course_title, c.level, d.name
    HAVING total_students >= 10
    ORDER BY failure_rate DESC
    LIMIT 15
");
$stmt->execute($params);
$challenging_courses = $stmt->fetchAll();

// Get grade distribution
$stmt = $db->prepare("
    SELECT r.grade,
           COUNT(r.id) as count,
           (COUNT(r.id) / (SELECT COUNT(*) FROM results WHERE session_id = ?) * 100) as percentage
    FROM results r
    JOIN students s ON r.student_id = s.id
    JOIN courses c ON r.course_id = c.id
    JOIN departments d ON s.department_id = d.id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY r.grade
    ORDER BY
        CASE r.grade
            WHEN 'A' THEN 1
            WHEN 'B' THEN 2
            WHEN 'C' THEN 3
            WHEN 'D' THEN 4
            WHEN 'E' THEN 5
            WHEN 'F' THEN 6
        END
");
$grade_params = array_merge([$session_filter], $params);
$stmt->execute($grade_params);
$grade_distribution = $stmt->fetchAll();

// Get students at risk (low GPA)
$stmt = $db->prepare("
    SELECT s.matric_number, s.first_name, s.last_name, d.name as department_name, s.level,
           AVG(r.gpa_points) as avg_gpa,
           COUNT(r.id) as courses_taken,
           COUNT(CASE WHEN r.grade = 'F' THEN 1 END) as failed_courses
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN results r ON s.id = r.student_id
    JOIN courses c ON r.course_id = c.id
    WHERE r.session_id = ? AND $where_clause
    GROUP BY s.id, s.matric_number, s.first_name, s.last_name, d.name, s.level
    HAVING courses_taken >= 3 AND avg_gpa < 2.0
    ORDER BY avg_gpa ASC
    LIMIT 20
");
$stmt->execute($params);
$at_risk_students = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- Academic Performance Report -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">Academic Performance Report</h2>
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

    <!-- Academic Summary -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($academic_stats['students_with_results']) ?></p>
                    <p class="text-sm text-gray-600">Students with Results</p>
                    <p class="text-xs text-gray-500"><?= number_format($academic_stats['total_results']) ?> total results</p>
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
                    <p class="text-2xl font-bold text-green-600"><?= number_format($academic_stats['avg_gpa'], 2) ?></p>
                    <p class="text-sm text-gray-600">Average GPA</p>
                    <p class="text-xs text-gray-500">Out of 5.0</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-yellow-600"><?= number_format($academic_stats['excellent_grades']) ?></p>
                    <p class="text-sm text-gray-600">Excellent Grades (A, B)</p>
                    <p class="text-xs text-gray-500"><?= $academic_stats['total_results'] > 0 ? number_format(($academic_stats['excellent_grades'] / $academic_stats['total_results']) * 100, 1) : 0 ?>%</p>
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
                    <p class="text-2xl font-bold text-red-600"><?= number_format($academic_stats['fail_grades']) ?></p>
                    <p class="text-sm text-gray-600">Failed Grades (F)</p>
                    <p class="text-xs text-gray-500"><?= $academic_stats['total_results'] > 0 ? number_format(($academic_stats['fail_grades'] / $academic_stats['total_results']) * 100, 1) : 0 ?>%</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Grade Distribution -->
    <?php if (!empty($grade_distribution)): ?>
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Grade Distribution</h3>
            <div class="grid md:grid-cols-6 gap-4">
                <?php foreach ($grade_distribution as $grade): ?>
                    <div class="text-center">
                        <div class="text-3xl font-bold <?php
                            switch($grade['grade']) {
                                case 'A': echo 'text-green-600'; break;
                                case 'B': echo 'text-blue-600'; break;
                                case 'C': echo 'text-yellow-600'; break;
                                case 'D': echo 'text-orange-600'; break;
                                case 'E': echo 'text-purple-600'; break;
                                case 'F': echo 'text-red-600'; break;
                                default: echo 'text-gray-600'; break;
                            }
                        ?>"><?= number_format($grade['count']) ?></div>
                        <div class="text-lg font-semibold text-gray-700">Grade <?= $grade['grade'] ?></div>
                        <div class="text-sm text-gray-500"><?= number_format($grade['percentage'], 1) ?>%</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Performance by Level -->
    <?php if (!empty($level_performance)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Performance by Course Level</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Results</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Average Score</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Average GPA</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Excellent (A, B)</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failed (F)</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($level_performance as $level): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $level['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($level['total_results']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($level['avg_score'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $level['avg_gpa'] >= 3.5 ? 'text-green-600' : ($level['avg_gpa'] >= 2.5 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($level['avg_gpa'], 2) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($level['excellent_count']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($level['fail_count']) ?></td>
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
                <h3 class="text-lg font-semibold text-gray-900">Performance by Department</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Results</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg GPA</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Excellence Rate</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failure Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($dept_performance as $index => $dept): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $index + 1 ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $dept['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['students_with_results']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['total_results']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $dept['avg_gpa'] >= 3.5 ? 'text-green-600' : ($dept['avg_gpa'] >= 2.5 ? 'text-yellow-600' : 'text-red-600') ?>">
                                    <?= number_format($dept['avg_gpa'], 2) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($dept['excellence_rate'], 1) ?>%</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($dept['failure_rate'], 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Top Performing Students -->
    <?php if (!empty($top_students)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Top 20 Performing Students</h3>
                <p class="text-sm text-gray-600">Students with 3+ courses only</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">GPA</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Taken</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Excellent Grades</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($top_students as $index => $student): ?>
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
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-green-600"><?= number_format($student['avg_gpa'], 2) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($student['courses_taken']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($student['excellent_grades']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Challenging Courses -->
    <?php if (!empty($challenging_courses)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Most Challenging Courses</h3>
                <p class="text-sm text-gray-600">Courses with highest failure rates (10+ students only)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failed Students</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failure Rate</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Score</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($challenging_courses as $course): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $course['course_code'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $course['course_title'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $course['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $course['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($course['total_students']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($course['failed_students']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium <?= $course['failure_rate'] > 30 ? 'text-red-600' : ($course['failure_rate'] > 15 ? 'text-yellow-600' : 'text-green-600') ?>">
                                    <?= number_format($course['failure_rate'], 1) ?>%
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($course['avg_score'], 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Students at Risk -->
    <?php if (!empty($at_risk_students)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-red-50">
                <h3 class="text-lg font-semibold text-red-900">Students at Academic Risk</h3>
                <p class="text-sm text-red-700">Students with GPA below 2.0 (3+ courses taken)</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">GPA</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Courses Taken</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failed Courses</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($at_risk_students as $student): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $student['first_name'] ?> <?= $student['last_name'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $student['matric_number'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['department_name'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $student['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?= number_format($student['avg_gpa'], 2) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($student['courses_taken']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($student['failed_courses']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>