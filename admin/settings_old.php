<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();

$success_message = '';
$error_message = '';

// Handle form submission
if ($_POST) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error_message = "Invalid CSRF token";
    } else {
        try {
            $db->beginTransaction();

            // Update or insert system settings
            $settings = [
                'max_course_units' => $_POST['max_course_units'],
                'min_attendance_percentage' => $_POST['min_attendance_percentage'],
                'academic_year' => $_POST['academic_year'],
                'current_semester' => $_POST['current_semester'],
                'late_registration_fee' => $_POST['late_registration_fee'],
                'registration_deadline' => $_POST['registration_deadline'],
                'semester_start_date' => $_POST['semester_start_date'],
                'semester_end_date' => $_POST['semester_end_date'],
                'school_name' => $_POST['school_name'],
                'school_address' => $_POST['school_address'],
                'school_phone' => $_POST['school_phone'],
                'school_email' => $_POST['school_email'],
                'enable_late_registration' => isset($_POST['enable_late_registration']) ? 1 : 0,
                'enable_course_registration' => isset($_POST['enable_course_registration']) ? 1 : 0,
                'enable_result_viewing' => isset($_POST['enable_result_viewing']) ? 1 : 0,
                'enable_payment_verification' => isset($_POST['enable_payment_verification']) ? 1 : 0
            ];

            foreach ($settings as $key => $value) {
                $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)");
                $stmt->execute([$key, $value, $_SESSION['user_id']]);
            }

            $db->commit();
            $success_message = "System settings updated successfully!";
        } catch (Exception $e) {
            $db->rollBack();
            $error_message = "Error updating settings: " . $e->getMessage();
        }
    }
}

// Fetch current settings
$current_settings = [];
$stmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $current_settings[$row['setting_key']] = $row['setting_value'];
}

// Default values if settings don't exist
$defaults = [
    'max_course_units' => '24',
    'min_attendance_percentage' => '75',
    'academic_year' => '2024/2025',
    'current_semester' => 'First',
    'late_registration_fee' => '5000',
    'registration_deadline' => date('Y-m-d', strtotime('+30 days')),
    'semester_start_date' => date('Y-m-d'),
    'semester_end_date' => date('Y-m-d', strtotime('+120 days')),
    'school_name' => 'Nigerian University Portal',
    'school_address' => 'University Road, Nigeria',
    'school_phone' => '+234-XXX-XXX-XXXX',
    'school_email' => 'info@university.edu.ng',
    'enable_late_registration' => '1',
    'enable_course_registration' => '1',
    'enable_result_viewing' => '1',
    'enable_payment_verification' => '1'
];

foreach ($defaults as $key => $value) {
    if (!isset($current_settings[$key])) {
        $current_settings[$key] = $value;
    }
}

$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pageTitle = 'System Settings';
include '../includes/dashboard-layout.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <h2 class="text-lg font-medium text-gray-900">System Settings</h2>
    <p class="text-gray-600">Manage system configuration and preferences</p>
