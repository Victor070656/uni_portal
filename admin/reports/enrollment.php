<?php
// Enrollment Report

// Build filters
$where_conditions = ["1=1"];
$params = [];

if ($department_filter) {
    $where_conditions[] = "s.department_id = ?";
    $params[] = $department_filter;
}

if ($level_filter) {
    $where_conditions[] = "s.level = ?";
    $params[] = $level_filter;
}

$where_clause = implode(' AND ', $where_conditions);

// Get enrollment statistics
$stmt = $db->prepare("
    SELECT
        COUNT(*) as total_students,
        COUNT(CASE WHEN s.gender = 'Male' THEN 1 END) as male_students,
        COUNT(CASE WHEN s.gender = 'Female' THEN 1 END) as female_students,
        COUNT(CASE WHEN s.level = 100 THEN 1 END) as level_100,
        COUNT(CASE WHEN s.level = 200 THEN 1 END) as level_200,
        COUNT(CASE WHEN s.level = 300 THEN 1 END) as level_300,
        COUNT(CASE WHEN s.level = 400 THEN 1 END) as level_400,
        COUNT(CASE WHEN s.year_admitted = YEAR(CURDATE()) THEN 1 END) as new_students,
        COUNT(CASE WHEN s.is_graduated = 1 THEN 1 END) as graduated_students
    FROM students s
    WHERE NOT s.is_graduated AND $where_clause
");
$stmt->execute($params);
$enrollment_stats = $stmt->fetch();

// Get enrollment by department and level
$dept_where = $department_filter ? "WHERE d.id = ?" : "";
$dept_params = $department_filter ? [$department_filter] : [];

$stmt = $db->prepare("
    SELECT d.name as department_name, d.code as department_code,
           COUNT(s.id) as total_students,
           COUNT(CASE WHEN s.gender = 'Male' THEN 1 END) as male_count,
           COUNT(CASE WHEN s.gender = 'Female' THEN 1 END) as female_count,
           COUNT(CASE WHEN s.level = 100 THEN 1 END) as level_100,
           COUNT(CASE WHEN s.level = 200 THEN 1 END) as level_200,
           COUNT(CASE WHEN s.level = 300 THEN 1 END) as level_300,
           COUNT(CASE WHEN s.level = 400 THEN 1 END) as level_400,
           AVG(s.level) as avg_level
    FROM departments d
    LEFT JOIN students s ON d.id = s.department_id AND NOT s.is_graduated
    $dept_where
    GROUP BY d.id, d.name, d.code
    ORDER BY total_students DESC
");
$stmt->execute($dept_params);
$dept_enrollment = $stmt->fetchAll();

// Get enrollment trends by year
$stmt = $db->prepare("
    SELECT s.year_admitted,
           COUNT(*) as students_admitted,
           COUNT(CASE WHEN s.is_graduated = 1 THEN 1 END) as graduated,
           COUNT(CASE WHEN s.is_graduated = 0 THEN 1 END) as still_active
    FROM students s
    WHERE s.year_admitted >= YEAR(CURDATE()) - 10
    GROUP BY s.year_admitted
    ORDER BY s.year_admitted DESC
");
$stmt->execute();
$enrollment_trends = $stmt->fetchAll();

// Get state distribution
$stmt = $db->prepare("
    SELECT s.state_of_origin,
           COUNT(*) as student_count
    FROM students s
    WHERE NOT s.is_graduated AND $where_clause
    GROUP BY s.state_of_origin
    ORDER BY student_count DESC
    LIMIT 10
");
$stmt->execute($params);
$state_distribution = $stmt->fetchAll();

// Get course registration statistics for current session
$stmt = $db->prepare("
    SELECT c.course_code, c.course_title, c.level,
           COUNT(cr.id) as registrations,
           COUNT(CASE WHEN cr.status = 'approved' THEN 1 END) as approved,
           COUNT(CASE WHEN cr.status = 'pending' THEN 1 END) as pending,
           COUNT(CASE WHEN cr.status = 'rejected' THEN 1 END) as rejected
    FROM courses c
    LEFT JOIN course_registrations cr ON c.id = cr.course_id AND cr.session_id = ?
    " . ($department_filter ? "WHERE c.department_id = ?" : "") . "
    GROUP BY c.id, c.course_code, c.course_title, c.level
    ORDER BY registrations DESC
    LIMIT 20
");
$course_params = [$session_filter];
if ($department_filter) {
    $course_params[] = $department_filter;
}
$stmt->execute($course_params);
$course_registrations = $stmt->fetchAll();

$selected_session = null;
foreach ($sessions as $session) {
    if ($session['id'] == $session_filter) {
        $selected_session = $session;
        break;
    }
}
?>

<!-- Enrollment Report -->
<div class="space-y-6">
    <!-- Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-xl font-bold text-gray-900 mb-2">Student Enrollment Report</h2>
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

    <!-- Enrollment Summary -->
    <div class="grid md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($enrollment_stats['total_students']) ?></p>
                    <p class="text-sm text-gray-600">Total Students</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($enrollment_stats['male_students']) ?></p>
                    <p class="text-sm text-gray-600">Male Students</p>
                    <p class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['male_students'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-pink-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($enrollment_stats['female_students']) ?></p>
                    <p class="text-sm text-gray-600">Female Students</p>
                    <p class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['female_students'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($enrollment_stats['new_students']) ?></p>
                    <p class="text-sm text-gray-600">New Students</p>
                    <p class="text-xs text-gray-500">This year</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Level Distribution -->
    <div class="bg-white rounded-lg shadow p-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Student Distribution by Level</h3>
        <div class="grid md:grid-cols-4 gap-4">
            <div class="text-center">
                <div class="text-3xl font-bold text-blue-600"><?= number_format($enrollment_stats['level_100']) ?></div>
                <div class="text-sm text-gray-600">100 Level</div>
                <div class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['level_100'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-green-600"><?= number_format($enrollment_stats['level_200']) ?></div>
                <div class="text-sm text-gray-600">200 Level</div>
                <div class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['level_200'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-yellow-600"><?= number_format($enrollment_stats['level_300']) ?></div>
                <div class="text-sm text-gray-600">300 Level</div>
                <div class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['level_300'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</div>
            </div>
            <div class="text-center">
                <div class="text-3xl font-bold text-red-600"><?= number_format($enrollment_stats['level_400']) ?></div>
                <div class="text-sm text-gray-600">400 Level</div>
                <div class="text-xs text-gray-500"><?= $enrollment_stats['total_students'] > 0 ? number_format(($enrollment_stats['level_400'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%</div>
            </div>
        </div>
    </div>

    <!-- Department Enrollment -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-900">Enrollment by Department</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Male</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Female</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">100L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">200L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">300L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">400L</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Avg Level</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($dept_enrollment as $dept): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div>
                                    <div class="text-sm font-medium text-gray-900"><?= $dept['department_name'] ?></div>
                                    <div class="text-sm text-gray-500"><?= $dept['department_code'] ?></div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= number_format($dept['total_students']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['male_count']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['female_count']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_100']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_200']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_300']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($dept['level_400']) ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $dept['total_students'] > 0 ? number_format($dept['avg_level'], 1) : 'N/A' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Enrollment Trends -->
    <?php if (!empty($enrollment_trends)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Enrollment Trends by Year</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Year Admitted</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Students Admitted</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Graduated</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Still Active</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Graduation Rate</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($enrollment_trends as $trend): ?>
                            <?php $graduation_rate = $trend['students_admitted'] > 0 ? ($trend['graduated'] / $trend['students_admitted']) * 100 : 0; ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $trend['year_admitted'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($trend['students_admitted']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($trend['graduated']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($trend['still_active']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($graduation_rate, 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- State Distribution -->
    <?php if (!empty($state_distribution)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Top 10 States by Student Population</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rank</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">State</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student Count</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Percentage</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($state_distribution as $index => $state): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $index + 1 ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $state['state_of_origin'] ?: 'Not Specified' ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= number_format($state['student_count']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?= $enrollment_stats['total_students'] > 0 ? number_format(($state['student_count'] / $enrollment_stats['total_students']) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Course Registration Statistics -->
    <?php if (!empty($course_registrations)): ?>
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Top 20 Course Registrations (Current Session)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Registrations</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approved</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Pending</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rejected</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($course_registrations as $course): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>
                                        <div class="text-sm font-medium text-gray-900"><?= $course['course_code'] ?></div>
                                        <div class="text-sm text-gray-500"><?= $course['course_title'] ?></div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= $course['level'] ?>L</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= number_format($course['registrations']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-green-600"><?= number_format($course['approved']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-yellow-600"><?= number_format($course['pending']) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600"><?= number_format($course['rejected']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>