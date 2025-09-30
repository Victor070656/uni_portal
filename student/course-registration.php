<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('student');

$db = new Database();

// Get student info
$stmt = $db->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get current semester and session
$stmt = $db->prepare("SELECT * FROM semesters WHERE is_current = 1");
$stmt->execute();
$currentSemester = $stmt->fetch();

$stmt = $db->prepare("SELECT * FROM academic_sessions WHERE is_current = 1");
$stmt->execute();
$currentSession = $stmt->fetch();

// Check if registration is open
$stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'current_registration_open'");
$stmt->execute();
$registrationOpen = $stmt->fetchColumn() == '1';

// Get system settings
$stmt = $db->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('max_course_units', 'min_course_units')");
$stmt->execute();
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$maxUnits = $settings['max_course_units'] ?? 24;
$minUnits = $settings['min_course_units'] ?? 15;

$success = '';
$error = '';

// Handle course registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_courses'])) {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } elseif (!$registrationOpen) {
        $error = 'Course registration is currently closed.';
    } else {
        $selectedCourses = $_POST['courses'] ?? [];

        if (empty($selectedCourses)) {
            $error = 'Please select at least one course.';
        } else {
            try {
                $db->getConnection()->beginTransaction();

                // Get course details
                $courseIds = implode(',', array_fill(0, count($selectedCourses), '?'));
                $stmt = $db->prepare("
                    SELECT id, course_code, units
                    FROM courses
                    WHERE id IN ($courseIds) AND level = ? AND semester = ?
                ");
                $params = array_merge($selectedCourses, [$student['level'], $currentSemester['semester_name'] === 'First Semester' ? 1 : 2]);
                $stmt->execute($params);
                $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $totalUnits = array_sum(array_column($courses, 'units'));

                // Validate unit limits
                if ($totalUnits < $minUnits) {
                    $error = "Total units ($totalUnits) is below the minimum required ($minUnits units).";
                } elseif ($totalUnits > $maxUnits) {
                    $error = "Total units ($totalUnits) exceeds the maximum allowed ($maxUnits units).";
                } else {
                    // Check for existing registrations
                    $stmt = $db->prepare("
                        SELECT course_id FROM course_registrations
                        WHERE student_id = ? AND session_id = ? AND semester_id = ?
                    ");
                    $stmt->execute([$student['id'], $currentSession['id'], $currentSemester['id']]);
                    $existingRegistrations = $stmt->fetchAll(PDO::FETCH_COLUMN);

                    // Remove existing registrations first
                    if (!empty($existingRegistrations)) {
                        $stmt = $db->prepare("
                            DELETE FROM course_registrations
                            WHERE student_id = ? AND session_id = ? AND semester_id = ?
                        ");
                        $stmt->execute([$student['id'], $currentSession['id'], $currentSemester['id']]);
                    }

                    // Insert new registrations
                    $stmt = $db->prepare("
                        INSERT INTO course_registrations (student_id, course_id, session_id, semester_id)
                        VALUES (?, ?, ?, ?)
                    ");

                    foreach ($courses as $course) {
                        $stmt->execute([$student['id'], $course['id'], $currentSession['id'], $currentSemester['id']]);
                    }

                    $db->getConnection()->commit();
                    $success = 'Course registration completed successfully! Total units: ' . $totalUnits;
                }
            } catch (Exception $e) {
                $db->getConnection()->rollback();
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}

// Get available courses for current level and semester
$semester = $currentSemester['semester_name'] === 'First Semester' ? 1 : 2;
$stmt = $db->prepare("
    SELECT c.*, d.name as department_name,
           CASE WHEN cr.id IS NOT NULL THEN 1 ELSE 0 END as is_registered
    FROM courses c
    JOIN departments d ON c.department_id = d.id
    LEFT JOIN course_registrations cr ON c.id = cr.course_id
        AND cr.student_id = ? AND cr.session_id = ? AND cr.semester_id = ?
    WHERE c.level = ? AND c.semester = ?
        AND (c.department_id = ? OR c.is_elective = 1)
    ORDER BY c.course_code
");
$stmt->execute([$student['id'], $currentSession['id'], $currentSemester['id'], $student['level'], $semester, $student['department_id']]);
$availableCourses = $stmt->fetchAll();

// Get currently registered courses
$registeredCourses = array_filter($availableCourses, function($course) {
    return $course['is_registered'] == 1;
});

$currentUnits = array_sum(array_column($registeredCourses, 'units'));

$pageTitle = 'Course Registration';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h1 class="text-2xl font-bold text-gray-900 mb-2">Course Registration</h1>
            <div class="grid md:grid-cols-4 gap-4 text-sm">
                <div>
                    <p class="text-gray-600">Academic Session</p>
                    <p class="font-semibold"><?= $currentSession['session_name'] ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Semester</p>
                    <p class="font-semibold"><?= $currentSemester['semester_name'] ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Your Level</p>
                    <p class="font-semibold"><?= $student['level'] ?> Level</p>
                </div>
                <div>
                    <p class="text-gray-600">Registration Status</p>
                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $registrationOpen ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                        <?= $registrationOpen ? 'Open' : 'Closed' ?>
                    </span>
                </div>
            </div>
        </div>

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

        <?php if (!$registrationOpen): ?>
            <div class="bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded mb-6">
                <div class="flex">
                    <svg class="w-5 h-5 text-yellow-400 mr-2 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                    </svg>
                    <div>
                        <p class="font-medium">Registration Closed</p>
                        <p class="text-sm">Course registration is currently closed. Contact the academic office for assistance.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid lg:grid-cols-3 gap-6">
            <!-- Course Selection -->
            <div class="lg:col-span-2">
                <div class="bg-white rounded-lg shadow">
                    <div class="p-6 border-b">
                        <h2 class="text-xl font-semibold text-gray-900">Available Courses</h2>
                        <p class="text-sm text-gray-600 mt-1">
                            Select courses for <?= $student['level'] ?> Level - <?= $currentSemester['semester_name'] ?>
                        </p>
                    </div>

                    <form method="POST" id="registrationForm">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                        <div class="p-6">
                            <?php if (empty($availableCourses)): ?>
                                <p class="text-gray-500 text-center py-8">No courses available for your current level and semester.</p>
                            <?php else: ?>
                                <div class="space-y-4">
                                    <?php foreach ($availableCourses as $course): ?>
                                        <div class="border rounded-lg p-4 hover:bg-gray-50 course-item">
                                            <label class="flex items-start cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    name="courses[]"
                                                    value="<?= $course['id'] ?>"
                                                    data-units="<?= $course['units'] ?>"
                                                    <?= $course['is_registered'] ? 'checked' : '' ?>
                                                    <?= !$registrationOpen ? 'disabled' : '' ?>
                                                    class="mt-1 mr-3 course-checkbox"
                                                >
                                                <div class="flex-1">
                                                    <div class="flex justify-between items-start">
                                                        <div>
                                                            <h4 class="font-semibold text-gray-900"><?= $course['course_code'] ?></h4>
                                                            <h5 class="text-gray-700 mb-1"><?= $course['course_title'] ?></h5>
                                                            <div class="flex items-center space-x-4 text-sm text-gray-600">
                                                                <span><?= $course['units'] ?> units</span>
                                                                <span><?= $course['is_elective'] ? 'Elective' : 'Core' ?></span>
                                                                <?php if ($course['department_name'] !== $student['department_name']): ?>
                                                                    <span class="text-blue-600"><?= $course['department_name'] ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                        <span class="text-lg font-semibold text-gray-900"><?= $course['units'] ?></span>
                                                    </div>
                                                    <?php if ($course['description']): ?>
                                                        <p class="text-sm text-gray-600 mt-2"><?= $course['description'] ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($registrationOpen && !empty($availableCourses)): ?>
                            <div class="p-6 border-t bg-gray-50">
                                <button
                                    type="submit"
                                    name="register_courses"
                                    class="w-full bg-nigeria-green text-white py-3 px-4 rounded-lg font-semibold hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:ring-offset-2 transition-colors"
                                >
                                    Register Selected Courses
                                </button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- Registration Summary -->
            <div class="space-y-6">
                <!-- Unit Summary -->
                <div class="bg-white rounded-lg shadow">
                    <div class="p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Unit Summary</h3>
                    </div>
                    <div class="p-6">
                        <div class="space-y-4">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Currently Registered:</span>
                                <span class="font-semibold" id="current-units"><?= $currentUnits ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Selected Units:</span>
                                <span class="font-semibold" id="selected-units">0</span>
                            </div>
                            <div class="flex justify-between border-t pt-4">
                                <span class="text-gray-900 font-medium">Total Units:</span>
                                <span class="font-bold text-lg" id="total-units"><?= $currentUnits ?></span>
                            </div>
                        </div>

                        <div class="mt-6">
                            <div class="flex justify-between text-sm text-gray-600 mb-2">
                                <span>Unit Range</span>
                                <span><?= $minUnits ?> - <?= $maxUnits ?> units</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-3">
                                <div
                                    id="units-progress"
                                    class="bg-nigeria-green h-3 rounded-full transition-all duration-300"
                                    style="width: <?= min(($currentUnits / $maxUnits) * 100, 100) ?>%"
                                ></div>
                            </div>
                            <div class="flex justify-between text-xs text-gray-500 mt-1">
                                <span><?= $minUnits ?></span>
                                <span id="units-status" class="font-medium">
                                    <?php
                                    if ($currentUnits < $minUnits) {
                                        echo 'Below minimum';
                                    } elseif ($currentUnits > $maxUnits) {
                                        echo 'Exceeds maximum';
                                    } else {
                                        echo 'Within range';
                                    }
                                    ?>
                                </span>
                                <span><?= $maxUnits ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Currently Registered -->
                <?php if (!empty($registeredCourses)): ?>
                    <div class="bg-white rounded-lg shadow">
                        <div class="p-6 border-b">
                            <h3 class="text-lg font-semibold text-gray-900">Currently Registered</h3>
                        </div>
                        <div class="p-6">
                            <div class="space-y-3">
                                <?php foreach ($registeredCourses as $course): ?>
                                    <div class="flex justify-between items-center p-3 bg-green-50 rounded-lg">
                                        <div>
                                            <p class="font-medium text-gray-900"><?= $course['course_code'] ?></p>
                                            <p class="text-sm text-gray-600"><?= $course['course_title'] ?></p>
                                        </div>
                                        <span class="font-semibold text-gray-900"><?= $course['units'] ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Registration Guidelines -->
                <div class="bg-blue-50 rounded-lg p-6">
                    <h4 class="font-semibold text-blue-900 mb-3">Registration Guidelines</h4>
                    <ul class="text-sm text-blue-800 space-y-2">
                        <li>• Minimum units: <?= $minUnits ?></li>
                        <li>• Maximum units: <?= $maxUnits ?></li>
                        <li>• Core courses are mandatory</li>
                        <li>• Elective courses are optional</li>
                        <li>• Check prerequisites before registering</li>
                        <li>• Contact academic advisor if needed</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const courseCheckboxes = document.querySelectorAll('.course-checkbox');
const currentUnitsEl = document.getElementById('current-units');
const selectedUnitsEl = document.getElementById('selected-units');
const totalUnitsEl = document.getElementById('total-units');
const unitsProgressEl = document.getElementById('units-progress');
const unitsStatusEl = document.getElementById('units-status');

const currentUnits = <?= $currentUnits ?>;
const maxUnits = <?= $maxUnits ?>;
const minUnits = <?= $minUnits ?>;

function updateUnitSummary() {
    let selectedUnits = 0;
    courseCheckboxes.forEach(checkbox => {
        if (checkbox.checked) {
            selectedUnits += parseInt(checkbox.dataset.units);
        }
    });

    const totalUnits = selectedUnits;

    selectedUnitsEl.textContent = selectedUnits;
    totalUnitsEl.textContent = totalUnits;

    // Update progress bar
    const progressPercent = Math.min((totalUnits / maxUnits) * 100, 100);
    unitsProgressEl.style.width = progressPercent + '%';

    // Update status
    let status = '';
    let progressColor = '';

    if (totalUnits < minUnits) {
        status = 'Below minimum';
        progressColor = 'bg-red-500';
    } else if (totalUnits > maxUnits) {
        status = 'Exceeds maximum';
        progressColor = 'bg-red-500';
    } else {
        status = 'Within range';
        progressColor = 'bg-nigeria-green';
    }

    unitsStatusEl.textContent = status;
    unitsProgressEl.className = `h-3 rounded-full transition-all duration-300 ${progressColor}`;
}

courseCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', updateUnitSummary);
});

// Initial update
updateUnitSummary();
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>