<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

requireRole('staff');

$db = new Database();
$success = '';
$error = '';

// Get staff info
$stmt = $db->prepare("SELECT * FROM staff WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$staff = $stmt->fetch();

if (!$staff) {
    die("Error: Staff record not found. Please contact the administrator.");
}

// Get current semester and session
$stmt = $db->prepare("SELECT * FROM semesters WHERE is_current = 1");
$stmt->execute();
$currentSemester = $stmt->fetch();

if (!$currentSemester) {
    die("Error: No active semester found. Please contact the administrator.");
}

$stmt = $db->prepare("SELECT * FROM academic_sessions WHERE is_current = 1");
$stmt->execute();
$currentSession = $stmt->fetch();

if (!$currentSession) {
    die("Error: No active academic session found. Please contact the administrator.");
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['update_attendance'])) {
            $course_id = (int)$_POST['course_id'];
            $attendance_updates = $_POST['attendance'] ?? [];

            if (empty($attendance_updates)) {
                $error = 'No attendance data provided.';
            } else {
                try {
                    $db->getConnection()->beginTransaction();

                    // Verify course allocation
                    $stmt = $db->prepare("
                        SELECT id FROM course_allocations
                        WHERE staff_id = ? AND course_id = ? AND session_id = ? AND semester_id = ?
                    ");
                    $stmt->execute([$staff['id'], $course_id, $currentSession['id'], $currentSemester['id']]);

                    if (!$stmt->fetch()) {
                        throw new Exception('You are not allocated to this course.');
                    }

                    $updated_count = 0;

                    foreach ($attendance_updates as $student_id => $attendance_data) {
                        $total_classes = (int)$attendance_data['total_classes'];
                        $classes_attended = (int)$attendance_data['classes_attended'];

                        // Validation
                        if ($total_classes < 0 || $classes_attended < 0) {
                            throw new Exception('Attendance values cannot be negative.');
                        }
                        if ($classes_attended > $total_classes) {
                            throw new Exception('Classes attended cannot exceed total classes.');
                        }

                        // Check if attendance record exists
                        $stmt = $db->prepare("
                            SELECT id FROM attendance
                            WHERE student_id = ? AND course_id = ? AND session_id = ? AND semester_id = ?
                        ");
                        $stmt->execute([$student_id, $course_id, $currentSession['id'], $currentSemester['id']]);

                        if ($stmt->fetch()) {
                            // Update existing record
                            $stmt = $db->prepare("
                                UPDATE attendance
                                SET total_classes = ?, classes_attended = ?, updated_at = NOW()
                                WHERE student_id = ? AND course_id = ? AND session_id = ? AND semester_id = ?
                            ");
                            $stmt->execute([
                                $total_classes, $classes_attended,
                                $student_id, $course_id, $currentSession['id'], $currentSemester['id']
                            ]);
                        } else {
                            // Insert new record
                            $stmt = $db->prepare("
                                INSERT INTO attendance (student_id, course_id, session_id, semester_id, total_classes, classes_attended)
                                VALUES (?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $student_id, $course_id, $currentSession['id'], $currentSemester['id'],
                                $total_classes, $classes_attended
                            ]);
                        }

                        $updated_count++;
                    }

                    $db->getConnection()->commit();
                    $success = "Successfully updated attendance for $updated_count student(s).";
                } catch (Exception $e) {
                    $db->getConnection()->rollback();
                    $error = $e->getMessage();
                }
            }
        }
    }
}

// Get selected course
$selected_course_id = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

// Get staff's allocated courses
$stmt = $db->prepare("
    SELECT ca.*, c.course_code, c.course_title, c.units, c.level
    FROM course_allocations ca
    JOIN courses c ON ca.course_id = c.id
    WHERE ca.staff_id = ? AND ca.session_id = ? AND ca.semester_id = ?
    ORDER BY c.course_code
");
$stmt->execute([$staff['id'], $currentSession['id'], $currentSemester['id']]);
$allocated_courses = $stmt->fetchAll();

// Get students and attendance for selected course
$students = [];
$course_info = null;
$existing_attendance = [];

if ($selected_course_id) {
    // Verify course allocation
    $stmt = $db->prepare("
        SELECT c.*, ca.id as allocation_id
        FROM courses c
        JOIN course_allocations ca ON c.id = ca.course_id
        WHERE ca.staff_id = ? AND c.id = ? AND ca.session_id = ? AND ca.semester_id = ?
    ");
    $stmt->execute([$staff['id'], $selected_course_id, $currentSession['id'], $currentSemester['id']]);
    $course_info = $stmt->fetch();

    if ($course_info) {
        // Get enrolled students
        $stmt = $db->prepare("
            SELECT s.id, s.matric_number, s.first_name, s.last_name,
                   d.name as department_name
            FROM students s
            JOIN course_registrations cr ON s.id = cr.student_id
            JOIN departments d ON s.department_id = d.id
            WHERE cr.course_id = ? AND cr.session_id = ? AND cr.semester_id = ?
                  AND cr.status = 'approved'
            ORDER BY s.matric_number
        ");
        $stmt->execute([$selected_course_id, $currentSession['id'], $currentSemester['id']]);
        $students = $stmt->fetchAll();

        // Get existing attendance records
        $stmt = $db->prepare("
            SELECT student_id, total_classes, classes_attended, attendance_percentage
            FROM attendance
            WHERE course_id = ? AND session_id = ? AND semester_id = ?
        ");
        $stmt->execute([$selected_course_id, $currentSession['id'], $currentSemester['id']]);
        $existing_attendance = $stmt->fetchAll(PDO::FETCH_UNIQUE);

        // Get attendance statistics
        $stmt = $db->prepare("
            SELECT
                COUNT(*) as total_students,
                AVG(attendance_percentage) as average_attendance,
                COUNT(CASE WHEN attendance_percentage >= 75 THEN 1 END) as students_above_75,
                COUNT(CASE WHEN attendance_percentage < 75 THEN 1 END) as students_below_75
            FROM attendance
            WHERE course_id = ? AND session_id = ? AND semester_id = ?
        ");
        $stmt->execute([$selected_course_id, $currentSession['id'], $currentSemester['id']]);
        $attendance_stats = $stmt->fetch();
    }
}

$pageTitle = 'Attendance Tracking';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Attendance Tracking</h1>
            <p class="text-gray-600">Track and manage student attendance for your courses</p>
        </div>

        <!-- Course Selection -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Select Course</h3>

            <?php if (empty($allocated_courses)): ?>
                <div class="text-center py-8">
                    <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">No Courses Allocated</h3>
                    <p class="text-gray-600">You have no courses allocated for the current semester. Contact the admin to get course allocations.</p>
                </div>
            <?php else: ?>
                <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($allocated_courses as $course): ?>
                        <a href="?course_id=<?= $course['course_id'] ?>"
                           class="border rounded-lg p-4 hover:bg-gray-50 transition-colors <?= $selected_course_id == $course['course_id'] ? 'border-nigeria-green bg-green-50' : 'border-gray-300' ?>">
                            <div class="flex justify-between items-start">
                                <div>
                                    <h4 class="font-semibold text-gray-900"><?= $course['course_code'] ?></h4>
                                    <p class="text-sm text-gray-600 mb-2"><?= $course['course_title'] ?></p>
                                    <div class="flex items-center text-xs text-gray-500">
                                        <span><?= $course['units'] ?> units</span>
                                        <span class="mx-1">•</span>
                                        <span><?= $course['level'] ?>L</span>
                                    </div>
                                </div>
                                <?php if ($selected_course_id == $course['course_id']): ?>
                                    <span class="bg-nigeria-green text-white text-xs px-2 py-1 rounded-full">Selected</span>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Alerts -->
        <?php if ($success): ?>
            <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded mb-6">
                <?= $success ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-6">
                <?= $error ?>
            </div>
        <?php endif; ?>

        <?php if ($course_info): ?>
            <!-- Attendance Statistics -->
            <?php if (isset($attendance_stats) && $attendance_stats['total_students'] > 0): ?>
                <div class="grid md:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white rounded-lg shadow p-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                                </svg>
                            </div>
                            <div class="ml-3">
                                <p class="text-lg font-bold text-gray-900"><?= $attendance_stats['total_students'] ?></p>
                                <p class="text-xs text-gray-600">Total Students</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow p-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                            <div class="ml-3">
                                <p class="text-lg font-bold text-gray-900"><?= number_format($attendance_stats['average_attendance'], 1) ?>%</p>
                                <p class="text-xs text-gray-600">Average Attendance</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow p-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <div class="ml-3">
                                <p class="text-lg font-bold text-gray-900"><?= $attendance_stats['students_above_75'] ?></p>
                                <p class="text-xs text-gray-600">Above 75%</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow p-4">
                        <div class="flex items-center">
                            <div class="w-10 h-10 bg-red-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </div>
                            <div class="ml-3">
                                <p class="text-lg font-bold text-gray-900"><?= $attendance_stats['students_below_75'] ?></p>
                                <p class="text-xs text-gray-600">Below 75%</p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Course Information -->
            <div class="bg-white rounded-lg shadow p-6 mb-6">
                <div class="flex justify-between items-center">
                    <div>
                        <h2 class="text-xl font-bold text-gray-900"><?= $course_info['course_code'] ?> - <?= $course_info['course_title'] ?></h2>
                        <p class="text-gray-600"><?= $course_info['units'] ?> units • <?= $course_info['level'] ?>L • <?= $currentSession['session_name'] ?> • <?= $currentSemester['semester_name'] ?></p>
                    </div>
                    <span class="bg-nigeria-green text-white px-3 py-1 rounded-full text-sm"><?= count($students) ?> students enrolled</span>
                </div>
            </div>

            <!-- Attendance Form -->
            <?php if (!empty($students)): ?>
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-900">Student Attendance</h3>
                        <p class="text-sm text-gray-600">Update attendance records for enrolled students</p>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                        <input type="hidden" name="course_id" value="<?= $selected_course_id ?>">

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Classes</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Classes Attended</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Attendance %</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($students as $student): ?>
                                        <?php
                                        $attendance = $existing_attendance[$student['id']] ?? null;
                                        $total_classes = $attendance ? $attendance['total_classes'] : 0;
                                        $classes_attended = $attendance ? $attendance['classes_attended'] : 0;
                                        $percentage = $attendance ? $attendance['attendance_percentage'] : 0;
                                        ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div>
                                                    <p class="text-sm font-medium text-gray-900">
                                                        <?= $student['first_name'] ?> <?= $student['last_name'] ?>
                                                    </p>
                                                    <p class="text-sm text-gray-500"><?= $student['matric_number'] ?></p>
                                                    <p class="text-sm text-gray-500"><?= $student['department_name'] ?></p>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <input
                                                    type="number"
                                                    name="attendance[<?= $student['id'] ?>][total_classes]"
                                                    value="<?= $total_classes ?>"
                                                    min="0"
                                                    max="100"
                                                    class="w-20 px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                                    onchange="calculatePercentage(<?= $student['id'] ?>)"
                                                    id="total_<?= $student['id'] ?>"
                                                >
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <input
                                                    type="number"
                                                    name="attendance[<?= $student['id'] ?>][classes_attended]"
                                                    value="<?= $classes_attended ?>"
                                                    min="0"
                                                    max="100"
                                                    class="w-20 px-2 py-1 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                                    onchange="calculatePercentage(<?= $student['id'] ?>)"
                                                    id="attended_<?= $student['id'] ?>"
                                                >
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span id="percentage_<?= $student['id'] ?>" class="text-sm font-medium <?= $percentage >= 75 ? 'text-green-600' : 'text-red-600' ?>">
                                                    <?= number_format($percentage, 1) ?>%
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span id="status_<?= $student['id'] ?>" class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $percentage >= 75 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                                    <?= $percentage >= 75 ? 'Good' : 'Poor' ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="px-6 py-4 bg-gray-50 border-t border-gray-200">
                            <div class="flex justify-between items-center">
                                <p class="text-sm text-gray-600">
                                    <strong>Note:</strong> Students need at least 75% attendance to be eligible for examinations.
                                </p>
                                <button
                                    type="submit"
                                    name="update_attendance"
                                    class="bg-nigeria-green text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors"
                                >
                                    Update Attendance
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="text-center py-8">
                        <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                        </svg>
                        <h3 class="text-lg font-medium text-gray-900 mb-2">No Students Enrolled</h3>
                        <p class="text-gray-600">There are no students registered for this course in the current semester.</p>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
function calculatePercentage(studentId) {
    const totalElement = document.getElementById(`total_${studentId}`);
    const attendedElement = document.getElementById(`attended_${studentId}`);
    const percentageElement = document.getElementById(`percentage_${studentId}`);
    const statusElement = document.getElementById(`status_${studentId}`);

    const total = parseInt(totalElement.value) || 0;
    const attended = parseInt(attendedElement.value) || 0;

    // Prevent attended from exceeding total
    if (attended > total) {
        attendedElement.value = total;
        return;
    }

    let percentage = 0;
    if (total > 0) {
        percentage = (attended / total) * 100;
    }

    // Update percentage display
    percentageElement.textContent = percentage.toFixed(1) + '%';

    // Update status and colors
    if (percentage >= 75) {
        percentageElement.className = 'text-sm font-medium text-green-600';
        statusElement.textContent = 'Good';
        statusElement.className = 'inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800';
    } else {
        percentageElement.className = 'text-sm font-medium text-red-600';
        statusElement.textContent = 'Poor';
        statusElement.className = 'inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800';
    }
}

// Validate all attendance inputs on form submission
document.querySelector('form').addEventListener('submit', function(e) {
    const totalInputs = document.querySelectorAll('input[name*="[total_classes]"]');
    const attendedInputs = document.querySelectorAll('input[name*="[classes_attended]"]');

    for (let i = 0; i < totalInputs.length; i++) {
        const total = parseInt(totalInputs[i].value) || 0;
        const attended = parseInt(attendedInputs[i].value) || 0;

        if (attended > total) {
            e.preventDefault();
            alert('Classes attended cannot exceed total classes for any student.');
            attendedInputs[i].focus();
            return;
        }
    }
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>