<?php
// Debug version to identify the 500 error
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Starting debug...<br>";

try {
    
    echo "Session started...<br>";

    require_once '../config/config.php';
    echo "Config loaded...<br>";

    require_once '../includes/functions.php';
    echo "Functions loaded...<br>";

    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
        echo "Not authenticated as admin<br>";
        exit();
    }

    echo "Authentication passed...<br>";

    // Test basic PDO connection
    $stmt = $pdo->prepare("SELECT 1");
    $stmt->execute();
    echo "PDO connection works...<br>";

    // Test students table
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    echo "Students table works, count: $count<br>";

    // Test staff table
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM staff");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    echo "Staff table works, count: $count<br>";

    // Test departments table
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM departments");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    echo "Departments table works, count: $count<br>";

    echo "All basic tests passed!<br>";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
}
?>