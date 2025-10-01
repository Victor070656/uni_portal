<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

requireRole('staff');

$db = new Database();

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

$success = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['upload_grades'])) {
            $course_id = (int)$_POST['course_id'];
            $grades = $_POST['grades'] ?? [];

            if (empty($grades)) {
                $error = 'No grades provided.';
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

                    foreach ($grades as $student_id => $grade_data) {
                        $ca_score = (float)$grade_data['ca_score'];
                        $exam_score = (float)$grade_data['exam_score'];

                        // Validate scores
                        if ($ca_score < 0 || $ca_score > 30) {
                            throw new Exception('CA score must be between 0 and 30.');
                        }
                        if ($exam_score < 0 || $exam_score > 70) {
                            throw new Exception('Exam score must be between 0 and 70.');
                        }

                        // Check if result already exists
                        $stmt = $db->prepare("
                            SELECT id FROM results
                            WHERE student_id = ? AND course_id = ? AND session_id = ? AND semester_id = ?
                        ");
                        $stmt->execute([$student_id, $course_id, $currentSession['id'], $currentSemester['id']]);

                        if ($stmt->fetch()) {
                            // Update existing result
                            $stmt = $db->prepare("
                                UPDATE results
                                SET ca_score = ?, exam_score = ?, uploaded_by = ?, updated_at = NOW()
                                WHERE student_id = ? AND course_id = ? AND session_id = ? AND semester_id = ?
                            ");
                            $stmt->execute([
                                $ca_score, $exam_score, $staff['id'],
                                $student_id, $course_id, $currentSession['id'], $currentSemester['id']
                            ]);
                        } else {
                            // Insert new result
                            $stmt = $db->prepare("
                                INSERT INTO results (student_id, course_id, session_id, semester_id, ca_score, exam_score, uploaded_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $student_id, $course_id, $currentSession['id'], $currentSemester['id'],
                                $ca_score, $exam_score, $staff['id']
                            ]);
                        }

                        $updated_count++;
                    }

                    $db->getConnection()->commit();
                    $success = "Successfully uploaded grades for $updated_count student(s).";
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

// Get students for selected course
$students = [];
$course_info = null;
$existing_results = [];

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

        // Get existing results
        $stmt = $db->prepare("
            SELECT student_id, ca_score, exam_score, total_score, grade
            FROM results
            WHERE course_id = ? AND session_id = ? AND semester_id = ?
        ");
        $stmt->execute([$selected_course_id, $currentSession['id'], $currentSemester['id']]);
        $existing_results = $stmt->fetchAll(PDO::FETCH_UNIQUE);
    }
}

$pageTitle = 'Upload Grades';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Upload Student Grades</h1>
            <p class="text-gray-600">Upload CA and examination scores for your allocated courses</p>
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
                                    <div class="text-xs text-gray-500">
                                        <span><?= $course['units'] ?> units</span> |
                                        <span><?= $course['level'] ?> Level</span>
                                    </div>
                                </div>
                                <?php if ($selected_course_id == $course['course_id']): ?>
                                    <svg class="w-5 h-5 text-nigeria-green" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                    </svg>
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

        <!-- Grade Upload Form -->
        <?php if ($course_info && !empty($students)): ?>
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">
                                <?= $course_info['course_code'] ?> - <?= $course_info['course_title'] ?>
                            </h3>
                            <p class="text-sm text-gray-600">
                                <?= $course_info['units'] ?> units | <?= $course_info['level'] ?> Level |
                                <?= count($students) ?> enrolled students
                            </p>
                        </div>
                        <div class="text-right text-sm text-gray-500">
                            <p><?= $currentSemester['semester_name'] ?></p>
                            <p><?= $currentSession['session_name'] ?></p>
                        </div>
                    </div>
                </div>

                <!-- Grading Instructions -->
                <div class="bg-blue-50 border-l-4 border-blue-400 p-4 mb-6">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-blue-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h4 class="text-sm font-medium text-blue-800">Grading Instructions</h4>
                            <div class="text-sm text-blue-700 mt-1">
                                <p>• CA Score: 0-30 points (Continuous Assessment)</p>
                                <p>• Exam Score: 0-70 points (Final Examination)</p>
                                <p>• Total Score: CA + Exam (out of 100)</p>
                                <p>• Grade: A(70-100), B(60-69), C(50-59), D(45-49), E(40-44), F(0-39)</p>
                            </div>
                        </div>
                    </div>
                </div>

                <form method="POST" class="p-6">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <input type="hidden" name="course_id" value="<?= $selected_course_id ?>">

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">CA Score (0-30)</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Exam Score (0-70)</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Grade</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($students as $student): ?>
                                    <?php
                                    $existing = $existing_results[$student['id']] ?? null;
                                    $ca_score = $existing['ca_score'] ?? '';
                                    $exam_score = $existing['exam_score'] ?? '';
                                    $total_score = $existing['total_score'] ?? '';
                                    $grade = $existing['grade'] ?? '';
                                    ?>
                                    <tr class="student-row">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div>
                                                <p class="text-sm font-medium text-gray-900">
                                                    <?= $student['first_name'] ?> <?= $student['last_name'] ?>
                                                </p>
                                                <p class="text-sm text-gray-500"><?= $student['matric_number'] ?></p>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $student['department_name'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <input
                                                type="number"
                                                name="grades[<?= $student['id'] ?>][ca_score]"
                                                value="<?= $ca_score ?>"
                                                min="0"
                                                max="30"
                                                step="0.5"
                                                class="ca-score w-20 px-2 py-1 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                                data-student="<?= $student['id'] ?>"
                                            >
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <input
                                                type="number"
                                                name="grades[<?= $student['id'] ?>][exam_score]"
                                                value="<?= $exam_score ?>"
                                                min="0"
                                                max="70"
                                                step="0.5"
                                                class="exam-score w-20 px-2 py-1 border border-gray-300 rounded text-sm focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent"
                                                data-student="<?= $student['id'] ?>"
                                            >
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="total-score text-sm font-medium text-gray-900" data-student="<?= $student['id'] ?>">
                                                <?= $total_score ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="grade-display inline-flex px-2 py-1 text-xs font-semibold rounded-full" data-student="<?= $student['id'] ?>">
                                                <?= $grade ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-between items-center mt-6 pt-6 border-t">
                        <div class="flex space-x-4">
                            <button type="button" id="fillAllCA" class="text-sm bg-gray-200 text-gray-700 px-3 py-2 rounded hover:bg-gray-300">
                                Fill All CA (20)
                            </button>
                            <button type="button" id="fillAllExam" class="text-sm bg-gray-200 text-gray-700 px-3 py-2 rounded hover:bg-gray-300">
                                Fill All Exam (50)
                            </button>
                            <button type="button" id="clearAll" class="text-sm bg-red-200 text-red-700 px-3 py-2 rounded hover:bg-red-300">
                                Clear All
                            </button>
                        </div>

                        <button type="submit" name="upload_grades" class="bg-nigeria-green text-white px-8 py-3 rounded-lg hover:bg-green-700 transition-colors">
                            Upload Grades
                        </button>
                    </div>
                </form>
            </div>
        <?php elseif ($selected_course_id && empty($students)): ?>
            <div class="bg-white rounded-lg shadow p-12 text-center">
                <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                </svg>
                <h3 class="text-lg font-medium text-gray-900 mb-2">No Students Enrolled</h3>
                <p class="text-gray-600">No students have registered for this course in the current semester.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Grade calculation functions
function calculateGrade(total) {
    if (total >= 70) return 'A';
    if (total >= 60) return 'B';
    if (total >= 50) return 'C';
    if (total >= 45) return 'D';
    if (total >= 40) return 'E';
    return 'F';
}

function getGradeColor(grade) {
    switch (grade) {
        case 'A': return 'bg-green-100 text-green-800';
        case 'B': return 'bg-blue-100 text-blue-800';
        case 'C': return 'bg-yellow-100 text-yellow-800';
        case 'D': return 'bg-orange-100 text-orange-800';
        case 'E': return 'bg-red-100 text-red-800';
        case 'F': return 'bg-red-200 text-red-900';
        default: return 'bg-gray-100 text-gray-800';
    }
}

function updateTotalAndGrade(studentId) {
    const caInput = document.querySelector(`input[data-student="${studentId}"].ca-score`);
    const examInput = document.querySelector(`input[data-student="${studentId}"].exam-score`);
    const totalSpan = document.querySelector(`span[data-student="${studentId}"].total-score`);
    const gradeSpan = document.querySelector(`span[data-student="${studentId}"].grade-display`);

    const caScore = parseFloat(caInput.value) || 0;
    const examScore = parseFloat(examInput.value) || 0;
    const total = caScore + examScore;
    const grade = calculateGrade(total);

    totalSpan.textContent = total.toFixed(1);
    gradeSpan.textContent = grade;
    gradeSpan.className = `grade-display inline-flex px-2 py-1 text-xs font-semibold rounded-full ${getGradeColor(grade)}`;

    // Validate inputs
    caInput.classList.toggle('border-red-500', caScore > 30);
    examInput.classList.toggle('border-red-500', examScore > 70);
}

// Add event listeners to all score inputs
document.querySelectorAll('.ca-score, .exam-score').forEach(input => {
    input.addEventListener('input', function() {
        const studentId = this.dataset.student;
        updateTotalAndGrade(studentId);
    });

    // Initial calculation
    const studentId = input.dataset.student;
    updateTotalAndGrade(studentId);
});

// Bulk fill buttons
document.getElementById('fillAllCA')?.addEventListener('click', function() {
    document.querySelectorAll('.ca-score').forEach(input => {
        if (!input.value) {
            input.value = '20';
            updateTotalAndGrade(input.dataset.student);
        }
    });
});

document.getElementById('fillAllExam')?.addEventListener('click', function() {
    document.querySelectorAll('.exam-score').forEach(input => {
        if (!input.value) {
            input.value = '50';
            updateTotalAndGrade(input.dataset.student);
        }
    });
});

document.getElementById('clearAll')?.addEventListener('click', function() {
    if (confirm('Are you sure you want to clear all grades?')) {
        document.querySelectorAll('.ca-score, .exam-score').forEach(input => {
            input.value = '';
            updateTotalAndGrade(input.dataset.student);
        });
    }
});

// Form validation
document.querySelector('form')?.addEventListener('submit', function(e) {
    let hasInvalidScore = false;

    document.querySelectorAll('.ca-score').forEach(input => {
        const value = parseFloat(input.value) || 0;
        if (value > 30) {
            hasInvalidScore = true;
            input.focus();
        }
    });

    document.querySelectorAll('.exam-score').forEach(input => {
        const value = parseFloat(input.value) || 0;
        if (value > 70) {
            hasInvalidScore = true;
            input.focus();
        }
    });

    if (hasInvalidScore) {
        e.preventDefault();
        alert('Please check your scores. CA scores should not exceed 30 and Exam scores should not exceed 70.');
    }
});
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>