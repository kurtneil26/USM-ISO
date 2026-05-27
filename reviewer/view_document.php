<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['users_id']) || ($_SESSION['role'] !== 'DCMR' && $_SESSION['role'] !== 'CMR')) {
    header('Location: ../index.php');
    exit();
}

// Check if dorf_id is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    die('Document ID not provided');
}

$dorf_id = intval($_GET['id']);

// Get document information - Admins can view all documents
$sql = "SELECT file_name, dorf_title, dorf_type 
        FROM dorf 
        WHERE dorf_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $dorf_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die('Document not found');
}

$row = $result->fetch_assoc();
$file_name = $row['file_name'];

// Check if file_name is empty
if (empty($file_name)) {
    die('No file attached to this document');
}

// Define the upload directory
$upload_dir = '../uploads/documents/';
$file_path = $upload_dir . $file_name;

// Check if file exists
if (!file_exists($file_path)) {
    die('File not found on server: ' . htmlspecialchars($file_name));
}

// Get file extension
$file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

// Set appropriate content type
$content_types = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'txt' => 'text/plain',
];

$content_type = $content_types[$file_extension] ?? 'application/octet-stream';

// Clear any output buffers
if (ob_get_level()) {
    ob_end_clean();
}

// Set headers for file display
header('Content-Type: ' . $content_type);
header('Content-Length: ' . filesize($file_path));

// For PDFs and images, display inline; for others, force download
if (in_array($file_extension, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'txt'])) {
    header('Content-Disposition: inline; filename="' . basename($file_name) . '"');
} else {
    header('Content-Disposition: attachment; filename="' . basename($file_name) . '"');
}

// Prevent caching
header('Cache-Control: no-cache, must-revalidate');
header('Expires: 0');

// Output the file
readfile($file_path);
exit();
