<?php
// Only include if not already included
if (!class_exists('Database')) {
    require_once __DIR__ . '/../config/database.php';
}
if (!defined('SITE_URL')) {
    require_once __DIR__ . '/../config/config.php';
}

// requireRole function is defined in config.php

function calculateGPA($results) {
    $totalPoints = 0;
    $totalUnits = 0;

    foreach ($results as $result) {
        $grade = $result['grade'];
        $units = $result['course_units'];

        $gradePoints = getGradePoint($grade);
        $totalPoints += $gradePoints * $units;
        $totalUnits += $units;
    }

    return $totalUnits > 0 ? round($totalPoints / $totalUnits, 2) : 0;
}

function getGradePoint($grade) {
    $gradePoints = [
        'A' => 5.0, 'B' => 4.0, 'C' => 3.0, 'D' => 2.0, 'E' => 1.0, 'F' => 0.0
    ];

    return isset($gradePoints[$grade]) ? $gradePoints[$grade] : 0.0;
}

function getGradeFromScore($score) {
    if ($score >= 70) return 'A';
    if ($score >= 60) return 'B';
    if ($score >= 50) return 'C';
    if ($score >= 45) return 'D';
    if ($score >= 40) return 'E';
    return 'F';
}

function formatCurrency($amount) {
    return '₦' . number_format($amount, 2);
}

function generateMatricNumber($departmentCode, $year) {
    $db = new Database();
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM students WHERE year_admitted = ?");
    $stmt->execute([$year]);
    $result = $stmt->fetch();

    $sequence = str_pad($result['count'] + 1, 4, '0', STR_PAD_LEFT);
    return $year . '/' . $departmentCode . '/' . $sequence;
}

function generateStaffId($departmentCode) {
    $db = new Database();
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM staff");
    $stmt->execute();
    $result = $stmt->fetch();

    $sequence = str_pad($result['count'] + 1, 4, '0', STR_PAD_LEFT);
    return 'STF/' . $departmentCode . '/' . $sequence;
}

function uploadFile($file, $directory = 'documents') {
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('Invalid parameters.');
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            throw new RuntimeException('No file sent.');
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new RuntimeException('Exceeded filesize limit.');
        default:
            throw new RuntimeException('Unknown errors.');
    }

    if ($file['size'] > 5000000) {
        throw new RuntimeException('Exceeded filesize limit.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    if (false === $ext = array_search(
        $finfo->file($file['tmp_name']),
        [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        true
    )) {
        throw new RuntimeException('Invalid file format.');
    }

    $uploadDir = UPLOADS_PATH . $directory . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $filename = sprintf('%s.%s',
        sha1_file($file['tmp_name']),
        $ext
    );

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        throw new RuntimeException('Failed to move uploaded file.');
    }

    return $directory . '/' . $filename;
}
?>