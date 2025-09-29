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

// Get filter parameters
$selected_course = isset($_GET['course']) ? $_GET['course'] : '';
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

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

// Get departments for filter
$dept_query = "SELECT DISTINCT d.id, d.name
               FROM departments d
               JOIN courses c ON d.id = c.department_id
               JOIN course_allocations ca ON c.id = ca.course_id
               WHERE ca.staff_id = ?";
$dept_stmt = $db->prepare($dept_query);
$dept_stmt->execute([$staff_id]);
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build students query with filters
$students_query = "SELECT DISTINCT s.id, s.matric_number, s.first_name, s.last_name, s.email, s.phone,
                          d.name as department_name, s.current_level, s.status,
                          COUNT(DISTINCT cr.course_id) as enrolled_courses,
                          GROUP_CONCAT(DISTINCT CONCAT(c.course_code, ' - ', c.course_name) SEPARATOR '; ') as course_names
                   FROM students s
                   JOIN course_registrations cr ON s.id = cr.student_id
                   JOIN courses c ON cr.course_id = c.id
                   JOIN course_allocations ca ON c.id = ca.course_id
                   JOIN departments d ON s.department_id = d.id
                   WHERE ca.staff_id = ? AND cr.session_id = ? AND cr.status = 'approved'";

$params = [$staff_id, $current_session['id']];

if ($selected_course) {
    $students_query .= " AND c.id = ?";
    $params[] = $selected_course;
}

if ($selected_department) {
    $students_query .= " AND s.department_id = ?";
    $params[] = $selected_department;
}

if ($search_query) {
    $students_query .= " AND (s.matric_number LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ? OR s.email LIKE ?)";
    $search_param = "%$search_query%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

$students_query .= " GROUP BY s.id ORDER BY s.matric_number";

$students_stmt = $db->prepare($students_query);
$students_stmt->execute($params);
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats_query = "SELECT
                    COUNT(DISTINCT s.id) as total_students,
                    COUNT(DISTINCT CASE WHEN s.status = 'active' THEN s.id END) as active_students,
                    COUNT(DISTINCT c.id) as total_courses,
                    COUNT(DISTINCT s.department_id) as departments_served
                FROM students s
                JOIN course_registrations cr ON s.id = cr.student_id
                JOIN courses c ON cr.course_id = c.id
                JOIN course_allocations ca ON c.id = ca.course_id
                WHERE ca.staff_id = ? AND cr.session_id = ? AND cr.status = 'approved'";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute([$staff_id, $current_session['id']]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Students - Staff Portal</title>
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
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">My Students</h1>
                        <p class="text-gray-600">Manage students enrolled in your courses</p>
                        <div class="mt-2 text-sm text-nigeria-green font-medium">
                            Academic Session: <?= htmlspecialchars($current_session['session_name']) ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Students</p>
                            <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_students']) ?></p>
                        </div>
                        <div class="p-3 bg-blue-100 rounded-lg">
                            <i class="fas fa-users text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Active Students</p>
                            <p class="text-2xl font-bold text-green-600"><?= number_format($stats['active_students']) ?></p>
                        </div>
                        <div class="p-3 bg-green-100 rounded-lg">
                            <i class="fas fa-user-check text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">My Courses</p>
                            <p class="text-2xl font-bold text-nigeria-green"><?= number_format($stats['total_courses']) ?></p>
                        </div>
                        <div class="p-3 bg-nigeria-green bg-opacity-10 rounded-lg">
                            <i class="fas fa-book text-nigeria-green text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Departments</p>
                            <p class="text-2xl font-bold text-purple-600"><?= number_format($stats['departments_served']) ?></p>
                        </div>
                        <div class="p-3 bg-purple-100 rounded-lg">
                            <i class="fas fa-building text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-8">
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search Students</label>
                            <div class="relative">
                                <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>"
                                       placeholder="Matric number, name, or email..."
                                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Filter by Course</label>
                            <select name="course" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Courses</option>
                                <?php foreach ($assigned_courses as $course): ?>
                                    <option value="<?= $course['id'] ?>" <?= $selected_course == $course['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Filter by Department</label>
                            <select name="department" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['id'] ?>" <?= $selected_department == $dept['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="flex items-end space-x-2">
                            <button type="submit" class="px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                <i class="fas fa-search mr-2"></i>Filter
                            </button>
                            <a href="student-list.php" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                                <i class="fas fa-refresh mr-2"></i>Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Students Table -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex justify-between items-center">
                        <h2 class="text-lg font-semibold text-gray-900">
                            Students List (<?= count($students) ?> students)
                        </h2>
                        <div class="flex space-x-2">
                            <button onclick="exportStudents('csv')" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                                <i class="fas fa-download mr-2"></i>Export CSV
                            </button>
                        </div>
                    </div>
                </div>

                <?php if (empty($students)): ?>
                    <div class="p-12 text-center">
                        <i class="fas fa-users text-gray-300 text-6xl mb-4"></i>
                        <h3 class="text-xl font-semibold text-gray-900 mb-2">No Students Found</h3>
                        <p class="text-gray-600">No students are currently enrolled in your courses or match your search criteria.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student Details</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Level</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Enrolled Courses</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($students as $student): ?>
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
                                                    <div class="text-sm text-gray-500"><?= htmlspecialchars($student['email']) ?></div>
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
                                        <td class="px-6 py-4">
                                            <div class="text-sm text-gray-900">
                                                <span class="font-medium"><?= $student['enrolled_courses'] ?> courses</span>
                                                <div class="text-xs text-gray-500 mt-1 max-w-md">
                                                    <?= htmlspecialchars(substr($student['course_names'], 0, 100)) ?>
                                                    <?= strlen($student['course_names']) > 100 ? '...' : '' ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                <?= $student['status'] === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                                <?= ucfirst($student['status']) ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <div class="flex space-x-2">
                                                <button onclick="viewStudentDetails(<?= $student['id'] ?>)"
                                                        class="text-nigeria-green hover:text-nigeria-green-dark transition-colors">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button onclick="viewStudentGrades(<?= $student['id'] ?>)"
                                                        class="text-blue-600 hover:text-blue-700 transition-colors">
                                                    <i class="fas fa-chart-line"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Student Details Modal -->
    <div id="studentDetailsModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-screen overflow-y-auto">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-gray-900">Student Details</h3>
                        <button onclick="closeModal('studentDetailsModal')" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                <div id="studentDetailsContent" class="p-6">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        function viewStudentDetails(studentId) {
            document.getElementById('studentDetailsModal').classList.remove('hidden');
            document.getElementById('studentDetailsContent').innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin text-nigeria-green text-2xl"></i><p class="mt-2">Loading...</p></div>';

            // Here you would fetch student details via AJAX
            // For now, we'll just show a placeholder
            setTimeout(() => {
                document.getElementById('studentDetailsContent').innerHTML = `
                    <div class="space-y-4">
                        <p class="text-gray-600">Student details would be loaded here via AJAX.</p>
                        <p class="text-sm text-gray-500">This would include contact information, academic history, and course enrollment details.</p>
                    </div>
                `;
            }, 1000);
        }

        function viewStudentGrades(studentId) {
            window.location.href = `upload-grades.php?student_focus=${studentId}`;
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        function exportStudents(format) {
            const params = new URLSearchParams(window.location.search);
            params.append('export', format);
            window.location.href = `export-students.php?${params.toString()}`;
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(event) {
            const modal = document.getElementById('studentDetailsModal');
            if (event.target === modal) {
                closeModal('studentDetailsModal');
            }
        });
    </script>
</body>
</html>