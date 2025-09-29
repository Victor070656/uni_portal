<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();

// Get statistics
$stats = [];

// Total students
$stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE is_graduated = 0");
$stmt->execute();
$stats['total_students'] = $stmt->fetchColumn();

// Total staff
$stmt = $db->prepare("SELECT COUNT(*) FROM staff");
$stmt->execute();
$stats['total_staff'] = $stmt->fetchColumn();

// Total departments
$stmt = $db->prepare("SELECT COUNT(*) FROM departments");
$stmt->execute();
$stats['total_departments'] = $stmt->fetchColumn();

// Pending course registrations
$stmt = $db->prepare("SELECT COUNT(*) FROM course_registrations WHERE status = 'pending'");
$stmt->execute();
$stats['pending_registrations'] = $stmt->fetchColumn();

// Recent activities
$stmt = $db->prepare("
    SELECT 'registration' as type, s.first_name, s.last_name, s.matric_number,
           cr.registration_date as activity_date, 'Course Registration' as activity
    FROM course_registrations cr
    JOIN students s ON cr.student_id = s.id
    WHERE cr.status = 'pending'
    ORDER BY cr.registration_date DESC
    LIMIT 10
");
$stmt->execute();
$recentActivities = $stmt->fetchAll();

// Department statistics
$stmt = $db->prepare("
    SELECT d.name, d.code, COUNT(s.id) as student_count
    FROM departments d
    LEFT JOIN students s ON d.id = s.department_id AND s.is_graduated = 0
    GROUP BY d.id, d.name, d.code
    ORDER BY student_count DESC
");
$stmt->execute();
$departmentStats = $stmt->fetchAll();

// Payment statistics
$stmt = $db->prepare("
    SELECT payment_status, COUNT(*) as count
    FROM student_payments sp
    JOIN academic_sessions acs ON sp.session_id = acs.id
    WHERE acs.is_current = 1
    GROUP BY payment_status
");
$stmt->execute();
$paymentStats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Admin Dashboard';
include '../includes/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Welcome Section -->
        <div class="bg-gradient-to-r from-red-600 to-red-800 rounded-lg shadow-lg p-6 text-white mb-6">
            <h1 class="text-2xl font-bold mb-2">Admin Dashboard</h1>
            <p class="text-red-100">System Administration and Management</p>
        </div>

        <!-- Stats Cards -->
        <div class="grid md:grid-cols-4 gap-6 mb-6">
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_students']) ?></p>
                        <p class="text-gray-600">Active Students</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_staff']) ?></p>
                        <p class="text-gray-600">Teaching Staff</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_departments']) ?></p>
                        <p class="text-gray-600">Departments</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['pending_registrations']) ?></p>
                        <p class="text-gray-600">Pending Registrations</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="bg-white rounded-lg shadow mb-6">
            <div class="p-6 border-b">
                <h3 class="text-lg font-semibold text-gray-900">Quick Actions</h3>
            </div>
            <div class="p-6">
                <div class="grid md:grid-cols-4 gap-4">
                    <a href="students.php" class="bg-blue-50 hover:bg-blue-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-blue-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-blue-900">Manage Students</p>
                    </a>

                    <a href="staff.php" class="bg-green-50 hover:bg-green-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-green-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-green-900">Manage Staff</p>
                    </a>

                    <a href="course-registrations.php" class="bg-yellow-50 hover:bg-yellow-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-yellow-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-yellow-900">Course Approvals</p>
                    </a>

                    <a href="payments.php" class="bg-purple-50 hover:bg-purple-100 p-4 rounded-lg text-center transition-colors">
                        <div class="w-8 h-8 bg-purple-600 rounded-full mx-auto mb-2 flex items-center justify-center">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 0h10a2 2 0 002-2v-2M7 15a2 2 0 100-4 2 2 0 000 4z"></path>
                            </svg>
                        </div>
                        <p class="text-sm font-medium text-purple-900">Payment Management</p>
                    </a>
                </div>
            </div>
        </div>

        <div class="grid lg:grid-cols-2 gap-6">
            <!-- Recent Activities -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Pending Course Registrations</h3>
                </div>
                <div class="p-6">
                    <?php if (empty($recentActivities)): ?>
                        <p class="text-gray-500 text-center py-4">No pending registrations</p>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($recentActivities as $activity): ?>
                                <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                    <div>
                                        <p class="font-medium text-gray-900">
                                            <?= $activity['first_name'] ?> <?= $activity['last_name'] ?>
                                        </p>
                                        <p class="text-sm text-gray-600"><?= $activity['matric_number'] ?></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm text-gray-500">
                                            <?= date('M d, Y', strtotime($activity['activity_date'])) ?>
                                        </p>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                            Pending
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-4 text-center">
                            <a href="course-registrations.php" class="text-blue-600 hover:text-blue-800 text-sm">
                                View all registrations →
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Department Statistics -->
            <div class="bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Students by Department</h3>
                </div>
                <div class="p-6">
                    <div class="space-y-4">
                        <?php foreach ($departmentStats as $dept): ?>
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-medium text-gray-900"><?= $dept['name'] ?></p>
                                    <p class="text-sm text-gray-600"><?= $dept['code'] ?></p>
                                </div>
                                <div class="flex items-center space-x-4">
                                    <span class="text-lg font-bold text-gray-900"><?= $dept['student_count'] ?></span>
                                    <div class="w-16 bg-gray-200 rounded-full h-2">
                                        <div
                                            class="bg-blue-600 h-2 rounded-full"
                                            style="width: <?= $stats['total_students'] > 0 ? ($dept['student_count'] / $stats['total_students']) * 100 : 0 ?>%"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Statistics -->
        <?php if (!empty($paymentStats)): ?>
            <div class="mt-6 bg-white rounded-lg shadow">
                <div class="p-6 border-b">
                    <h3 class="text-lg font-semibold text-gray-900">Payment Status Overview</h3>
                </div>
                <div class="p-6">
                    <div class="grid md:grid-cols-4 gap-4">
                        <?php
                        $statusColors = [
                            'completed' => 'bg-green-100 text-green-800',
                            'partial' => 'bg-yellow-100 text-yellow-800',
                            'pending' => 'bg-red-100 text-red-800',
                            'overpaid' => 'bg-blue-100 text-blue-800'
                        ];
                        foreach ($paymentStats as $status => $count):
                        ?>
                            <div class="text-center p-4 border rounded-lg">
                                <p class="text-2xl font-bold text-gray-900"><?= number_format($count) ?></p>
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $statusColors[$status] ?? 'bg-gray-100 text-gray-800' ?>">
                                    <?= ucfirst($status) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>