<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('student');

$db = new Database();

// Get student info
$stmt = $db->prepare("
    SELECT s.*, d.name as department_name, d.faculty,
           u.email, u.last_login
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get current semester
$stmt = $db->prepare("SELECT * FROM semesters WHERE is_current = 1");
$stmt->execute();
$currentSemester = $stmt->fetch();

// Get current session
$stmt = $db->prepare("SELECT * FROM academic_sessions WHERE is_current = 1");
$stmt->execute();
$currentSession = $stmt->fetch();

// Get registered courses for current semester
$stmt = $db->prepare("
    SELECT c.course_code, c.course_title, c.units, cr.status
    FROM course_registrations cr
    JOIN courses c ON cr.course_id = c.id
    WHERE cr.student_id = ? AND cr.semester_id = ? AND cr.session_id = ?
    ORDER BY c.course_code
");
$stmt->execute([$student['id'], $currentSemester['id'], $currentSession['id']]);
$registeredCourses = $stmt->fetchAll();

$totalUnits = array_sum(array_column($registeredCourses, 'units'));

// Get recent results
$stmt = $db->prepare("
    SELECT c.course_code, c.course_title, r.total_score, r.grade, r.uploaded_at,
           s.semester_name, sess.session_name
    FROM results r
    JOIN courses c ON r.course_id = c.id
    JOIN semesters s ON r.semester_id = s.id
    JOIN academic_sessions sess ON r.session_id = sess.id
    WHERE r.student_id = ?
    ORDER BY r.uploaded_at DESC
    LIMIT 5
");
$stmt->execute([$student['id']]);
$recentResults = $stmt->fetchAll();

// Calculate current GPA if results exist
$currentGPA = 0;
if (!empty($recentResults)) {
    $stmt = $db->prepare("
        SELECT c.units, r.grade
        FROM results r
        JOIN courses c ON r.course_id = c.id
        WHERE r.student_id = ? AND r.semester_id = ? AND r.session_id = ?
    ");
    $stmt->execute([$student['id'], $currentSemester['id'], $currentSession['id']]);
    $currentResults = $stmt->fetchAll();

    if (!empty($currentResults)) {
        $currentGPA = calculateGPA($currentResults);
    }
}

// Get payment status
$stmt = $db->prepare("
    SELECT pc.name, sp.amount_due, sp.amount_paid, sp.payment_status
    FROM student_payments sp
    JOIN payment_categories pc ON sp.payment_category_id = pc.id
    WHERE sp.student_id = ? AND sp.session_id = ?
    ORDER BY sp.created_at DESC
    LIMIT 3
");
$stmt->execute([$student['id'], $currentSession['id']]);
$payments = $stmt->fetchAll();

$pageTitle = 'Student Dashboard';
include '../includes/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Welcome Section -->
        <div class="bg-gradient-to-r from-blue-600 to-blue-800 rounded-lg shadow-lg p-6 text-white mb-6">
            <h1 class="text-2xl font-bold mb-2">Welcome back, <?= $student['first_name'] ?>!</h1>
            <div class="grid md:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-blue-100">Matric Number</p>
                    <p class="font-semibold"><?= $student['matric_number'] ?></p>
                </div>
                <div>
                    <p class="text-blue-100">Department</p>
                    <p class="font-semibold"><?= $student['department_name'] ?></p>
                </div>
                <div>
                    <p class="text-blue-100">Current Level</p>
                    <p class="font-semibold"><?= $student['level'] ?> Level</p>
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
                        <p class="text-2xl font-bold text-gray-900"><?= count($registeredCourses) ?></p>
                        <p class="text-gray-600">Registered Courses</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= $totalUnits ?></p>
                        <p class="text-gray-600">Total Units</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($currentGPA, 2) ?></p>
                        <p class="text-gray-600">Current GPA</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 0h10a2 2 0 002-2v-2M7 15a2 2 0 100-4 2 2 0 000 4z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= count($payments) ?></p>
                        <p class="text-gray-600">Payment Items</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <!-- Quick Actions -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Quick Actions</h3>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 gap-4">
                        <a href="course-registration.php" class="bg-blue-50 hover:bg-blue-100 p-4 rounded-lg text-center transition-colors">
                            <div class="w-8 h-8 bg-blue-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                </svg>
                            </div>
                            <p class="text-sm font-medium text-blue-900">Register Courses</p>
                        </a>

                        <a href="results.php" class="bg-green-50 hover:bg-green-100 p-4 rounded-lg text-center transition-colors">
                            <div class="w-8 h-8 bg-green-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                                </svg>
                            </div>
                            <p class="text-sm font-medium text-green-900">Check Results</p>
                        </a>

                        <a href="payments.php" class="bg-purple-50 hover:bg-purple-100 p-4 rounded-lg text-center transition-colors">
                            <div class="w-8 h-8 bg-purple-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                                </svg>
                            </div>
                            <p class="text-sm font-medium text-purple-900">View Payments</p>
                        </a>

                        <a href="profile.php" class="bg-orange-50 hover:bg-orange-100 p-4 rounded-lg text-center transition-colors">
                            <div class="w-8 h-8 bg-orange-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                            </div>
                            <p class="text-sm font-medium text-orange-900">Profile</p>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Registered Courses -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Current Semester Courses</h3>
                    <p class="text-sm text-gray-600"><?= $currentSemester['semester_name'] ?> <?= $currentSession['session_name'] ?></p>
                </div>
                <div class="p-6">
                    <?php if (empty($registeredCourses)): ?>
                        <div class="text-center py-4">
                            <p class="text-gray-500">No courses registered yet</p>
                            <a href="course-registration.php" class="text-blue-600 hover:text-blue-800 text-sm mt-2 inline-block">
                                Register for courses →
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($registeredCourses as $course): ?>
                                <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                                    <div>
                                        <p class="font-medium text-gray-900"><?= $course['course_code'] ?></p>
                                        <p class="text-sm text-gray-600"><?= $course['course_title'] ?></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-medium text-gray-900"><?= $course['units'] ?> units</p>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                            $course['status'] === 'approved' ? 'bg-green-100 text-green-800' :
                                            ($course['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                                            <?= ucfirst($course['status']) ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Results & Payment Status -->
        <div class="grid lg:grid-cols-2 gap-6 mt-6">
            <!-- Recent Results -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Recent Results</h3>
                </div>
                <div class="p-6">
                    <?php if (empty($recentResults)): ?>
                        <p class="text-gray-500 text-center py-4">No results available yet</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($recentResults as $result): ?>
                                <div class="flex justify-between items-center p-3 border rounded-lg">
                                    <div>
                                        <p class="font-medium text-gray-900"><?= $result['course_code'] ?></p>
                                        <p class="text-sm text-gray-600"><?= $result['semester_name'] ?> <?= $result['session_name'] ?></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-medium text-gray-900"><?= $result['total_score'] ?>%</p>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                            $result['grade'] === 'A' ? 'bg-green-100 text-green-800' :
                                            ($result['grade'] === 'B' ? 'bg-blue-100 text-blue-800' :
                                            ($result['grade'] === 'C' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800')) ?>">
                                            <?= $result['grade'] ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-4 text-center">
                            <a href="results.php" class="text-blue-600 hover:text-blue-800 text-sm">
                                View all results →
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment Status -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Payment Status</h3>
                    <p class="text-sm text-gray-600"><?= $currentSession['session_name'] ?> Session</p>
                </div>
                <div class="p-6">
                    <?php if (empty($payments)): ?>
                        <p class="text-gray-500 text-center py-4">No payment records found</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($payments as $payment): ?>
                                <div class="flex justify-between items-center p-3 border rounded-lg">
                                    <div>
                                        <p class="font-medium text-gray-900"><?= $payment['name'] ?></p>
                                        <p class="text-sm text-gray-600"><?= formatCurrency($payment['amount_paid']) ?> / <?= formatCurrency($payment['amount_due']) ?></p>
                                    </div>
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?=
                                        $payment['payment_status'] === 'completed' ? 'bg-green-100 text-green-800' :
                                        ($payment['payment_status'] === 'partial' ? 'bg-yellow-100 text-yellow-800' : 'bg-red-100 text-red-800') ?>">
                                        <?= ucfirst($payment['payment_status']) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-4 text-center">
                            <a href="payments.php" class="text-blue-600 hover:text-blue-800 text-sm">
                                View all payments →
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>