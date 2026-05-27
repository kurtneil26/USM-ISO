<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Security check - Admin only
if (!isset($_SESSION['users_id']) || ($_SESSION['role'] !== 'DCMR' && $_SESSION['role'] !== 'CMR')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get and validate inputs
$dorf_id = isset($_POST['dorf_id']) ? intval($_POST['dorf_id']) : 0;
$remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
$performed_by = $_SESSION['users_id'];

// Validate
if ($dorf_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid document ID']);
    exit();
}

if (empty($remarks)) {
    echo json_encode(['success' => false, 'message' => 'Rejection reason is required']);
    exit();
}

try {
    $conn->begin_transaction();

    // Get document and originator info
    $stmt = $conn->prepare("
        SELECT d.dorf_title, d.control_no, d.created_by, u.role_id
        FROM dorf d
        JOIN users u ON d.created_by = u.users_id
        WHERE d.dorf_id = ?
    ");
    $stmt->bind_param("i", $dorf_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Document not found');
    }

    $dorf = $result->fetch_assoc();
    $stmt->close();

    // Update status to Rejected
    $stmt = $conn->prepare("UPDATE dorf SET status = 'Rejected' WHERE dorf_id = ?");
    $stmt->bind_param("i", $dorf_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        throw new Exception('Failed to update document status');
    }
    $stmt->close();

    // Insert history record
    $stmt = $conn->prepare("
        INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at)
        VALUES (?, 'Document Rejected', ?, ?, 'Rejected', NOW(), NOW())
    ");
    $stmt->bind_param("iis", $dorf_id, $performed_by, $remarks);
    $stmt->execute();
    $stmt->close();

    // Notify originator
    $notif_message = 'Your document "' . $dorf['dorf_title'] . '" (Control No: ' . $dorf['control_no'] . ') has been rejected. Reason: ' . $remarks;

    $stmt = $conn->prepare("
        INSERT INTO notifications (users_id, role_id, notification_type, title, message, link, is_read, created_at)
        VALUES (?, ?, 'document_rejected', 'Document Rejected', ?, 'received.php', 0, CURDATE())
    ");
    $stmt->bind_param("iis", $dorf['created_by'], $dorf['role_id'], $notif_message);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document rejected successfully! Originator has been notified.'
    ]);
} catch (Exception $e) {
    $conn->rollback();
    error_log("Rejection error: " . $e->getMessage());

    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
