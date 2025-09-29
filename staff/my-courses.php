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
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$selected_level = isset($_GET['level']) ? $_GET['level'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get staff's assigned courses with detailed information
$courses_query = "SELECT c.id, c.course_code, c.course_name, c.credit_units, c.course_type, c.level,
                         d.name as department_name, d.id as department_id,
                         COUNT(DISTINCT cr.student_id) as enrolled_students,
                         COUNT(DISTINCT r.student_id) as graded_students,
                         ca.allocation_date,
                         CASE
                             WHEN COUNT(DISTINCT cr.student_id) = 0 THEN 'No Enrollments'
                             WHEN COUNT(DISTINCT r.student_id) = 0 THEN 'Not Started'
                             WHEN COUNT(DISTINCT r.student_id) = COUNT(DISTINCT cr.student_id) THEN 'Completed'
                             ELSE 'In Progress'
                         END as grading_status
                  FROM courses c
                  JOIN course_allocations ca ON c.id = ca.course_id
                  JOIN departments d ON c.department_id = d.id
                  LEFT JOIN course_registrations cr ON c.id = cr.course_id
                      AND cr.session_id = ? AND cr.status = 'approved'
                  LEFT JOIN results r ON c.id = r.course_id
                      AND r.session_id = ? AND r.semester = ?
                  WHERE ca.staff_id = ? AND ca.session_id = ?";

$params = [$current_session['id'], $current_session['id'], $current_session['current_semester'], $staff_id, $current_session['id']];

if ($selected_department) {
    $courses_query .= " AND c.department_id = ?";
    $params[] = $selected_department;
}

if ($selected_level) {
    $courses_query .= " AND c.level = ?";
    $params[] = $selected_level;
}

if ($search_query) {
    $courses_query .= " AND (c.course_code LIKE ? OR c.course_name LIKE ?)";
    $search_param = "%$search_query%";
    $params = array_merge($params, [$search_param, $search_param]);
}

$courses_query .= " GROUP BY c.id ORDER BY c.course_code";

$courses_stmt = $db->prepare($courses_query);
$courses_stmt->execute($params);
$courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get departments for filter
$dept_query = "SELECT DISTINCT d.id, d.name
               FROM departments d
               JOIN courses c ON d.id = c.department_id
               JOIN course_allocations ca ON c.id = ca.course_id
               WHERE ca.staff_id = ?";
$dept_stmt = $db->prepare($dept_query);
$dept_stmt->execute([$staff_id]);
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats_query = "SELECT
                    COUNT(DISTINCT c.id) as total_courses,
                    SUM(c.credit_units) as total_credit_units,
                    COUNT(DISTINCT cr.student_id) as total_students,
                    COUNT(DISTINCT CASE WHEN r.id IS NOT NULL THEN cr.student_id END) as graded_students,
                    COUNT(DISTINCT c.department_id) as departments_count
                FROM courses c
                JOIN course_allocations ca ON c.id = ca.course_id
                LEFT JOIN course_registrations cr ON c.id = cr.course_id
                    AND cr.session_id = ? AND cr.status = 'approved'
                LEFT JOIN results r ON c.id = r.course_id
                    AND r.session_id = ? AND r.semester = ?
                WHERE ca.staff_id = ? AND ca.session_id = ?";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute([$current_session['id'], $current_session['id'], $current_session['current_semester'], $staff_id, $current_session['id']]);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Calculate grading completion percentage
$grading_completion = $stats['total_students'] > 0 ? round(($stats['graded_students'] / $stats['total_students']) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Courses - Staff Portal</title>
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
                        <h1 class="text-3xl font-bold text-gray-900 mb-2">My Courses</h1>
                        <p class="text-gray-600">Manage your assigned courses and track grading progress</p>
                        <div class="mt-2 text-sm text-nigeria-green font-medium">
                            Academic Session: <?= htmlspecialchars($current_session['session_name']) ?>
                            (<?= ucfirst($current_session['current_semester']) ?> Semester)
                        </div>
                    </div>
                    <div class="flex space-x-3">
                        <a href="upload-grades.php" class="px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                            <i class="fas fa-upload mr-2"></i>Upload Grades
                        </a>
                        <a href="student-list.php" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-users mr-2"></i>View Students
                        </a>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Courses</p>
                            <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_courses']) ?></p>
                        </div>
                        <div class="p-3 bg-blue-100 rounded-lg">
                            <i class="fas fa-book text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Credit Units</p>
                            <p class="text-2xl font-bold text-nigeria-green"><?= number_format($stats['total_credit_units']) ?></p>
                        </div>
                        <div class="p-3 bg-nigeria-green bg-opacity-10 rounded-lg">
                            <i class="fas fa-star text-nigeria-green text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Students</p>
                            <p class="text-2xl font-bold text-purple-600"><?= number_format($stats['total_students']) ?></p>
                        </div>
                        <div class="p-3 bg-purple-100 rounded-lg">
                            <i class="fas fa-users text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Graded Students</p>
                            <p class="text-2xl font-bold text-green-600"><?= number_format($stats['graded_students']) ?></p>
                        </div>
                        <div class="p-3 bg-green-100 rounded-lg">
                            <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Completion</p>
                            <p class="text-2xl font-bold text-orange-600"><?= $grading_completion ?>%</p>
                        </div>
                        <div class="p-3 bg-orange-100 rounded-lg">
                            <i class="fas fa-chart-pie text-orange-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-8">
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search Courses</label>
                            <div class="relative">
                                <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>"
                                       placeholder="Course code or name..."
                                       class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                            <select name="department" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= $dept['id'] ?>" <?= $selected_department == $dept['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Level</label>
                            <select name="level" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                                <option value="">All Levels</option>
                                <option value="100" <?= $selected_level == '100' ? 'selected' : '' ?>>100 Level</option>
                                <option value="200" <?= $selected_level == '200' ? 'selected' : '' ?>>200 Level</option>
                                <option value="300" <?= $selected_level == '300' ? 'selected' : '' ?>>300 Level</option>
                                <option value="400" <?= $selected_level == '400' ? 'selected' : '' ?>>400 Level</option>
                                <option value="500" <?= $selected_level == '500' ? 'selected' : '' ?>>500 Level</option>
                            </select>
                        </div>

                        <div class="flex items-end space-x-2">
                            <button type="submit" class="px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                <i class="fas fa-search mr-2"></i>Filter
                            </button>
                            <a href="my-courses.php" class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                                <i class="fas fa-refresh mr-2"></i>Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Courses Grid -->
            <?php if (empty($courses)): ?>
                <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-12 text-center">
                    <i class="fas fa-book-open text-gray-300 text-6xl mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-900 mb-2">No Courses Assigned</h3>
                    <p class="text-gray-600">You don't have any courses assigned for this academic session.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
                    <?php foreach ($courses as $course): ?>
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 hover:shadow-md transition-shadow">
                            <div class="p-6">
                                <!-- Course Header -->
                                <div class="flex justify-between items-start mb-4">
                                    <div>
                                        <h3 class="text-lg font-semibold text-gray-900 mb-1">
                                            <?= htmlspecialchars($course['course_code']) ?>
                                        </h3>
                                        <p class="text-sm text-gray-600 font-medium">
                                            <?= htmlspecialchars($course['course_name']) ?>
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-nigeria-green bg-opacity-10 text-nigeria-green">
                                            <?= $course['credit_units'] ?> Units
                                        </span>
                                    </div>
                                </div>

                                <!-- Course Details -->
                                <div class="space-y-3 mb-4">
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Department:</span>
                                        <span class="font-medium text-gray-900"><?= htmlspecialchars($course['department_name']) ?></span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Level:</span>
                                        <span class="font-medium text-gray-900"><?= $course['level'] ?>L</span>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-gray-600">Type:</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                            <?= $course['course_type'] === 'core' ? 'bg-red-100 text-red-800' :
                                                ($course['course_type'] === 'required' ? 'bg-orange-100 text-orange-800' : 'bg-blue-100 text-blue-800') ?>">
                                            <?= ucfirst($course['course_type']) ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Enrollment Stats -->
                                <div class="bg-gray-50 rounded-lg p-4 mb-4">
                                    <div class="grid grid-cols-2 gap-4 text-center">
                                        <div>
                                            <p class="text-2xl font-bold text-blue-600"><?= $course['enrolled_students'] ?></p>
                                            <p class="text-xs text-gray-600">Enrolled Students</p>
                                        </div>
                                        <div>
                                            <p class="text-2xl font-bold text-green-600"><?= $course['graded_students'] ?></p>
                                            <p class="text-xs text-gray-600">Graded Students</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Grading Status -->
                                <div class="flex justify-between items-center mb-4">
                                    <span class="text-sm text-gray-600">Grading Status:</span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                        <?php
                                        switch($course['grading_status']) {
                                            case 'Completed':
                                                echo 'bg-green-100 text-green-800';
                                                break;
                                            case 'In Progress':
                                                echo 'bg-yellow-100 text-yellow-800';
                                                break;
                                            case 'Not Started':
                                                echo 'bg-gray-100 text-gray-800';
                                                break;
                                            default:
                                                echo 'bg-red-100 text-red-800';
                                        }
                                        ?>">
                                        <?= $course['grading_status'] ?>
                                    </span>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex space-x-2">
                                    <a href="upload-grades.php?course_id=<?= $course['id'] ?>"
                                       class="flex-1 px-3 py-2 bg-nigeria-green text-white text-sm text-center rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                        <i class="fas fa-upload mr-1"></i>Grades
                                    </a>
                                    <a href="student-list.php?course=<?= $course['id'] ?>"
                                       class="flex-1 px-3 py-2 bg-blue-600 text-white text-sm text-center rounded-lg hover:bg-blue-700 transition-colors">
                                        <i class="fas fa-users mr-1"></i>Students
                                    </a>
                                    <button onclick="viewCourseDetails(<?= $course['id'] ?>)"
                                            class="px-3 py-2 bg-gray-600 text-white text-sm rounded-lg hover:bg-gray-700 transition-colors">
                                        <i class="fas fa-info"></i>
                                    </button>
                                </div>

                                <!-- Allocation Date -->
                                <div class="mt-4 pt-4 border-t border-gray-200">
                                    <p class="text-xs text-gray-500">
                                        <i class="fas fa-calendar mr-1"></i>
                                        Assigned: <?= date('M j, Y', strtotime($course['allocation_date'])) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Course Details Modal -->
    <div id="courseDetailsModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-screen overflow-y-auto">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold text-gray-900">Course Details</h3>
                        <button onclick="closeModal('courseDetailsModal')" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times text-xl"></i>
                        </button>
                    </div>
                </div>
                <div id="courseDetailsContent" class="p-6">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        function viewCourseDetails(courseId) {
            document.getElementById('courseDetailsModal').classList.remove('hidden');
            document.getElementById('courseDetailsContent').innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin text-nigeria-green text-2xl"></i><p class="mt-2">Loading...</p></div>';

            // Here you would fetch course details via AJAX
            // For now, we'll just show a placeholder
            setTimeout(() => {
                document.getElementById('courseDetailsContent').innerHTML = `
                    <div class="space-y-6">
                        <div>
                            <h4 class="font-semibold text-gray-900 mb-2">Course Information</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600 mb-2">Detailed course information would be loaded here via AJAX.</p>
                                <p class="text-sm text-gray-600">This would include course objectives, prerequisites, grading scheme, and assessment breakdown.</p>
                            </div>
                        </div>

                        <div>
                            <h4 class="font-semibold text-gray-900 mb-2">Recent Activity</h4>
                            <div class="bg-gray-50 rounded-lg p-4">
                                <p class="text-sm text-gray-600">Recent grading activity and student interactions would be shown here.</p>
                            </div>
                        </div>

                        <div class="flex space-x-3">
                            <button onclick="window.location.href='upload-grades.php?course_id=${courseId}'"
                                    class="flex-1 px-4 py-2 bg-nigeria-green text-white rounded-lg hover:bg-nigeria-green-dark transition-colors">
                                Upload Grades
                            </button>
                            <button onclick="window.location.href='student-list.php?course=${courseId}'"
                                    class="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                View Students
                            </button>
                        </div>
                    </div>
                `;
            }, 1000);
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(event) {
            const modal = document.getElementById('courseDetailsModal');
            if (event.target === modal) {
                closeModal('courseDetailsModal');
            }
        });
    </script>
</body>
</html>