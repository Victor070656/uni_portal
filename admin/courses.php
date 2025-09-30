<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();
$success = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['add_course'])) {
            $course_code = strtoupper(sanitize($_POST['course_code']));
            $course_title = sanitize($_POST['course_title']);
            $department_id = (int)$_POST['department_id'];
            $units = (int)$_POST['units'];
            $level = (int)$_POST['level'];
            $semester = (int)$_POST['semester'];
            $description = sanitize($_POST['description']);
            $is_elective = isset($_POST['is_elective']) ? 1 : 0;

            // Validation
            if (empty($course_code) || empty($course_title) || !$department_id || !$units || !$level || !$semester) {
                $error = 'Course code, title, department, units, level, and semester are required.';
            } elseif ($units < 1 || $units > 6) {
                $error = 'Course units must be between 1 and 6.';
            } elseif (!in_array($level, [100, 200, 300, 400, 500])) {
                $error = 'Invalid course level.';
            } elseif (!in_array($semester, [1, 2])) {
                $error = 'Invalid semester.';
            } else {
                try {
                    $stmt = $db->prepare("
                        INSERT INTO courses (course_code, course_title, department_id, units, level, semester, description, is_elective)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$course_code, $course_title, $department_id, $units, $level, $semester, $description, $is_elective]);
                    $success = 'Course added successfully.';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $error = 'Course code already exists.';
                    } else {
                        $error = 'An error occurred while adding the course.';
                    }
                }
            }
        } elseif (isset($_POST['edit_course'])) {
            $course_id = (int)$_POST['course_id'];
            $course_code = strtoupper(sanitize($_POST['course_code']));
            $course_title = sanitize($_POST['course_title']);
            $department_id = (int)$_POST['department_id'];
            $units = (int)$_POST['units'];
            $level = (int)$_POST['level'];
            $semester = (int)$_POST['semester'];
            $description = sanitize($_POST['description']);
            $is_elective = isset($_POST['is_elective']) ? 1 : 0;

            // Validation
            if (empty($course_code) || empty($course_title) || !$department_id || !$units || !$level || !$semester) {
                $error = 'Course code, title, department, units, level, and semester are required.';
            } elseif ($units < 1 || $units > 6) {
                $error = 'Course units must be between 1 and 6.';
            } elseif (!in_array($level, [100, 200, 300, 400, 500])) {
                $error = 'Invalid course level.';
            } elseif (!in_array($semester, [1, 2])) {
                $error = 'Invalid semester.';
            } else {
                try {
                    $stmt = $db->prepare("
                        UPDATE courses
                        SET course_code = ?, course_title = ?, department_id = ?, units = ?,
                            level = ?, semester = ?, description = ?, is_elective = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$course_code, $course_title, $department_id, $units, $level, $semester, $description, $is_elective, $course_id]);
                    $success = 'Course updated successfully.';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $error = 'Course code already exists.';
                    } else {
                        $error = 'An error occurred while updating the course.';
                    }
                }
            }
        } elseif (isset($_POST['delete_course'])) {
            $course_id = (int)$_POST['course_id'];

            try {
                // Check if course has registrations or results
                $stmt = $db->prepare("SELECT COUNT(*) as registration_count FROM course_registrations WHERE course_id = ?");
                $stmt->execute([$course_id]);
                $registration_count = $stmt->fetch()['registration_count'];

                $stmt = $db->prepare("SELECT COUNT(*) as result_count FROM results WHERE course_id = ?");
                $stmt->execute([$course_id]);
                $result_count = $stmt->fetch()['result_count'];

                if ($registration_count > 0 || $result_count > 0) {
                    $error = "Cannot delete course. It has $registration_count registration(s) and $result_count result(s) associated with it.";
                } else {
                    $stmt = $db->prepare("DELETE FROM courses WHERE id = ?");
                    $stmt->execute([$course_id]);
                    $success = 'Course deleted successfully.';
                }
            } catch (Exception $e) {
                $error = 'An error occurred while deleting the course.';
            }
        } elseif (isset($_POST['allocate_course'])) {
            $course_id = (int)$_POST['course_id'];
            $staff_id = (int)$_POST['staff_id'];
            $session_id = (int)$_POST['session_id'];
            $semester_id = (int)$_POST['semester_id'];

            try {
                // Check if allocation already exists
                $stmt = $db->prepare("
                    SELECT id FROM course_allocations
                    WHERE course_id = ? AND session_id = ? AND semester_id = ?
                ");
                $stmt->execute([$course_id, $session_id, $semester_id]);

                if ($stmt->fetch()) {
                    $error = 'Course is already allocated for this session and semester.';
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO course_allocations (course_id, staff_id, session_id, semester_id)
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->execute([$course_id, $staff_id, $session_id, $semester_id]);
                    $success = 'Course allocated successfully.';
                }
            } catch (Exception $e) {
                $error = 'An error occurred while allocating the course.';
            }
        }
    }
}

