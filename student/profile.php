<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('student');

$db = new Database();
$success = '';
$error = '';

// Get student info
$stmt = $db->prepare("
    SELECT s.*, d.name as department_name, d.faculty,
           u.email, u.created_at as registration_date
    FROM students s
    JOIN departments d ON s.department_id = d.id
    JOIN users u ON s.user_id = u.id
    WHERE s.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['update_profile'])) {
            $first_name = sanitize($_POST['first_name']);
            $last_name = sanitize($_POST['last_name']);
            $middle_name = sanitize($_POST['middle_name']);
            $phone = sanitize($_POST['phone']);
            $address = sanitize($_POST['address']);
            $state_of_origin = sanitize($_POST['state_of_origin']);
            $lga = sanitize($_POST['lga']);
            $next_of_kin = sanitize($_POST['next_of_kin']);
            $next_of_kin_phone = sanitize($_POST['next_of_kin_phone']);
            $date_of_birth = sanitize($_POST['date_of_birth']);

            // Validation
            if (empty($first_name) || empty($last_name)) {
                $error = 'First name and last name are required.';
            } elseif (!empty($phone) && !preg_match('/^[0-9+\-\s()]+$/', $phone)) {
                $error = 'Please enter a valid phone number.';
            } elseif (!empty($next_of_kin_phone) && !preg_match('/^[0-9+\-\s()]+$/', $next_of_kin_phone)) {
                $error = 'Please enter a valid next of kin phone number.';
            } elseif (!empty($date_of_birth) && strtotime($date_of_birth) > strtotime('-16 years')) {
                $error = 'You must be at least 16 years old.';
            } else {
                try {
                    $stmt = $db->prepare("
                        UPDATE students
                        SET first_name = ?, last_name = ?, middle_name = ?, phone = ?,
                            address = ?, state_of_origin = ?, lga = ?, next_of_kin = ?,
                            next_of_kin_phone = ?, date_of_birth = ?, updated_at = NOW()
                        WHERE user_id = ?
                    ");
                    $stmt->execute([
                        $first_name, $last_name, $middle_name, $phone, $address,
                        $state_of_origin, $lga, $next_of_kin, $next_of_kin_phone,
                        $date_of_birth ?: null, $_SESSION['user_id']
                    ]);

                    $success = 'Profile updated successfully.';

                    // Refresh student data
                    $stmt = $db->prepare("
                        SELECT s.*, d.name as department_name, d.faculty,
                               u.email, u.created_at as registration_date
                        FROM students s
                        JOIN departments d ON s.department_id = d.id
                        JOIN users u ON s.user_id = u.id
                        WHERE s.user_id = ?
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    $student = $stmt->fetch();
                } catch (Exception $e) {
                    $error = 'An error occurred while updating your profile.';
                }
            }
        } elseif (isset($_POST['change_password'])) {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];

            // Validation
            if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                $error = 'All password fields are required.';
            } elseif ($new_password !== $confirm_password) {
                $error = 'New passwords do not match.';
            } elseif (strlen($new_password) < 6) {
                $error = 'New password must be at least 6 characters long.';
            } else {
                // Verify current password
                $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch();

                if ($user['password_hash'] !== $current_password) {
                    $error = 'Current password is incorrect.';
                } else {
                    try {
                        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                        $stmt->execute([$new_password, $_SESSION['user_id']]);
                        $success = 'Password changed successfully.';
                    } catch (Exception $e) {
                        $error = 'An error occurred while changing your password.';
                    }
                }
            }
        }
    }
}

