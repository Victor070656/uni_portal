<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('staff');

$db = new Database();

// Get staff info
$stmt = $db->prepare("
    SELECT s.*, d.name as department_name, d.faculty, u.email, u.last_login
    FROM staff s
    JOIN departments d ON s.department_id = d.id
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$staff = $stmt->fetch();

// Get current semester and session
$stmt = $db->prepare("SELECT * FROM semesters WHERE is_current = 1");
$stmt->execute();
$currentSemester = $stmt->fetch();

$stmt = $db->prepare("SELECT * FROM academic_sessions WHERE is_current = 1");
$stmt->execute();
$currentSession = $stmt->fetch();

// Get assigned courses
$stmt = $db->prepare("
    SELECT ca.*, c.course_code, c.course_title, c.units, c.level,
           COUNT(cr.student_id) as enrolled_students
    FROM course_allocations ca
    JOIN courses c ON ca.course_id = c.id
    LEFT JOIN course_registrations cr ON c.id = cr.course_id
        AND cr.session_id = ca.session_id AND cr.semester_id = ca.semester_id
        AND cr.status = 'approved'
    WHERE ca.staff_id = ? AND ca.session_id = ? AND ca.semester_id = ?
    GROUP BY ca.id, c.id
    ORDER BY c.course_code
");
$stmt->execute([$staff['id'], $currentSession['id'], $currentSemester['id']]);
$assignedCourses = $stmt->fetchAll();

$totalCourses = count($assignedCourses);
$totalStudents = array_sum(array_column($assignedCourses, 'enrolled_students'));

// Get recent grade uploads
$stmt = $db->prepare("
    SELECT r.*, c.course_code, c.course_title, s.first_name, s.last_name, s.matric_number
    FROM results r
    JOIN courses c ON r.course_id = c.id
    JOIN students s ON r.student_id = s.id
    WHERE r.uploaded_by = ?
    ORDER BY r.uploaded_at DESC
    LIMIT 10
");
$stmt->execute([$staff['id']]);
$recentGrades = $stmt->fetchAll();

// Get courses needing grade upload
$stmt = $db->prepare("
    SELECT c.id, c.course_code, c.course_title,
           COUNT(DISTINCT cr.student_id) as enrolled_count,
           COUNT(DISTINCT r.student_id) as graded_count
    FROM course_allocations ca
    JOIN courses c ON ca.course_id = c.id
    JOIN course_registrations cr ON c.id = cr.course_id
        AND cr.session_id = ca.session_id AND cr.semester_id = ca.semester_id
        AND cr.status = 'approved'
    LEFT JOIN results r ON c.id = r.course_id AND cr.student_id = r.student_id
        AND r.session_id = ca.session_id AND r.semester_id = ca.semester_id
    WHERE ca.staff_id = ? AND ca.session_id = ? AND ca.semester_id = ?
    GROUP BY c.id, c.course_code, c.course_title
    HAVING enrolled_count > graded_count
    ORDER BY c.course_code
");
$stmt->execute([$staff['id'], $currentSession['id'], $currentSemester['id']]);
$coursesNeedingGrades = $stmt->fetchAll();

$pageTitle = 'Staff Dashboard';
include '../includes/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Welcome Section -->
        <div class="bg-gradient-to-r from-green-600 to-green-800 rounded-lg shadow-lg p-6 text-white mb-6">
            <h1 class="text-2xl font-bold mb-2">Welcome back, Dr. <?= $staff['first_name'] ?>!</h1>
            <div class="grid md:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-green-100">Staff ID</p>
                    <p class="font-semibold"><?= $staff['staff_id'] ?></p>
                </div>
                <div>
                    <p class="text-green-100">Department</p>
                    <p class="font-semibold"><?= $staff['department_name'] ?></p>
                </div>
                <div>
                    <p class="text-green-100">Designation</p>
                    <p class="font-semibold"><?= $staff['designation'] ?? 'Lecturer' ?></p>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="grid md:grid-cols-4 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= $totalCourses ?></p>
                        <p class="text-gray-600">Assigned Courses</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= $totalStudents ?></p>
                        <p class="text-gray-600">Total Students</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= count($coursesNeedingGrades) ?></p>
                        <p class="text-gray-600">Pending Grades</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= count($recentGrades) ?></p>
                        <p class="text-gray-600">Recent Uploads</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white rounded-lg shadow mb-6">
            <div class="p-6 border-b">
                <h3 class="text-lg font-semibold text-gray-900">Quick Actions</h3>
            </div>
            <div class="p-6">
                <div class="grid md:grid-cols-4 gap-4">
                    <a href="upload-grades.php" class="bg-blue-50 hover:bg-blue-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-blue-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-blue-900">Upload Grades</p>
                    </a>

                    <a href="my-courses.php" class="bg-green-50 hover:bg-green-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-green-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-green-900">My Courses</p>
                    </a>

                    <a href="student-list.php" class="bg-purple-50 hover:bg-purple-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-purple-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-purple-900">Student Lists</p>
                    </a>

                    <a href="attendance.php" class="bg-orange-50 hover:bg-orange-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-orange-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-orange-900">Attendance</p>
                    </a>
                </div>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <!-- Assigned Courses -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Assigned Courses</h3>
                    <p class="text-sm text-gray-600"><?= $currentSemester['semester_name'] ?> <?= $currentSession['session_name'] ?></p>
                </div>
                <div class="p-6">
                    <?php if (empty($assignedCourses)): ?>
                        <div class="text-center py-4">
                            <p class="text-gray-500">No courses assigned yet</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($assignedCourses as $course): ?>
                                <div class="border rounded-lg p-4 hover:bg-gray-50">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <h4 class="font-semibold text-gray-900"><?= $course['course_code'] ?></h4>
                                            <p class="text-gray-700 mb-1"><?= $course['course_title'] ?></p>
                                            <div class="flex items-center space-x-4 text-sm text-gray-600">
                                                <span><?= $course['units'] ?> units</span>
                                                <span><?= $course['level'] ?> Level</span>
                                                <span><?= $course['enrolled_students'] ?> students</span>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <a href="upload-grades.php?course_id=<?= $course['course_id'] ?>" class="text-blue-600 hover:text-blue-800 text-sm">
                                                Manage →
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Courses Needing Grades -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Courses Needing Grades</h3>
                </div>
                <div class="p-6">
                    <?php if (empty($coursesNeedingGrades)): ?>
                        <div class="text-center py-4">
                            <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-2">
                                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <p class="text-gray-500">All grades uploaded!</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($coursesNeedingGrades as $course): ?>
                                <div class="flex justify-between items-center p-3 bg-yellow-50 border border-yellow-200 rounded-lg">
                                    <div>
                                        <p class="font-medium text-gray-900"><?= $course['course_code'] ?></p>
                                        <p class="text-sm text-gray-600"><?= $course['course_title'] ?></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm text-yellow-800">
                                            <?= $course['graded_count'] ?>/<?= $course['enrolled_count'] ?> graded
                                        </p>
                                        <a href="upload-grades.php?course_id=<?= $course['id'] ?>" class="text-yellow-700 hover:text-yellow-900 text-sm font-medium">
                                            Upload →
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Grade Uploads -->
        <?php if (!empty($recentGrades)): ?>
            <div class="mt-6 bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Recent Grade Uploads</h3>
                </div>
                <div class="p-6">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Score</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Grade</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($recentGrades as $grade): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">
                                                    <?= $grade['first_name'] ?> <?= $grade['last_name'] ?>
                                                </p>
                                                <p class="text-sm text-gray-500"><?= $grade['matric_number'] ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <p class="text-sm font-medium text-gray-900"><?= $grade['course_code'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $grade['course_title'] ?></p>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <p class="text-sm text-gray-900"><?= $grade['total_score'] ?>%</p>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                                $grade['grade'] === 'A' ? 'bg-green-100 text-green-800' :
                                                ($grade['grade'] === 'B' ? 'bg-blue-100 text-blue-800' :
                                                ($grade['grade'] === 'C' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800')) ?>">
                                                <?= $grade['grade'] ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= date('M d, Y', strtotime($grade['uploaded_at'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>