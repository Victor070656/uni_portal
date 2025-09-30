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
                'grade_release_date' => $_POST['grade_release_date'],
                'allow_late_registration' => isset($_POST['allow_late_registration']) ? 1 : 0,
                'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
                'enable_notifications' => isset($_POST['enable_notifications']) ? 1 : 0
            ];

            foreach ($settings as $key => $value) {
                $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
                                      ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                $stmt->execute([$key, $value]);
            }

            $db->commit();
            $success_message = "Settings updated successfully";
        } catch (Exception $e) {
            $db->rollBack();
            $error_message = "Error updating settings: " . $e->getMessage();
        }
    }
}

// Get current settings
$current_settings = [];
try {
    $stmt = $db->prepare("SELECT setting_key, setting_value FROM system_settings");
    $stmt->execute();
    $settings_data = $stmt->fetchAll();

    foreach ($settings_data as $setting) {
        $current_settings[$setting['setting_key']] = $setting['setting_value'];
    }
} catch (Exception $e) {
    // If table doesn't exist, create it
    try {
        $db->query("CREATE TABLE IF NOT EXISTS system_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(255) UNIQUE,
            setting_value TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
    } catch (Exception $e2) {
        $error_message = "Error accessing settings: " . $e2->getMessage();
    }
}

// Set default values if not present
$defaults = [
    'max_course_units' => '24',
    'min_attendance_percentage' => '75',
    'academic_year' => date('Y') . '/' . (date('Y') + 1),
    'current_semester' => '1',
    'late_registration_fee' => '5000',
    'registration_deadline' => date('Y-m-d', strtotime('+30 days')),
    'semester_start_date' => date('Y-m-d'),
    'semester_end_date' => date('Y-m-d', strtotime('+120 days')),
    'grade_release_date' => date('Y-m-d', strtotime('+130 days')),
    'allow_late_registration' => '1',
    'maintenance_mode' => '0',
    'enable_notifications' => '1'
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

<!-- Success/Error Messages -->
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

<!-- Settings Form -->
<div class="bg-white rounded-lg shadow p-6">
    <form method="POST" class="space-y-8">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

        <!-- Academic Settings -->
        <div>
            <h3 class="text-lg font-medium text-gray-900 mb-4">Academic Settings</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Maximum Course Units</label>
                    <input type="number" name="max_course_units" value="<?php echo htmlspecialchars($current_settings['max_course_units']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                           min="1" max="50" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Minimum Attendance Percentage</label>
                    <input type="number" name="min_attendance_percentage" value="<?php echo htmlspecialchars($current_settings['min_attendance_percentage']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                           min="0" max="100" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Academic Year</label>
                    <input type="text" name="academic_year" value="<?php echo htmlspecialchars($current_settings['academic_year']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                           placeholder="2023/2024" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Current Semester</label>
                    <select name="current_semester" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent" required>
                        <option value="1" <?php echo $current_settings['current_semester'] == '1' ? 'selected' : ''; ?>>First Semester</option>
                        <option value="2" <?php echo $current_settings['current_semester'] == '2' ? 'selected' : ''; ?>>Second Semester</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Registration Settings -->
        <div>
            <h3 class="text-lg font-medium text-gray-900 mb-4">Registration Settings</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Late Registration Fee (₦)</label>
                    <input type="number" name="late_registration_fee" value="<?php echo htmlspecialchars($current_settings['late_registration_fee']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                           min="0" step="100" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Registration Deadline</label>
                    <input type="date" name="registration_deadline" value="<?php echo htmlspecialchars($current_settings['registration_deadline']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent" required>
                </div>

                <div class="md:col-span-2">
                    <label class="flex items-center">
                        <input type="checkbox" name="allow_late_registration" value="1" <?php echo $current_settings['allow_late_registration'] ? 'checked' : ''; ?>
                               class="rounded border-gray-300 text-nigeria-green shadow-sm focus:border-nigeria-green focus:ring focus:ring-nigeria-green focus:ring-opacity-50">
                        <span class="ml-2 text-sm text-gray-700">Allow late registration (with fee)</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Semester Dates -->
        <div>
            <h3 class="text-lg font-medium text-gray-900 mb-4">Semester Dates</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Semester Start Date</label>
                    <input type="date" name="semester_start_date" value="<?php echo htmlspecialchars($current_settings['semester_start_date']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Semester End Date</label>
                    <input type="date" name="semester_end_date" value="<?php echo htmlspecialchars($current_settings['semester_end_date']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Grade Release Date</label>
                    <input type="date" name="grade_release_date" value="<?php echo htmlspecialchars($current_settings['grade_release_date']); ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent" required>
                </div>
            </div>
        </div>

        <!-- System Settings -->
        <div>
            <h3 class="text-lg font-medium text-gray-900 mb-4">System Settings</h3>
            <div class="space-y-4">
                <label class="flex items-center">
                    <input type="checkbox" name="maintenance_mode" value="1" <?php echo $current_settings['maintenance_mode'] ? 'checked' : ''; ?>
                           class="rounded border-gray-300 text-nigeria-green shadow-sm focus:border-nigeria-green focus:ring focus:ring-nigeria-green focus:ring-opacity-50">
                    <span class="ml-2 text-sm text-gray-700">Maintenance Mode (restricts access to admin only)</span>
                </label>

                <label class="flex items-center">
                    <input type="checkbox" name="enable_notifications" value="1" <?php echo $current_settings['enable_notifications'] ? 'checked' : ''; ?>
                           class="rounded border-gray-300 text-nigeria-green shadow-sm focus:border-nigeria-green focus:ring focus:ring-nigeria-green focus:ring-opacity-50">
                    <span class="ml-2 text-sm text-gray-700">Enable System Notifications</span>
                </label>
            </div>
        </div>

        <!-- Submit Button -->
        <div class="pt-6 border-t border-gray-200">
            <button type="submit" class="bg-nigeria-green hover:bg-nigeria-green-dark text-white font-bold py-3 px-8 rounded-lg transition duration-200">
                <i class="fas fa-save mr-2"></i>Update Settings
            </button>
        </div>
    </form>
</div>

<script>
// Auto-save indication
document.querySelector('form').addEventListener('submit', function() {
    const submitBtn = document.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Updating...';
    submitBtn.disabled = true;
});

// Date validation
document.addEventListener('DOMContentLoaded', function() {
    const regDeadline = document.querySelector('input[name="registration_deadline"]');
    const startDate = document.querySelector('input[name="semester_start_date"]');
    const endDate = document.querySelector('input[name="semester_end_date"]');

    function validateDates() {
        const regDate = new Date(regDeadline.value);
        const semStart = new Date(startDate.value);
        const semEnd = new Date(endDate.value);

        if (regDate > semStart) {
            regDeadline.setCustomValidity('Registration deadline must be before semester start date');
        } else {
            regDeadline.setCustomValidity('');
        }

        if (semStart >= semEnd) {
            endDate.setCustomValidity('Semester end date must be after start date');
        } else {
            endDate.setCustomValidity('');
        }
    }

    startDate.addEventListener('change', validateDates);
    endDate.addEventListener('change', validateDates);
    regDeadline.addEventListener('change', validateDates);
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>