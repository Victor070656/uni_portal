<?php
session_start();
require_once '../config/database.php';
require_once '../config/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: ../auth/login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

$staff_id = $_SESSION['user_id'];

// Get current academic session and semester
$session_query = "SELECT * FROM academic_sessions WHERE is_active = 1 LIMIT 1";
$session_stmt = $db->prepare($session_query);
$session_stmt->execute();
$current_session = $session_stmt->fetch(PDO::FETCH_ASSOC);

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_attendance'])) {
    $course_id = $_POST['course_id'];
    $attendance_date = $_POST['attendance_date'];
    $attendance_data = $_POST['attendance'] ?? [];

    try {
        $db->beginTransaction();

        // First, delete existing attendance for this date and course
        $delete_query = "DELETE FROM attendance
                        WHERE course_id = ? AND attendance_date = ? AND session_id = ? AND semester = ?";
        $delete_stmt = $db->prepare($delete_query);
        $delete_stmt->execute([$course_id, $attendance_date, $current_session['id'], $current_session['current_semester']]);

        // Insert new attendance records
        $insert_query = "INSERT INTO attendance (student_id, course_id, attendance_date, status, session_id, semester, recorded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
        $insert_stmt = $db->prepare($insert_query);

        foreach ($attendance_data as $student_id => $status) {
            $insert_stmt->execute([
                $student_id,
                $course_id,
                $attendance_date,
                $status,
                $current_session['id'],
                $current_session['current_semester'],
                $staff_id
            ]);
        }

        $db->commit();
        $success_message = "Attendance recorded successfully for " . date('M j, Y', strtotime($attendance_date));

    } catch (Exception $e) {
        $db->rollback();
        $error_message = "Error recording attendance: " . $e->getMessage();
    }
}

// Get filter parameters
$selected_course = isset($_GET['course']) ? $_GET['course'] : '';
$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// Get staff's assigned courses
$courses_query = "SELECT DISTINCT c.id, c.course_code, c.course_name, d.name as department_name
                  FROM courses c
                  JOIN course_allocations ca ON c.id = ca.course_id
                  JOIN departments d ON c.department_id = d.id
                  WHERE ca.staff_id = ? AND ca.session_id = ?
                  ORDER BY c.course_code";
$courses_stmt = $db->prepare($courses_query);
$courses_stmt->execute([$staff_id, $current_session['id']]);
$assigned_courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get students and attendance data if course is selected
$students = [];
$existing_attendance = [];

if ($selected_course) {
    // Get students enrolled in the selected course
    $students_query = "SELECT DISTINCT s.id, s.matric_number, s.first_name, s.last_name, s.current_level,
                              d.name as department_name
                       FROM students s
                       JOIN course_registrations cr ON s.id = cr.student_id
                       JOIN departments d ON s.department_id = d.id
                       WHERE cr.course_id = ? AND cr.session_id = ? AND cr.status = 'approved' AND s.status = 'active'
                       ORDER BY s.matric_number";
    $students_stmt = $db->prepare($students_query);
    $students_stmt->execute([$selected_course, $current_session['id']]);
    $students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get existing attendance for the selected date
    if ($selected_date) {
        $attendance_query = "SELECT student_id, status FROM attendance
                            WHERE course_id = ? AND attendance_date = ? AND session_id = ? AND semester = ?";
        $attendance_stmt = $db->prepare($attendance_query);
        $attendance_stmt->execute([$selected_course, $selected_date, $current_session['id'], $current_session['current_semester']]);
        $existing_records = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($existing_records as $record) {
            $existing_attendance[$record['student_id']] = $record['status'];
        }
    }
}

