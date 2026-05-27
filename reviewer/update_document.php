<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['users_id']) || ($_SESSION['role'] !== 'DCMR' && $_SESSION['role'] !== 'CMR')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$users_id = $_SESSION['users_id'];
$dorf_id = $_POST['dorf_id'] ?? null;
$reason = $_POST['reason'] ?? '';

if (!$dorf_id) {
    echo json_encode(['success' => false, 'message' => 'DORF ID is required']);
    exit();
}

if (empty(trim($reason))) {
    echo json_encode(['success' => false, 'message' => 'Reason for update is required']);
    exit();
}

// Check if file was uploaded
if (!isset($_FILES['new_document']) || $_FILES['new_document']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Please upload a valid document file']);
    exit();
}

$file = $_FILES['new_document'];
$max_size = 10 * 1024 * 1024; // 10MB

// Define allowed extensions and MIME types (Excel and DOCX only)
$allowed_extensions = ['xlsx', 'xls', 'docx'];
$allowed_types = [
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',  // .xlsx
    'application/vnd.ms-excel',  // .xls
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'  // .docx
];

// Get file extension
$file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

// Validate file extension
if (!in_array($file_extension, $allowed_extensions)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type. Only Excel (XLSX, XLS) and Word (DOCX) files are allowed.']);
    exit();
}

// Validate MIME type (double check for security)
if (!in_array($file['type'], $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type. Only Excel (XLSX, XLS) and Word (DOCX) files are allowed.']);
    exit();
}

// Validate file size
if ($file['size'] > $max_size) {
    echo json_encode(['success' => false, 'message' => 'File size exceeds 10MB limit']);
    exit();
}

try {
    $conn->begin_transaction();

    // Get the CURRENT status from the HISTORY table (most recent record)
    $sql_get_status = "SELECT 
                        d.file_name,
                        d.status as dorf_status,
                        h.current_status as history_status
                       FROM dorf d
                       LEFT JOIN history h ON h.history_id = (
                           SELECT MAX(history_id) 
                           FROM history 
                           WHERE dorf_id = d.dorf_id
                       )
                       WHERE d.dorf_id = ?";

    $stmt_get_status = $conn->prepare($sql_get_status);

    if (!$stmt_get_status) {
        throw new Exception('Failed to prepare status query: ' . $conn->error);
    }

    $stmt_get_status->bind_param("i", $dorf_id);
    $stmt_get_status->execute();
    $result = $stmt_get_status->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Document not found');
    }

    $dorf_data = $result->fetch_assoc();
    $old_filename = $dorf_data['file_name'];

    // Use history status if available, otherwise use dorf status
    $current_status = !empty($dorf_data['history_status'])
        ? $dorf_data['history_status']
        : $dorf_data['dorf_status'];

    $stmt_get_status->close();

    // Remove any existing "Document Updated / " prefix to avoid duplication
    $current_status = preg_replace('/^Document Updated\s*\/\s*/i', '', $current_status);
    $current_status = trim($current_status);

    // Create the new status with "Document Updated / " prefix for history table only
    $new_history_status = "Document Updated / " . $current_status;

    // Create uploads directory if it doesn't exist
    $upload_dir = '../uploads/documents/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    // Generate unique filename using the actual extension from the uploaded file
    $new_filename = 'DORF_' . $dorf_id . '_' . time() . '.' . $file_extension;
    $upload_path = $upload_dir . $new_filename;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
        throw new Exception('Failed to upload file');
    }

    // Delete old file if it exists
    if (!empty($old_filename) && file_exists($upload_dir . $old_filename)) {
        unlink($upload_dir . $old_filename);
    }

    // Update dorf table with new file name AND update status to "Document Updated"
    $dorf_status = "Document Updated";
    $sql_update = "UPDATE dorf SET file_name = ?, status = ? WHERE dorf_id = ?";
    $stmt_update = $conn->prepare($sql_update);

    if (!$stmt_update) {
        throw new Exception('Failed to prepare update query: ' . $conn->error);
    }

    $stmt_update->bind_param("ssi", $new_filename, $dorf_status, $dorf_id);
    $stmt_update->execute();

    if ($stmt_update->affected_rows === 0) {
        throw new Exception('Failed to update document file');
    }
    $stmt_update->close();

    // Insert into history table with the "Document Updated / " prefix in current_status
    $sql_history = "INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at) 
                    VALUES (?, 'Document Updated', ?, ?, ?, NOW(), NOW())";

    $stmt_history = $conn->prepare($sql_history);

    if (!$stmt_history) {
        throw new Exception('Failed to prepare history query: ' . $conn->error);
    }

    $stmt_history->bind_param("iiss", $dorf_id, $users_id, $reason, $new_history_status);
    $stmt_history->execute();

    if ($stmt_history->affected_rows === 0) {
        throw new Exception('Failed to insert history record');
    }
    $stmt_history->close();

    // === NOTIFY ADMIN ABOUT DOCUMENT UPDATE ===
    // Check latest status before notifying admin
    $status_stmt = $conn->prepare("SELECT current_status FROM history WHERE dorf_id = ? ORDER BY history_id DESC LIMIT 1");
    $status_stmt->bind_param("i", $dorf_id);
    $status_stmt->execute();
    $status_result = $status_stmt->get_result();
    $latest_status = '';
    if ($row = $status_result->fetch_assoc()) {
        $latest_status = strtolower(trim($row['current_status']));
    }
    $status_stmt->close();

    $notify_statuses = [
        'submitted',
        'sent to admin',
        'document updated / sent to admin',
        'resubmit / sent to admin'
    ];

    if (in_array($latest_status, $notify_statuses)) {
        $admin_role_id = 1;
        $updater_role = $_SESSION['role'];
        $notif_title = 'Document Updated by ' . $updater_role;
        $notif_message = 'Document ID #' . $dorf_id . ' has been updated by ' . $updater_role . '.';
        $notif_type = 'document_updated';
        $notif_link = 'received.php';

        $notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
        $notif_stmt->bind_param("issss", $admin_role_id, $notif_type, $notif_title, $notif_message, $notif_link);
        $notif_stmt->execute();
        $notif_stmt->close();
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document updated successfully',
        'filename' => $new_filename
    ]);
} catch (Exception $e) {
    $conn->rollback();

    // Delete uploaded file if database operation failed
    if (isset($upload_path) && file_exists($upload_path)) {
        unlink($upload_path);
    }

    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
