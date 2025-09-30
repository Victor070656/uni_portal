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

// Get all results grouped by session and semester
$stmt = $db->prepare("
    SELECT r.*, c.course_code, c.course_title, c.units,
           sem.semester_name, sess.session_name,
           sem.id as semester_id, sess.id as session_id
    FROM results r
    JOIN courses c ON r.course_id = c.id
    JOIN semesters sem ON r.semester_id = sem.id
    JOIN academic_sessions sess ON r.session_id = sess.id
    WHERE r.student_id = ?
    ORDER BY sess.session_name DESC, sem.id ASC, c.course_code
");
$stmt->execute([$student['id']]);
$allResults = $stmt->fetchAll();

// Group results by session and semester
$groupedResults = [];
foreach ($allResults as $result) {
    $key = $result['session_name'] . '|' . $result['semester_name'];
    $groupedResults[$key][] = $result;
}

// Calculate GPA for each semester and CGPA
$semesterGPAs = [];
$allSemesterResults = [];

foreach ($groupedResults as $key => $results) {
    list($session, $semester) = explode('|', $key);

    // Calculate semester GPA
    $gpa = calculateGPA($results);
    $semesterGPAs[$key] = [
        'gpa' => $gpa,
        'total_units' => array_sum(array_column($results, 'units')),
        'session' => $session,
        'semester' => $semester
    ];

    // Add to all results for CGPA calculation
    $allSemesterResults = array_merge($allSemesterResults, $results);
}

// Calculate CGPA
$cgpa = !empty($allSemesterResults) ? calculateGPA($allSemesterResults) : 0;

$pageTitle = 'Academic Results';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <div class="flex justify-between items-start">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 mb-2">Academic Results</h1>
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
                            <p class="text-gray-600">Current Level</p>
                            <p class="font-semibold"><?= $student['level'] ?> Level</p>
                        </div>
                    </div>
                </div>
                <div class="text-right">
                    <button onclick="window.print()" class="bg-nigeria-green text-white px-4 py-2 rounded-lg hover:bg-green-700 text-sm">
                        Print Results
                    </button>
                </div>
            </div>
        </div>

        <!-- CGPA Summary -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <div class="grid md:grid-cols-4 gap-6">
                <div class="text-center">
                    <p class="text-3xl font-bold text-nigeria-green"><?= number_format($cgpa, 2) ?></p>
                    <p class="text-gray-600 font-medium">Cumulative GPA</p>
                </div>
                <div class="text-center">
                    <p class="text-2xl font-bold text-gray-900"><?= count($groupedResults) ?></p>
                    <p class="text-gray-600">Semesters Completed</p>
                </div>
                <div class="text-center">
                    <p class="text-2xl font-bold text-gray-900"><?= array_sum(array_column($allSemesterResults, 'units')) ?></p>
                    <p class="text-gray-600">Total Units Earned</p>
                </div>
                <div class="text-center">
                    <p class="text-2xl font-bold text-gray-900"><?= count($allSemesterResults) ?></p>
                    <p class="text-gray-600">Total Courses</p>
                </div>
            </div>
        </div>

        <!-- Results by Semester -->
        <?php if (empty($groupedResults)): ?>
            <div class="bg-white rounded-lg shadow p-12 text-center">
                <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No Results Available</h3>
                <p class="text-gray-600">Your academic results will appear here once uploaded by your lecturers.</p>
            </div>
        <?php else: ?>
            <?php foreach ($groupedResults as $key => $results): ?>
                <?php
                list($session, $semester) = explode('|', $key);
                $semesterData = $semesterGPAs[$key];
                ?>
                <div class="bg-white rounded-lg shadow mb-6">
                    <div class="p-6 border-b bg-gradient-to-r from-blue-50 to-blue-100">
                        <div class="flex justify-between items-center">
                            <div>
                                <h3 class="text-xl font-bold text-gray-900"><?= $semester ?> - <?= $session ?></h3>
                                <p class="text-blue-700">Academic Session Results</p>
                            </div>
                            <div class="text-right">
                                <p class="text-2xl font-bold text-blue-800"><?= number_format($semesterData['gpa'], 2) ?></p>
                                <p class="text-blue-600 text-sm">Semester GPA</p>
                                <p class="text-blue-600 text-sm"><?= $semesterData['total_units'] ?> units</p>
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course Code</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course Title</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Units</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">CA Score</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Exam Score</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Grade</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Points</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($results as $result): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?= $result['course_code'] ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= $result['course_title'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= $result['units'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= $result['ca_score'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= $result['exam_score'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?= $result['total_score'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                                $result['grade'] === 'A' ? 'bg-green-100 text-green-800' :
                                                ($result['grade'] === 'B' ? 'bg-blue-100 text-blue-800' :
                                                ($result['grade'] === 'C' ? 'bg-yellow-100 text-yellow-800' :
                                                ($result['grade'] === 'D' ? 'bg-orange-100 text-orange-800' :
                                                ($result['grade'] === 'E' ? 'bg-red-100 text-red-800' : 'bg-red-200 text-red-900')))) ?>">
                                                <?= $result['grade'] ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= number_format(getGradePoint($result['grade']) * $result['units'], 1) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Grade Scale Reference -->
            <div class="bg-white rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Grade Scale</h3>
                <div class="grid md:grid-cols-6 gap-4 text-center text-sm">
                    <div class="bg-green-50 p-3 rounded-lg">
                        <p class="font-bold text-green-800">A</p>
                        <p class="text-green-600">70-100</p>
                        <p class="text-green-600">5.0 points</p>
                    </div>
                    <div class="bg-blue-50 p-3 rounded-lg">
                        <p class="font-bold text-blue-800">B</p>
                        <p class="text-blue-600">60-69</p>
                        <p class="text-blue-600">4.0 points</p>
                    </div>
                    <div class="bg-yellow-50 p-3 rounded-lg">
                        <p class="font-bold text-yellow-800">C</p>
                        <p class="text-yellow-600">50-59</p>
                        <p class="text-yellow-600">3.0 points</p>
                    </div>
                    <div class="bg-orange-50 p-3 rounded-lg">
                        <p class="font-bold text-orange-800">D</p>
                        <p class="text-orange-600">45-49</p>
                        <p class="text-orange-600">2.0 points</p>
                    </div>
                    <div class="bg-red-50 p-3 rounded-lg">
                        <p class="font-bold text-red-800">E</p>
                        <p class="text-red-600">40-44</p>
                        <p class="text-red-600">1.0 points</p>
                    </div>
                    <div class="bg-red-100 p-3 rounded-lg">
                        <p class="font-bold text-red-900">F</p>
                        <p class="text-red-700">0-39</p>
                        <p class="text-red-700">0.0 points</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
@media print {
    .no-print {
        display: none !important;
    }

    body {
        background: white !important;
    }

    .bg-gradient-to-r {
        background: white !important;
        border: 1px solid #000 !important;
    }
}
</style>

<?php include '../includes/dashboard-layout-footer.php'; ?>