// Get attendance statistics for selected course
$attendance_stats = [];
if ($selected_course) {
    $stats_query = "SELECT
                        COUNT(DISTINCT attendance_date) as total_classes,
                        COUNT(CASE WHEN status = 'present' THEN 1 END) as total_present,
                        COUNT(CASE WHEN status = 'absent' THEN 1 END) as total_absent,
                        COUNT(CASE WHEN status = 'late' THEN 1 END) as total_late,
                        COUNT(DISTINCT student_id) as unique_students
                    FROM attendance
                    WHERE course_id = ? AND session_id = ? AND semester = ?";
    $stats_stmt = $db->prepare($stats_query);
    $stats_stmt->execute([$selected_course, $current_session['id'], $current_session['current_semester']]);
    $attendance_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Management - Staff Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'nigeria-green': '#008751',
                        'nigeria-green-light': '#00A86B',
                        'nigeria-green-dark': '#006340'
                    }
                }
            }
        }
    </script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50">
    <?php include '../includes/staff-header.php'; ?>

    <div class="flex">
        <?php include '../includes/staff-sidebar.php'; ?>

        <main class="flex-1 ml-64 p-8">
            <!-- Header Section -->
            <div class="mb-8">
                <div class="flex justify-between items-start">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">Attendance Management</h1>
                        <p class="text-gray-600">Record and manage student attendance for your courses</p>
                        <div class="mt-2 text-sm text-nigeria-green font-medium">
                            Academic Session: <?= htmlspecialchars($current_session['session_name']) ?>
                            (<?= ucfirst($current_session['current_semester']) ?> Semester)
                        </div>
                    </div>
                    <div class="flex space-x-3">
                        <button onclick="showAttendanceReport()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-chart-bar mr-2"></i>View Reports
                        </button>
                    </div>
                </div>
            </div>

            <!-- Success/Error Messages -->
            <?php if (isset($success_message)): ?>
                <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle mr-2"></i>
                        <?= htmlspecialchars($success_message) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <?= htmlspecialchars($error_message) ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Course Selection -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-8">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Select Course and Date</h3>
                <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Course</label>
                        <select name="course" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                            <option value="">Select a course...</option>
                            <?php foreach ($assigned_courses as $course): ?>
                                <option value="<?= $course['id'] ?>" <?= $selected_course == $course['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Date</label>
                        <input type="date" name="date" value="<?= htmlspecialchars($selected_date) ?>"
                               onchange="this.form.submit()"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                    </div>

                    <div class="flex items-end">
                        <button type="submit" class="w-full px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                            <i class="fas fa-refresh mr-2"></i>Refresh
                        </button>
                    </div>
                </form>
            </div>

            <!-- Statistics for Selected Course -->
            <?php if ($selected_course && !empty($attendance_stats)): ?>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Total Classes</p>
                                <p class="text-2xl font-bold text-gray-900"><?= number_format($attendance_stats['total_classes']) ?></p>
                            </div>
                            <div class="p-3 bg-blue-100 rounded-lg">
                                <i class="fas fa-calendar text-blue-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Total Present</p>
                                <p class="text-2xl font-bold text-green-600"><?= number_format($attendance_stats['total_present']) ?></p>
                            </div>
                            <div class="p-3 bg-green-100 rounded-lg">
                                <i class="fas fa-check text-green-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Total Absent</p>
                                <p class="text-2xl font-bold text-red-600"><?= number_format($attendance_stats['total_absent']) ?></p>
                            </div>
                            <div class="p-3 bg-red-100 rounded-lg">
                                <i class="fas fa-times text-red-600 text-xl"></i>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-600">Late Arrivals</p>
                                <p class="text-2xl font-bold text-yellow-600"><?= number_format($attendance_stats['total_late']) ?></p>
                            </div>
                            <div class="p-3 bg-yellow-100 rounded-lg">
                                <i class="fas fa-clock text-yellow-600 text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Attendance Form -->
            <?php if ($selected_course && !empty($students)): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                    <div class="p-6 border-b border-gray-200">
                        <div class="flex justify-between items-center">
                            <h3 class="text-lg font-semibold text-gray-900">
                                Record Attendance - <?= date('l, F j, Y', strtotime($selected_date)) ?>
                            </h3>
                            <div class="flex space-x-2">
                                <button onclick="markAllPresent()" class="px-3 py-1 bg-green-600 text-white text-sm rounded hover:bg-green-700 transition-colors">
                                    <i class="fas fa-check mr-1"></i>All Present
                                </button>
                                <button onclick="markAllAbsent()" class="px-3 py-1 bg-red-600 text-white text-sm rounded hover:bg-red-700 transition-colors">
                                    <i class="fas fa-times mr-1"></i>All Absent
                                </button>
                                <button onclick="clearAll()" class="px-3 py-1 bg-gray-600 text-white text-sm rounded hover:bg-gray-700 transition-colors">
                                    <i class="fas fa-eraser mr-1"></i>Clear
                                </button>
                            </div>
                        </div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="course_id" value="<?= htmlspecialchars($selected_course) ?>">
                        <input type="hidden" name="attendance_date" value="<?= htmlspecialchars($selected_date) ?>">

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Present</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Absent</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Late</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($students as $student): ?>
                                        <?php
                                        $current_status = $existing_attendance[$student['id']] ?? '';
                                        ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="flex items-center">
                                                    <div class="flex-shrink-0 h-10 w-10">
                                                        <div class="h-10 w-10 rounded-full bg-nigeria-green bg-opacity-10 flex items-center justify-center">
                                                            <span class="text-nigeria-green font-medium text-sm">
                                                                <?= strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="ml-4">
                                                        <div class="text-sm font-medium text-gray-900">
                                                            <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
                                                        </div>
                                                        <div class="text-sm text-gray-600"><?= htmlspecialchars($student['matric_number']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span class="text-sm text-gray-900"><?= htmlspecialchars($student['department_name']) ?></span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                                                    <?= htmlspecialchars($student['current_level']) ?>L
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <input type="radio" name="attendance[<?= $student['id'] ?>]" value="present"
                                                       <?= $current_status === 'present' ? 'checked' : '' ?>
                                                       class="h-4 w-4 text-green-600 focus:ring-green-500 border-gray-300">
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <input type="radio" name="attendance[<?= $student['id'] ?>]" value="absent"
                                                       <?= $current_status === 'absent' ? 'checked' : '' ?>
                                                       class="h-4 w-4 text-red-600 focus:ring-red-500 border-gray-300">
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <input type="radio" name="attendance[<?= $student['id'] ?>]" value="late"
                                                       <?= $current_status === 'late' ? 'checked' : '' ?>
                                                       class="h-4 w-4 text-yellow-600 focus:ring-yellow-500 border-gray-300">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="px-6 py-4 bg-gray-50 border-t border-gray-200">
                            <div class="flex justify-between items-center">
                                <p class="text-sm text-gray-600">
                                    Total Students: <?= count($students) ?>
                                </p>
                                <button type="submit" name="submit_attendance" class="px-6 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                    <i class="fas fa-save mr-2"></i>Save Attendance
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            <?php elseif ($selected_course): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-12 text-center">
                    <i class="fas fa-users text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-900 mb-2">No Students Enrolled</h3>
                    <p class="text-gray-600">No students are currently enrolled in this course.</p>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-12 text-center">
                    <i class="fas fa-book text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-900 mb-2">Select a Course</h3>
                    <p class="text-gray-600">Please select a course from the dropdown above to begin taking attendance.</p>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
        function markAllPresent() {
            document.querySelectorAll('input[type="radio"][value="present"]').forEach(radio => {
                radio.checked = true;
            });
        }

        function markAllAbsent() {
            document.querySelectorAll('input[type="radio"][value="absent"]').forEach(radio => {
                radio.checked = true;
            });
        }

        function clearAll() {
            document.querySelectorAll('input[type="radio"]').forEach(radio => {
                radio.checked = false;
            });
        }

        function showAttendanceReport() {
            const courseId = document.querySelector('select[name="course"]').value;
            if (courseId) {
                window.open(`attendance-report.php?course_id=${courseId}`, '_blank');
            } else {
                alert('Please select a course first.');
            }
        }
    </script>
</body>
</html>