<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Security check
if (!isset($_SESSION['users_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get and validate inputs
$dorf_id = isset($_POST['dorf_id']) ? intval($_POST['dorf_id']) : 0;
$reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
$performed_by = $_SESSION['users_id'];

// Validate inputs
if ($dorf_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid document ID']);
    exit();
}

if (empty($reason)) {
    echo json_encode(['success' => false, 'message' => 'Resubmission reason is required']);
    exit();
}

// Validate file upload
if (!isset($_FILES['new_document']) || $_FILES['new_document']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Please upload a new document file']);
    exit();
}

$file = $_FILES['new_document'];
$allowed_extensions = ['xlsx', 'xls', 'docx'];
$file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if (!in_array($file_extension, $allowed_extensions)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type. Only Excel and DOCX files are allowed.']);
    exit();
}

if ($file['size'] > 10 * 1024 * 1024) {
    echo json_encode(['success' => false, 'message' => 'File size must not exceed 10MB']);
    exit();
}

try {
    $conn->begin_transaction();

    // Get document info and who rejected it
    $stmt = $conn->prepare("
        SELECT 
            d.dorf_title, 
            d.control_no,
            d.file_name,
            d.status,
            r.role_id,
            r.role_name
        FROM dorf d
        LEFT JOIN history h ON h.history_id = (
            SELECT MAX(h2.history_id) 
            FROM history h2 
            WHERE h2.dorf_id = d.dorf_id 
            AND h2.action = 'Document Rejected'
        )
        LEFT JOIN users u ON u.users_id = h.performed_by
        LEFT JOIN roles r ON r.role_id = u.role_id
        WHERE d.dorf_id = ?
    ");
    $stmt->bind_param("i", $dorf_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Document not found');
    }

    $doc = $result->fetch_assoc();
    $stmt->close();

    // Verify document is rejected
    if ($doc['status'] !== 'Rejected') {
        throw new Exception('Document is not in rejected status');
    }

    // Determine new status based on who rejected it
    $role_name = $doc['role_name'];
    $recipient_role_id = $doc['role_id'];

    if ($role_name === 'Admin') {
        $new_status = 'Resubmit / Sent to Admin';
        $notif_link = 'received.php';
    } elseif ($role_name === 'DCMR') {
        $new_status = 'Resubmit / Sent to DCMR';
        $notif_link = 'received.php';
    } elseif ($role_name === 'CMR') {
        $new_status = 'Resubmit / Sent to CMR';
        $notif_link = 'received.php';
    } else {
        // Fallback
        $new_status = 'Resubmit / Sent to Admin';
        $notif_link = 'received.php';
        $recipient_role_id = 1; // Admin role
    }

    // Handle file upload
    $upload_dir = '../uploads/documents/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Delete old file if exists
    if (!empty($doc['file_name'])) {
        $old_file = $upload_dir . $doc['file_name'];
        if (file_exists($old_file)) {
            unlink($old_file);
        }
    }

    // Upload new file
    $new_filename = time() . '_' . uniqid() . '.' . $file_extension;
    $upload_path = $upload_dir . $new_filename;

    if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
        throw new Exception('Failed to upload file');
    }

    // Update dorf table
    $stmt = $conn->prepare("
        UPDATE dorf 
        SET file_name = ?, status = 'Resubmit', date_submitted = NOW() 
        WHERE dorf_id = ?
    ");
    $stmt->bind_param("si", $new_filename, $dorf_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        throw new Exception('Failed to update document');
    }
    $stmt->close();

    // Insert history record
    $stmt = $conn->prepare("
        INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at)
        VALUES (?, 'Document Resubmitted', ?, ?, ?, NOW(), NOW())
    ");
    $stmt->bind_param("iiss", $dorf_id, $performed_by, $reason, $new_status);
    $stmt->execute();
    $stmt->close();

    // Notify the reviewer who rejected it (Admin/DCMR/CMR)
    $notif_message = 'Document "' . $doc['dorf_title'] . '" (Control No: ' . $doc['control_no'] . ') has been resubmitted for your review.';

    $stmt = $conn->prepare("
        INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at)
        VALUES (?, 'document_resubmitted', 'Document Resubmitted', ?, ?, 0, CURDATE())
    ");
    $stmt->bind_param("iss", $recipient_role_id, $notif_message, $notif_link);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document resubmitted successfully! Sent to: ' . $role_name
    ]);
} catch (Exception $e) {
    $conn->rollback();

    // Delete uploaded file if transaction failed
    if (isset($upload_path) && file_exists($upload_path)) {
        unlink($upload_path);
    }

    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