</div>
            <!-- <div class="text-center">
                <h2 class="text-2xl font-semibold">Admin Portal</h2>
            </div>
            <nav>
                <a href="dashboard.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                </a>
                <a href="students.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-user-graduate mr-2"></i>Students
                </a>
                <a href="staff.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-chalkboard-teacher mr-2"></i>Staff
                </a>
                <a href="departments.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-building mr-2"></i>Departments
                </a>
                <a href="courses.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-book mr-2"></i>Courses
                </a>
                <a href="payments.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-credit-card mr-2"></i>Payments
                </a>
                <a href="reports.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-nigeria-green-dark">
                    <i class="fas fa-chart-bar mr-2"></i>Reports
                </a>
                <a href="settings.php" class="block py-2.5 px-4 rounded transition duration-200 bg-nigeria-green-dark">
                    <i class="fas fa-cog mr-2"></i>Settings
                </a>
                <a href="../logout.php" class="block py-2.5 px-4 rounded transition duration-200 hover:bg-red-600 mt-8">
                    <i class="fas fa-sign-out-alt mr-2"></i>Logout
                </a>
            </nav>
        </div> -->

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- <header class="bg-white shadow-lg">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between items-center">
                        <h1 class="text-3xl font-bold text-gray-900">System Settings</h1>
                        <div class="flex items-center">
                            <span class="text-gray-700 mr-4">Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                        </div>
                    </div>
                </div>
            </header> -->

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 p-6">
                <?php if ($success_message): ?>
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                        <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-8">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                    <!-- Academic Settings -->
                    <div class="bg-white shadow-md rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">
                            <i class="fas fa-graduation-cap mr-2 text-nigeria-green"></i>Academic Settings
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Maximum Course Units</label>
                                <input type="number" name="max_course_units" value="<?php echo htmlspecialchars($current_settings['max_course_units']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"
                                       min="1" max="50" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Minimum Attendance Percentage</label>
                                <input type="number" name="min_attendance_percentage" value="<?php echo htmlspecialchars($current_settings['min_attendance_percentage']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"
                                       min="0" max="100" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Academic Year</label>
                                <input type="text" name="academic_year" value="<?php echo htmlspecialchars($current_settings['academic_year']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"
                                       placeholder="2024/2025" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Current Semester</label>
                                <select name="current_semester" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                                    <option value="First" <?php echo $current_settings['current_semester'] == 'First' ? 'selected' : ''; ?>>First Semester</option>
                                    <option value="Second" <?php echo $current_settings['current_semester'] == 'Second' ? 'selected' : ''; ?>>Second Semester</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Registration Settings -->
                    <div class="bg-white shadow-md rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">
                            <i class="fas fa-calendar-alt mr-2 text-nigeria-green"></i>Registration Settings
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Registration Deadline</label>
                                <input type="date" name="registration_deadline" value="<?php echo htmlspecialchars($current_settings['registration_deadline']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Late Registration Fee (₦)</label>
                                <input type="number" name="late_registration_fee" value="<?php echo htmlspecialchars($current_settings['late_registration_fee']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green"
                                       min="0" step="100" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Semester Start Date</label>
                                <input type="date" name="semester_start_date" value="<?php echo htmlspecialchars($current_settings['semester_start_date']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Semester End Date</label>
                                <input type="date" name="semester_end_date" value="<?php echo htmlspecialchars($current_settings['semester_end_date']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                        </div>
                    </div>

                    <!-- School Information -->
                    <div class="bg-white shadow-md rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">
                            <i class="fas fa-university mr-2 text-nigeria-green"></i>School Information
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Name</label>
                                <input type="text" name="school_name" value="<?php echo htmlspecialchars($current_settings['school_name']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Email</label>
                                <input type="email" name="school_email" value="<?php echo htmlspecialchars($current_settings['school_email']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Address</label>
                                <textarea name="school_address" rows="3"
                                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required><?php echo htmlspecialchars($current_settings['school_address']); ?></textarea>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">School Phone</label>
                                <input type="tel" name="school_phone" value="<?php echo htmlspecialchars($current_settings['school_phone']); ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green" required>
                            </div>
                        </div>
                    </div>

                    <!-- System Controls -->
                    <div class="bg-white shadow-md rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">
                            <i class="fas fa-toggle-on mr-2 text-nigeria-green"></i>System Controls
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="flex items-center">
                                <input type="checkbox" name="enable_course_registration" id="enable_course_registration"
                                       class="mr-3 h-4 w-4 text-nigeria-green border-gray-300 rounded focus:ring-nigeria-green"
                                       <?php echo $current_settings['enable_course_registration'] ? 'checked' : ''; ?>>
                                <label for="enable_course_registration" class="text-sm font-medium text-gray-700">Enable Course Registration</label>
                            </div>
                            <div class="flex items-center">
                                <input type="checkbox" name="enable_late_registration" id="enable_late_registration"
                                       class="mr-3 h-4 w-4 text-nigeria-green border-gray-300 rounded focus:ring-nigeria-green"
                                       <?php echo $current_settings['enable_late_registration'] ? 'checked' : ''; ?>>
                                <label for="enable_late_registration" class="text-sm font-medium text-gray-700">Enable Late Registration</label>
                            </div>
                            <div class="flex items-center">
                                <input type="checkbox" name="enable_result_viewing" id="enable_result_viewing"
                                       class="mr-3 h-4 w-4 text-nigeria-green border-gray-300 rounded focus:ring-nigeria-green"
                                       <?php echo $current_settings['enable_result_viewing'] ? 'checked' : ''; ?>>
                                <label for="enable_result_viewing" class="text-sm font-medium text-gray-700">Enable Result Viewing</label>
                            </div>
                            <div class="flex items-center">
                                <input type="checkbox" name="enable_payment_verification" id="enable_payment_verification"
                                       class="mr-3 h-4 w-4 text-nigeria-green border-gray-300 rounded focus:ring-nigeria-green"
                                       <?php echo $current_settings['enable_payment_verification'] ? 'checked' : ''; ?>>
                                <label for="enable_payment_verification" class="text-sm font-medium text-gray-700">Enable Payment Verification</label>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="flex justify-end">
                        <button type="submit" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white font-bold py-3 px-8 rounded-lg transition duration-200">
                            <i class="fas fa-save mr-2"></i>Update Settings
                        </button>
                    </div>
                </form>

<script>
        // Auto-save indication
        document.querySelector('form').addEventListener('submit', function() {
            const submitBtn = document.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Updating...';
            submitBtn.disabled = true;
        });

        // Validate date ranges
        document.addEventListener('DOMContentLoaded', function() {
            const startDate = document.querySelector('input[name="semester_start_date"]');
            const endDate = document.querySelector('input[name="semester_end_date"]');
            const regDeadline = document.querySelector('input[name="registration_deadline"]');

            function validateDates() {
                if (startDate.value && endDate.value && startDate.value >= endDate.value) {
                    endDate.setCustomValidity('End date must be after start date');
                } else {
                    endDate.setCustomValidity('');
                }

                if (regDeadline.value && startDate.value && regDeadline.value > startDate.value) {
                    regDeadline.setCustomValidity('Registration deadline should be before semester start');
                } else {
                    regDeadline.setCustomValidity('');
                }
            }

            startDate.addEventListener('change', validateDates);
            endDate.addEventListener('change', validateDates);
            regDeadline.addEventListener('change', validateDates);
        });
    </script>

<?php include '../includes/dashboard-layout-footer.php'; ?>