// Get filters
$department_filter = isset($_GET['department']) ? (int)$_GET['department'] : 0;
$level_filter = isset($_GET['level']) ? (int)$_GET['level'] : 0;
$semester_filter = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$type_filter = isset($_GET['type']) ? sanitize($_GET['type']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build query
$where_conditions = ["1=1"];
$params = [];

if ($department_filter) {
    $where_conditions[] = "c.department_id = ?";
    $params[] = $department_filter;
}

if ($level_filter) {
    $where_conditions[] = "c.level = ?";
    $params[] = $level_filter;
}

if ($semester_filter) {
    $where_conditions[] = "c.semester = ?";
    $params[] = $semester_filter;
}

if ($type_filter === 'elective') {
    $where_conditions[] = "c.is_elective = 1";
} elseif ($type_filter === 'compulsory') {
    $where_conditions[] = "c.is_elective = 0";
}

if ($search) {
    $where_conditions[] = "(c.course_code LIKE ? OR c.course_title LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param]);
}

$where_clause = implode(' AND ', $where_conditions);

// Get courses with statistics
$stmt = $db->prepare("
    SELECT c.*, d.name as department_name, d.code as department_code,
           (SELECT COUNT(*) FROM course_registrations cr WHERE cr.course_id = c.id) as registration_count,
           (SELECT COUNT(*) FROM results r WHERE r.course_id = c.id) as result_count,
           (SELECT COUNT(*) FROM course_allocations ca WHERE ca.course_id = c.id) as allocation_count
    FROM courses c
    JOIN departments d ON c.department_id = d.id
    WHERE $where_clause
    ORDER BY c.level, c.semester, c.course_code
");
$stmt->execute($params);
$courses = $stmt->fetchAll();

// Get departments for filters and forms
$stmt = $db->prepare("SELECT * FROM departments ORDER BY name");
$stmt->execute();
$departments = $stmt->fetchAll();

// Get staff for allocation
$stmt = $db->prepare("
    SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as name, s.staff_id, d.name as department
    FROM staff s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN departments d ON s.department_id = d.id
    WHERE u.is_active = 1
    ORDER BY s.first_name, s.last_name
");
$stmt->execute();
$staff_list = $stmt->fetchAll();

// Get sessions and semesters for allocation
$stmt = $db->prepare("SELECT * FROM academic_sessions ORDER BY session_name DESC");
$stmt->execute();
$sessions = $stmt->fetchAll();

$stmt = $db->prepare("SELECT * FROM semesters ORDER BY id");
$stmt->execute();
$semesters = $stmt->fetchAll();

// Get statistics
$stmt = $db->prepare("
    SELECT
        COUNT(*) as total_courses,
        SUM(units) as total_units,
        COUNT(CASE WHEN is_elective = 1 THEN 1 END) as elective_courses,
        COUNT(CASE WHEN is_elective = 0 THEN 1 END) as compulsory_courses,
        COUNT(DISTINCT department_id) as departments_with_courses
    FROM courses
");
$stmt->execute();
$stats = $stmt->fetch();

$pageTitle = 'Course Management';
include '../includes/dashboard-layout.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <h2 class="text-lg font-medium text-gray-900">Course Management</h2>
        <p class="text-gray-600">Manage university courses and course allocations</p>
    </div>
    <button id="addCourseBtn" class="bg-nigeria-green text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors">
        Add Course
    </button>
</div>

<!-- Statistics Cards -->
<div class="grid md:grid-cols-5 gap-4 mb-6">
            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_courses']) ?></p>
                        <p class="text-xs text-gray-600">Total Courses</p>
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
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['compulsory_courses']) ?></p>
                        <p class="text-xs text-gray-600">Compulsory</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['elective_courses']) ?></p>
                        <p class="text-xs text-gray-600">Elective</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a1.994 1.994 0 01-1.414.586H7a4 4 0 01-4-4V7a4 4 0 014-4z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_units']) ?></p>
                        <p class="text-xs text-gray-600">Total Units</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-indigo-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['departments_with_courses']) ?></p>
                        <p class="text-xs text-gray-600">Departments</p>
                    </div>
                </div>
            </div>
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

        <!-- Filters -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <form method="GET" class="grid md:grid-cols-6 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Course code or title..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                    <select name="department" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>" <?= $department_filter == $dept['id'] ? 'selected' : '' ?>>
                                <?= $dept['name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Level</label>
                    <select name="level" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Levels</option>
                        <option value="100" <?= $level_filter == 100 ? 'selected' : '' ?>>100 Level</option>
                        <option value="200" <?= $level_filter == 200 ? 'selected' : '' ?>>200 Level</option>
                        <option value="300" <?= $level_filter == 300 ? 'selected' : '' ?>>300 Level</option>
                        <option value="400" <?= $level_filter == 400 ? 'selected' : '' ?>>400 Level</option>
                        <option value="500" <?= $level_filter == 500 ? 'selected' : '' ?>>500 Level</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Semester</label>
                    <select name="semester" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Semesters</option>
                        <option value="1" <?= $semester_filter == 1 ? 'selected' : '' ?>>First Semester</option>
                        <option value="2" <?= $semester_filter == 2 ? 'selected' : '' ?>>Second Semester</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                    <select name="type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Types</option>
                        <option value="compulsory" <?= $type_filter === 'compulsory' ? 'selected' : '' ?>>Compulsory</option>
                        <option value="elective" <?= $type_filter === 'elective' ? 'selected' : '' ?>>Elective</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="submit" class="w-full bg-nigeria-green text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Courses Table -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Course</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statistics</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($courses)): ?>
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                    No courses found for the selected filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($courses as $course): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900"><?= $course['course_code'] ?></p>
                                            <p class="text-sm text-gray-600"><?= $course['course_title'] ?></p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm text-gray-900"><?= $course['department_name'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $course['department_code'] ?></p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm">
                                            <p class="text-gray-900"><?= $course['units'] ?> units • <?= $course['level'] ?>L</p>
                                            <p class="text-gray-500">Semester <?= $course['semester'] ?></p>
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $course['is_elective'] ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800' ?>">
                                                <?= $course['is_elective'] ? 'Elective' : 'Compulsory' ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm">
                                            <p class="text-gray-900"><?= $course['registration_count'] ?> registrations</p>
                                            <p class="text-gray-500"><?= $course['result_count'] ?> results</p>
                                            <p class="text-gray-500"><?= $course['allocation_count'] ?> allocations</p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <div class="flex space-x-2">
                                            <button
                                                onclick="editCourse(<?= htmlspecialchars(json_encode($course)) ?>)"
                                                class="text-nigeria-green hover:text-green-700">
                                                Edit
                                            </button>
                                            <button
                                                onclick="allocateCourse(<?= $course['id'] ?>, '<?= htmlspecialchars($course['course_code']) ?>')"
                                                class="text-blue-600 hover:text-blue-900">
                                                Allocate
                                            </button>
                                            <button
                                                onclick="deleteCourse(<?= $course['id'] ?>, '<?= htmlspecialchars($course['course_code']) ?>')"
                                                class="text-red-600 hover:text-red-900">
                                                Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Course Modal -->
<div id="courseModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-10 mx-auto p-5 border w-full max-w-2xl shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 id="courseModalTitle" class="text-lg font-bold text-gray-900">Add Course</h3>
            <button onclick="closeCourseModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form method="POST" id="courseForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="course_id" id="course_id">

            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label for="course_code" class="block text-sm font-medium text-gray-700 mb-1">Course Code *</label>
                    <input
                        type="text"
                        name="course_code"
                        id="course_code"
                        required
                        maxlength="10"
                        placeholder="e.g., CSC101"
                        style="text-transform: uppercase"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="department_id" class="block text-sm font-medium text-gray-700 mb-1">Department *</label>
                    <select name="department_id" id="department_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Department</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['id'] ?>"><?= $dept['name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label for="course_title" class="block text-sm font-medium text-gray-700 mb-1">Course Title *</label>
                    <input
                        type="text"
                        name="course_title"
                        id="course_title"
                        required
                        placeholder="e.g., Introduction to Computer Science"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="units" class="block text-sm font-medium text-gray-700 mb-1">Units *</label>
                    <select name="units" id="units" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Units</option>
                        <option value="1">1 Unit</option>
                        <option value="2">2 Units</option>
                        <option value="3">3 Units</option>
                        <option value="4">4 Units</option>
                        <option value="5">5 Units</option>
                        <option value="6">6 Units</option>
                    </select>
                </div>

                <div>
                    <label for="level" class="block text-sm font-medium text-gray-700 mb-1">Level *</label>
                    <select name="level" id="level" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Level</option>
                        <option value="100">100 Level</option>
                        <option value="200">200 Level</option>
                        <option value="300">300 Level</option>
                        <option value="400">400 Level</option>
                        <option value="500">500 Level</option>
                    </select>
                </div>

                <div>
                    <label for="semester" class="block text-sm font-medium text-gray-700 mb-1">Semester *</label>
                    <select name="semester" id="semester" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Semester</option>
                        <option value="1">First Semester</option>
                        <option value="2">Second Semester</option>
                    </select>
                </div>

                <div>
                    <label class="flex items-center">
                        <input type="checkbox" name="is_elective" id="is_elective" class="rounded border-gray-300 text-nigeria-green focus:ring-nigeria-green">
                        <span class="ml-2 text-sm text-gray-700">Elective Course</span>
                    </label>
                </div>

                <div class="md:col-span-2">
                    <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                    <textarea
                        name="description"
                        id="description"
                        rows="3"
                        placeholder="Course description (optional)"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    ></textarea>
                </div>
            </div>

            <div class="flex justify-end space-x-4 pt-6">
                <button type="button" onclick="closeCourseModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" id="courseSubmitBtn" name="add_course" class="px-4 py-2 bg-nigeria-green text-white rounded-md hover:bg-green-700">
                    Add Course
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Course Allocation Modal -->
<div id="allocateModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-md shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-900">Allocate Course</h3>
            <button onclick="closeAllocateModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="course_id" id="allocate_course_id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Course</label>
                    <p id="allocate_course_name" class="text-sm text-gray-900"></p>
                </div>

                <div>
                    <label for="staff_id" class="block text-sm font-medium text-gray-700 mb-1">Staff *</label>
                    <select name="staff_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Staff</option>
                        <?php foreach ($staff_list as $staff): ?>
                            <option value="<?= $staff['id'] ?>">
                                <?= $staff['name'] ?> (<?= $staff['staff_id'] ?>) - <?= $staff['department'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="session_id" class="block text-sm font-medium text-gray-700 mb-1">Academic Session *</label>
                    <select name="session_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?= $session['id'] ?>"><?= $session['session_name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="semester_id" class="block text-sm font-medium text-gray-700 mb-1">Semester *</label>
                    <select name="semester_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select Semester</option>
                        <?php foreach ($semesters as $semester): ?>
                            <option value="<?= $semester['id'] ?>"><?= $semester['semester_name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="flex justify-end space-x-4 pt-6">
                <button type="button" onclick="closeAllocateModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" name="allocate_course" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                    Allocate Course
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-md shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-900">Confirm Delete</h3>
            <button onclick="closeDeleteModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <p class="text-gray-600 mb-6">Are you sure you want to delete <span id="deleteCourseName" class="font-semibold"></span>? This action cannot be undone.</p>

        <form method="POST" id="deleteForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="course_id" id="delete_course_id">

            <div class="flex justify-end space-x-4">
                <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" name="delete_course" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700">
                    Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Add course modal
document.getElementById('addCourseBtn').addEventListener('click', function() {
    document.getElementById('courseModalTitle').textContent = 'Add Course';
    document.getElementById('courseSubmitBtn').textContent = 'Add Course';
    document.getElementById('courseSubmitBtn').name = 'add_course';
    document.getElementById('courseForm').reset();
    document.getElementById('course_id').value = '';
    document.getElementById('courseModal').classList.remove('hidden');
});

function editCourse(course) {
    document.getElementById('courseModalTitle').textContent = 'Edit Course';
    document.getElementById('courseSubmitBtn').textContent = 'Update Course';
    document.getElementById('courseSubmitBtn').name = 'edit_course';
    document.getElementById('course_id').value = course.id;
    document.getElementById('course_code').value = course.course_code;
    document.getElementById('course_title').value = course.course_title;
    document.getElementById('department_id').value = course.department_id;
    document.getElementById('units').value = course.units;
    document.getElementById('level').value = course.level;
    document.getElementById('semester').value = course.semester;
    document.getElementById('description').value = course.description || '';
    document.getElementById('is_elective').checked = course.is_elective == 1;
    document.getElementById('courseModal').classList.remove('hidden');
}

function closeCourseModal() {
    document.getElementById('courseModal').classList.add('hidden');
}

function allocateCourse(courseId, courseName) {
    document.getElementById('allocate_course_id').value = courseId;
    document.getElementById('allocate_course_name').textContent = courseName;
    document.getElementById('allocateModal').classList.remove('hidden');
}

function closeAllocateModal() {
    document.getElementById('allocateModal').classList.add('hidden');
}

function deleteCourse(courseId, courseName) {
    document.getElementById('delete_course_id').value = courseId;
    document.getElementById('deleteCourseName').textContent = courseName;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.id === 'courseModal') {
        closeCourseModal();
    }
    if (e.target.id === 'allocateModal') {
        closeAllocateModal();
    }
    if (e.target.id === 'deleteModal') {
        closeDeleteModal();
    }
});

// Auto-uppercase course code
document.getElementById('course_code').addEventListener('input', function() {
    this.value = this.value.toUpperCase();
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>