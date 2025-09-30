<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

requireRole('admin');

$db = new Database();
$success = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['add_department'])) {
            $name = sanitize($_POST['name']);
            $code = strtoupper(sanitize($_POST['code']));
            $faculty = sanitize($_POST['faculty']);
            $hod_id = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;

            // Validation
            if (empty($name) || empty($code) || empty($faculty)) {
                $error = 'Name, code, and faculty are required.';
            } elseif (strlen($code) > 10) {
                $error = 'Department code must be 10 characters or less.';
            } else {
                try {
                    $stmt = $db->prepare("
                        INSERT INTO departments (name, code, faculty, hod_id)
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->execute([$name, $code, $faculty, $hod_id]);
                    $success = 'Department added successfully.';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        if (strpos($e->getMessage(), 'code') !== false) {
                            $error = 'Department code already exists.';
                        } else {
                            $error = 'Department name already exists.';
                        }
                    } else {
                        $error = 'An error occurred while adding the department.';
                    }
                }
            }
        } elseif (isset($_POST['edit_department'])) {
            $dept_id = (int)$_POST['dept_id'];
            $name = sanitize($_POST['name']);
            $code = strtoupper(sanitize($_POST['code']));
            $faculty = sanitize($_POST['faculty']);
            $hod_id = !empty($_POST['hod_id']) ? (int)$_POST['hod_id'] : null;

            // Validation
            if (empty($name) || empty($code) || empty($faculty)) {
                $error = 'Name, code, and faculty are required.';
            } elseif (strlen($code) > 10) {
                $error = 'Department code must be 10 characters or less.';
            } else {
                try {
                    $stmt = $db->prepare("
                        UPDATE departments
                        SET name = ?, code = ?, faculty = ?, hod_id = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $code, $faculty, $hod_id, $dept_id]);
                    $success = 'Department updated successfully.';
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        if (strpos($e->getMessage(), 'code') !== false) {
                            $error = 'Department code already exists.';
                        } else {
                            $error = 'Department name already exists.';
                        }
                    } else {
                        $error = 'An error occurred while updating the department.';
                    }
                }
            }
        } elseif (isset($_POST['delete_department'])) {
            $dept_id = (int)$_POST['dept_id'];

            try {
                // Check if department has students or staff
                $stmt = $db->prepare("SELECT COUNT(*) as student_count FROM students WHERE department_id = ?");
                $stmt->execute([$dept_id]);
                $student_count = $stmt->fetch()['student_count'];

                $stmt = $db->prepare("SELECT COUNT(*) as course_count FROM courses WHERE department_id = ?");
                $stmt->execute([$dept_id]);
                $course_count = $stmt->fetch()['course_count'];

                if ($student_count > 0 || $course_count > 0) {
                    $error = "Cannot delete department. It has $student_count student(s) and $course_count course(s) associated with it.";
                } else {
                    $stmt = $db->prepare("DELETE FROM departments WHERE id = ?");
                    $stmt->execute([$dept_id]);
                    $success = 'Department deleted successfully.';
                }
            } catch (Exception $e) {
                $error = 'An error occurred while deleting the department.';
            }
        }
    }
}