// Get academic statistics
$stmt = $db->prepare("
    SELECT
        COUNT(DISTINCT cr.course_id) as total_courses_registered,
        SUM(c.units) as total_units_registered,
        COUNT(DISTINCT r.course_id) as courses_completed,
        AVG(r.gpa_points) as current_gpa
    FROM course_registrations cr
    LEFT JOIN courses c ON cr.course_id = c.id
    LEFT JOIN results r ON cr.course_id = r.course_id AND cr.student_id = r.student_id
    WHERE cr.student_id = ? AND cr.status = 'approved'
");
$stmt->execute([$student['id']]);
$stats = $stmt->fetch();

$pageTitle = 'My Profile';
include '../includes/dashboard-layout.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <p class="text-gray-600">Manage your personal information and account settings</p>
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

        <div class="grid lg:grid-cols-3 gap-6">
            <!-- Profile Summary -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="text-center">
                        <div class="w-24 h-24 bg-nigeria-green rounded-full flex items-center justify-center mx-auto mb-4">
                            <span class="text-2xl font-bold text-white">
                                <?= strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)) ?>
                            </span>
                        </div>
                        <h3 class="text-lg font-semibold text-gray-900">
                            <?= $student['first_name'] ?> <?= $student['last_name'] ?>
                        </h3>
                        <p class="text-sm text-gray-600"><?= $student['matric_number'] ?></p>
                        <p class="text-sm text-gray-600"><?= $student['department_name'] ?></p>
                        <p class="text-sm text-gray-600"><?= $student['level'] ?>L Student</p>
                    </div>

                    <div class="mt-6 space-y-3">
                        <div class="flex justify-between">
                            <span class="text-sm font-medium text-gray-500">Year Admitted</span>
                            <span class="text-sm text-gray-900"><?= $student['year_admitted'] ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm font-medium text-gray-500">Faculty</span>
                            <span class="text-sm text-gray-900"><?= $student['faculty'] ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm font-medium text-gray-500">Email</span>
                            <span class="text-sm text-gray-900"><?= $student['email'] ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm font-medium text-gray-500">Status</span>
                            <span class="text-sm text-green-600 font-medium">Active</span>
                        </div>
                    </div>
                </div>

                <!-- Academic Statistics -->
                <div class="bg-white rounded-lg shadow p-6 mt-6">
                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Academic Overview</h4>

                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-medium text-gray-500">Courses Registered</span>
                            <span class="text-sm font-bold text-gray-900"><?= $stats['total_courses_registered'] ?: 0 ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-medium text-gray-500">Total Units</span>
                            <span class="text-sm font-bold text-gray-900"><?= $stats['total_units_registered'] ?: 0 ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-medium text-gray-500">Completed</span>
                            <span class="text-sm font-bold text-gray-900"><?= $stats['courses_completed'] ?: 0 ?></span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-medium text-gray-500">Current GPA</span>
                            <span class="text-sm font-bold text-nigeria-green">
                                <?= $stats['current_gpa'] ? number_format($stats['current_gpa'], 2) : 'N/A' ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Profile Form -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow">
                    <!-- Tabs -->
                    <div class="border-b border-gray-200">
                        <nav class="-mb-px flex space-x-8 px-6">
                            <button onclick="showTab('personal')" id="personal-tab" class="tab-button border-b-2 border-nigeria-green text-nigeria-green py-4 px-1 text-sm font-medium">
                                Personal Information
                            </button>
                            <button onclick="showTab('security')" id="security-tab" class="tab-button border-b-2 border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 py-4 px-1 text-sm font-medium">
                                Security Settings
                            </button>
                        </nav>
                    </div>

                    <!-- Personal Information Tab -->
                    <div id="personal-content" class="tab-content p-6">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                            <div class="grid md:grid-cols-2 gap-6">
                                <div>
                                    <label for="first_name" class="block text-sm font-medium text-gray-700 mb-1">First Name *</label>
                                    <input
                                        type="text"
                                        name="first_name"
                                        id="first_name"
                                        value="<?= htmlspecialchars($student['first_name']) ?>"
                                        required
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="last_name" class="block text-sm font-medium text-gray-700 mb-1">Last Name *</label>
                                    <input
                                        type="text"
                                        name="last_name"
                                        id="last_name"
                                        value="<?= htmlspecialchars($student['last_name']) ?>"
                                        required
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="middle_name" class="block text-sm font-medium text-gray-700 mb-1">Middle Name</label>
                                    <input
                                        type="text"
                                        name="middle_name"
                                        id="middle_name"
                                        value="<?= htmlspecialchars($student['middle_name']) ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="date_of_birth" class="block text-sm font-medium text-gray-700 mb-1">Date of Birth</label>
                                    <input
                                        type="date"
                                        name="date_of_birth"
                                        id="date_of_birth"
                                        value="<?= $student['date_of_birth'] ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone Number</label>
                                    <input
                                        type="tel"
                                        name="phone"
                                        id="phone"
                                        value="<?= htmlspecialchars($student['phone']) ?>"
                                        placeholder="e.g., +234-800-000-0000"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="state_of_origin" class="block text-sm font-medium text-gray-700 mb-1">State of Origin</label>
                                    <input
                                        type="text"
                                        name="state_of_origin"
                                        id="state_of_origin"
                                        value="<?= htmlspecialchars($student['state_of_origin']) ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="lga" class="block text-sm font-medium text-gray-700 mb-1">Local Government Area</label>
                                    <input
                                        type="text"
                                        name="lga"
                                        id="lga"
                                        value="<?= htmlspecialchars($student['lga']) ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div class="md:col-span-2">
                                    <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                                    <textarea
                                        name="address"
                                        id="address"
                                        rows="3"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    ><?= htmlspecialchars($student['address']) ?></textarea>
                                </div>

                                <div>
                                    <label for="next_of_kin" class="block text-sm font-medium text-gray-700 mb-1">Next of Kin</label>
                                    <input
                                        type="text"
                                        name="next_of_kin"
                                        id="next_of_kin"
                                        value="<?= htmlspecialchars($student['next_of_kin']) ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="next_of_kin_phone" class="block text-sm font-medium text-gray-700 mb-1">Next of Kin Phone</label>
                                    <input
                                        type="tel"
                                        name="next_of_kin_phone"
                                        id="next_of_kin_phone"
                                        value="<?= htmlspecialchars($student['next_of_kin_phone']) ?>"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>
                            </div>

                            <div class="flex justify-end mt-6">
                                <button
                                    type="submit"
                                    name="update_profile"
                                    class="bg-nigeria-green text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors"
                                >
                                    Update Profile
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Security Settings Tab -->
                    <div id="security-content" class="tab-content p-6 hidden">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                            <div class="max-w-md space-y-4">
                                <div>
                                    <label for="current_password" class="block text-sm font-medium text-gray-700 mb-1">Current Password *</label>
                                    <input
                                        type="password"
                                        name="current_password"
                                        id="current_password"
                                        required
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div>
                                    <label for="new_password" class="block text-sm font-medium text-gray-700 mb-1">New Password *</label>
                                    <input
                                        type="password"
                                        name="new_password"
                                        id="new_password"
                                        required
                                        minlength="6"
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                    <p class="text-xs text-gray-500 mt-1">Minimum 6 characters</p>
                                </div>

                                <div>
                                    <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password *</label>
                                    <input
                                        type="password"
                                        name="confirm_password"
                                        id="confirm_password"
                                        required
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                    >
                                </div>

                                <div class="flex justify-end pt-4">
                                    <button
                                        type="submit"
                                        name="change_password"
                                        class="bg-red-600 text-white px-6 py-2 rounded-lg hover:bg-red-700 transition-colors"
                                    >
                                        Change Password
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => content.classList.add('hidden'));

    // Remove active styling from all tabs
    const tabButtons = document.querySelectorAll('.tab-button');
    tabButtons.forEach(button => {
        button.classList.remove('border-nigeria-green', 'text-nigeria-green');
        button.classList.add('border-transparent', 'text-gray-500');
    });

    // Show selected tab content
    document.getElementById(tabName + '-content').classList.remove('hidden');

    // Add active styling to selected tab
    const activeTab = document.getElementById(tabName + '-tab');
    activeTab.classList.remove('border-transparent', 'text-gray-500');
    activeTab.classList.add('border-nigeria-green', 'text-nigeria-green');
}

// Password confirmation validation
document.getElementById('confirm_password').addEventListener('input', function() {
    const newPassword = document.getElementById('new_password').value;
    const confirmPassword = this.value;

    if (newPassword !== confirmPassword) {
        this.setCustomValidity('Passwords do not match');
    } else {
        this.setCustomValidity('');
    }
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>