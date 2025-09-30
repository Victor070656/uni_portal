<?php
require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

requireRole('admin');

$db = new Database();

// Get filter parameters
$report_type = isset($_GET['type']) ? sanitize($_GET['type']) : 'overview';
$session_filter = isset($_GET['session']) ? (int)$_GET['session'] : 0;
$department_filter = isset($_GET['department']) ? (int)$_GET['department'] : 0;
$level_filter = isset($_GET['level']) ? (int)$_GET['level'] : 0;

// Get sessions for filter
$stmt = $db->prepare("SELECT * FROM academic_sessions ORDER BY session_name DESC");
$stmt->execute();
$sessions = $stmt->fetchAll();

// Get current session if none selected
if (!$session_filter && !empty($sessions)) {
    $stmt = $db->prepare("SELECT id FROM academic_sessions WHERE is_current = 1 LIMIT 1");
    $stmt->execute();
    $current = $stmt->fetch();
    $session_filter = $current ? $current['id'] : $sessions[0]['id'];
}

// Get departments for filter
$stmt = $db->prepare("SELECT * FROM departments ORDER BY name");
$stmt->execute();
$departments = $stmt->fetchAll();

$pageTitle = 'Reports & Analytics';
include '../includes/dashboard-layout.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 py-6">
        <!-- Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">Reports & Analytics</h1>
            <p class="text-gray-600">Comprehensive insights and analytics for university management</p>
        </div>

        <!-- Filters -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <form method="GET" class="grid md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Report Type</label>
                    <select name="type" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <option value="overview" <?= $report_type === 'overview' ? 'selected' : '' ?>>System Overview</option>
                        <option value="enrollment" <?= $report_type === 'enrollment' ? 'selected' : '' ?>>Enrollment Report</option>
                        <option value="academic" <?= $report_type === 'academic' ? 'selected' : '' ?>>Academic Performance</option>
                        <option value="financial" <?= $report_type === 'financial' ? 'selected' : '' ?>>Financial Report</option>
                        <option value="attendance" <?= $report_type === 'attendance' ? 'selected' : '' ?>>Attendance Report</option>
                        <option value="staff" <?= $report_type === 'staff' ? 'selected' : '' ?>>Staff Report</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Academic Session</label>
                    <select name="session" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-nigeria-green focus:border-transparent">
                        <?php foreach ($sessions as $session): ?>
                            <option value="<?= $session['id'] ?>" <?= $session_filter == $session['id'] ? 'selected' : '' ?>>
                                <?= $session['session_name'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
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

                <div class="flex items-end">
                    <button type="submit" class="w-full bg-nigeria-green text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                        Generate Report
                    </button>
                </div>
            </form>
        </div>

        <!-- Report Content -->
        <?php if ($report_type === 'overview'): ?>
            <?php include 'reports/overview.php'; ?>
        <?php elseif ($report_type === 'enrollment'): ?>
            <?php include 'reports/enrollment.php'; ?>
        <?php elseif ($report_type === 'academic'): ?>
            <?php include 'reports/academic.php'; ?>
        <?php elseif ($report_type === 'financial'): ?>
            <?php include 'reports/financial.php'; ?>
        <?php elseif ($report_type === 'attendance'): ?>
            <?php include 'reports/attendance.php'; ?>
        <?php elseif ($report_type === 'staff'): ?>
            <?php include 'reports/staff.php'; ?>
        <?php endif; ?>

        <!-- Export Options -->
        <div class="bg-white rounded-lg shadow p-6 mt-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Export Options</h3>
            <div class="flex space-x-4">
                <button onclick="window.print()" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition-colors">
                    <svg class="w-4 h-4 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                    </svg>
                    Print Report
                </button>
                <button onclick="exportToCSV()" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700 transition-colors">
                    <svg class="w-4 h-4 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    Export CSV
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function exportToCSV() {
    // Get all tables in the report
    const tables = document.querySelectorAll('table');
    if (tables.length === 0) {
        alert('No data to export');
        return;
    }

    let csvContent = '';

    tables.forEach((table, index) => {
        if (index > 0) csvContent += '\n\n';

        // Add table title if available
        const titleElement = table.closest('.bg-white').querySelector('h3, h4');
        if (titleElement) {
            csvContent += titleElement.textContent.trim() + '\n';
        }

        // Process table rows
        const rows = table.querySelectorAll('tr');
        rows.forEach(row => {
            const cols = row.querySelectorAll('th, td');
            const rowData = Array.from(cols).map(col => {
                return '"' + col.textContent.trim().replace(/"/g, '""') + '"';
            });
            csvContent += rowData.join(',') + '\n';
        });
    });

    // Create download link
    const blob = new Blob([csvContent], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `<?= $report_type ?>_report_<?= date('Y-m-d') ?>.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
}

// Print styles
const printStyles = `
    @media print {
        .no-print { display: none !important; }
        body { font-size: 12px; }
        .bg-white { background: white !important; }
        .shadow { box-shadow: none !important; }
        .rounded-lg { border-radius: 0 !important; }
        .px-4, .px-6 { padding-left: 0 !important; padding-right: 0 !important; }
        .py-4, .py-6 { padding-top: 8px !important; padding-bottom: 8px !important; }
        .mb-6 { margin-bottom: 16px !important; }
        table { width: 100% !important; border-collapse: collapse !important; }
        th, td { border: 1px solid #ddd !important; padding: 4px !important; }
        .text-2xl { font-size: 18px !important; }
        .text-lg { font-size: 16px !important; }
    }
`;

// Add print styles
const styleSheet = document.createElement('style');
styleSheet.textContent = printStyles;
document.head.appendChild(styleSheet);
</script>

<?php include '../includes/dashboard-layout-footer.php'; ?>