// Get filters
$faculty_filter = isset($_GET['faculty']) ? sanitize($_GET['faculty']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build query
$where_conditions = ["1=1"];
$params = [];

if ($faculty_filter) {
    $where_conditions[] = "d.faculty = ?";
    $params[] = $faculty_filter;
}

if ($search) {
    $where_conditions[] = "(d.name LIKE ? OR d.code LIKE ? OR d.faculty LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

$where_clause = implode(' AND ', $where_conditions);

// Get departments with statistics
$stmt = $db->prepare("
    SELECT d.*,
           CONCAT(hod.first_name, ' ', hod.last_name) as hod_name,
           s.email as hod_email,
           (SELECT COUNT(*) FROM students st WHERE st.department_id = d.id) as student_count,
           (SELECT COUNT(*) FROM courses c WHERE c.department_id = d.id) as course_count,
           (SELECT COUNT(DISTINCT ca.staff_id) FROM course_allocations ca
            JOIN courses c ON ca.course_id = c.id
            WHERE c.department_id = d.id) as staff_count
    FROM departments d
    LEFT JOIN staff hod ON d.hod_id = hod.id
    LEFT JOIN users s ON hod.user_id = s.id
    WHERE $where_clause
    ORDER BY d.faculty, d.name
");
$stmt->execute($params);
$departments = $stmt->fetchAll();

// Get faculty list for filter
$stmt = $db->prepare("SELECT DISTINCT faculty FROM departments ORDER BY faculty");
$stmt->execute();
$faculties = $stmt->fetchAll();

// Get staff for HOD selection
$stmt = $db->prepare("
    SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as name, s.staff_id, u.email
    FROM staff s
    JOIN users u ON s.user_id = u.id
    WHERE u.is_active = 1
    ORDER BY s.first_name, s.last_name
");
$stmt->execute();
$staff_list = $stmt->fetchAll();

// Get statistics
$stmt = $db->prepare("
    SELECT
        COUNT(*) as total_departments,
        COUNT(DISTINCT faculty) as total_faculties,
        SUM((SELECT COUNT(*) FROM students WHERE department_id = departments.id)) as total_students,
        SUM((SELECT COUNT(*) FROM courses WHERE department_id = departments.id)) as total_courses
    FROM departments
");
$stmt->execute();
$stats = $stmt->fetch();

$pageTitle = 'Department Management';
include '../includes/dashboard-layout.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <div>
        <h2 class="text-lg font-medium text-gray-900">Department Management</h2>
        <p class="text-gray-600">Manage university departments and faculties</p>
    </div>
    <button id="addDeptBtn" class="bg-nigeria-green text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors">
        Add Department
    </button>
</div>

<!-- Statistics Cards -->
<div class="grid md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_departments']) ?></p>
                        <p class="text-xs text-gray-600">Departments</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_faculties']) ?></p>
                        <p class="text-xs text-gray-600">Faculties</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_students']) ?></p>
                        <p class="text-xs text-gray-600">Students</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-4">
                <div class="flex items-center">
                    <div class="w-10 h-10 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-lg font-bold text-gray-900"><?= number_format($stats['total_courses']) ?></p>
                        <p class="text-xs text-gray-600">Courses</p>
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
            <form method="GET" class="grid md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <input
                        type="text"
                        name="search"
                        value="<?= htmlspecialchars($search) ?>"
                        placeholder="Department name, code, or faculty..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Faculty</label>
                    <select name="faculty" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">All Faculties</option>
                        <?php foreach ($faculties as $faculty): ?>
                            <option value="<?= $faculty['faculty'] ?>" <?= $faculty_filter === $faculty['faculty'] ? 'selected' : '' ?>>
                                <?= $faculty['faculty'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="submit" class="w-full bg-nigeria-green text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Departments Table -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Faculty</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Head of Department</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statistics</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($departments)): ?>
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                    No departments found for the selected filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($departments as $dept): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900"><?= $dept['name'] ?></p>
                                            <p class="text-sm text-gray-500"><?= $dept['code'] ?></p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="text-sm text-gray-900"><?= $dept['faculty'] ?></span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($dept['hod_name']): ?>
                                            <div>
                                                <p class="text-sm font-medium text-gray-900"><?= $dept['hod_name'] ?></p>
                                                <p class="text-sm text-gray-500"><?= $dept['hod_email'] ?></p>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-sm text-gray-500">Not assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm">
                                            <p class="text-gray-900"><?= $dept['student_count'] ?> students</p>
                                            <p class="text-gray-500"><?= $dept['course_count'] ?> courses</p>
                                            <p class="text-gray-500"><?= $dept['staff_count'] ?> staff</p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                        <button
                                            onclick="editDepartment(<?= htmlspecialchars(json_encode($dept)) ?>)"
                                            class="text-nigeria-green hover:text-green-700">
                                            Edit
                                        </button>
                                        <button
                                            onclick="deleteDepartment(<?= $dept['id'] ?>, '<?= htmlspecialchars($dept['name']) ?>')"
                                            class="text-red-600 hover:text-red-900">
                                            Delete
                                        </button>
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

<!-- Add/Edit Department Modal -->
<div id="deptModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
    <div class="relative top-20 mx-auto p-5 border w-full max-w-md shadow-lg rounded-md bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 id="modalTitle" class="text-lg font-bold text-gray-900">Add Department</h3>
            <button onclick="closeDeptModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <form method="POST" id="deptForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="dept_id" id="dept_id">

            <div class="space-y-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Department Name *</label>
                    <input
                        type="text"
                        name="name"
                        id="name"
                        required
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="code" class="block text-sm font-medium text-gray-700 mb-1">Department Code *</label>
                    <input
                        type="text"
                        name="code"
                        id="code"
                        required
                        maxlength="10"
                        placeholder="e.g., CSC, ENG, MED"
                        style="text-transform: uppercase"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="faculty" class="block text-sm font-medium text-gray-700 mb-1">Faculty *</label>
                    <input
                        type="text"
                        name="faculty"
                        id="faculty"
                        required
                        placeholder="e.g., Science, Engineering, Medicine"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                    >
                </div>

                <div>
                    <label for="hod_id" class="block text-sm font-medium text-gray-700 mb-1">Head of Department</label>
                    <select name="hod_id" id="hod_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="">Select HOD (Optional)</option>
                        <?php foreach ($staff_list as $staff): ?>
                            <option value="<?= $staff['id'] ?>">
                                <?= $staff['name'] ?> (<?= $staff['staff_id'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="flex justify-end space-x-4 pt-6">
                <button type="button" onclick="closeDeptModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" id="submitBtn" name="add_department" class="px-4 py-2 bg-nigeria-green text-white rounded-md hover:bg-green-700">
                    Add Department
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

        <p class="text-gray-600 mb-6">Are you sure you want to delete <span id="deleteDeptName" class="font-semibold"></span>? This action cannot be undone.</p>

        <form method="POST" id="deleteForm">
            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
            <input type="hidden" name="dept_id" id="delete_dept_id">

            <div class="flex justify-end space-x-4">
                <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit" name="delete_department" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700">
                    Delete
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Add department modal
document.getElementById('addDeptBtn').addEventListener('click', function() {
    document.getElementById('modalTitle').textContent = 'Add Department';
    document.getElementById('submitBtn').textContent = 'Add Department';
    document.getElementById('submitBtn').name = 'add_department';
    document.getElementById('deptForm').reset();
    document.getElementById('dept_id').value = '';
    document.getElementById('deptModal').classList.remove('hidden');
});

function editDepartment(dept) {
    document.getElementById('modalTitle').textContent = 'Edit Department';
    document.getElementById('submitBtn').textContent = 'Update Department';
    document.getElementById('submitBtn').name = 'edit_department';
    document.getElementById('dept_id').value = dept.id;
    document.getElementById('name').value = dept.name;
    document.getElementById('code').value = dept.code;
    document.getElementById('faculty').value = dept.faculty;
    document.getElementById('hod_id').value = dept.hod_id || '';
    document.getElementById('deptModal').classList.remove('hidden');
}

function closeDeptModal() {
    document.getElementById('deptModal').classList.add('hidden');
}

function deleteDepartment(deptId, deptName) {
    document.getElementById('delete_dept_id').value = deptId;
    document.getElementById('deleteDeptName').textContent = deptName;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.id === 'deptModal') {
        closeDeptModal();
    }
    if (e.target.id === 'deleteModal') {
        closeDeleteModal();
    }
});

// Auto-uppercase department code
document.getElementById('code').addEventListener('input', function() {
    this.value = this.value.toUpperCase();
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>