<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Admin only
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$dorf_id     = isset($_POST['dorf_id'])  ? intval($_POST['dorf_id'])      : 0;
$dorf_no     = isset($_POST['dorf_no'])  ? trim($_POST['dorf_no'])         : '';
$performed_by = $_SESSION['users_id'];

if ($dorf_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid document ID']);
    exit();
}

if (empty($dorf_no)) {
    echo json_encode(['success' => false, 'message' => 'DORF Number is required']);
    exit();
}

try {
    $conn->begin_transaction();

    // Fetch document info + originator details in one query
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

    // Save DORF number and mark as Completed
    $stmt = $conn->prepare("UPDATE dorf SET dorf_no = ?, status = 'Completed' WHERE dorf_id = ?");
    $stmt->bind_param("si", $dorf_no, $dorf_id);
    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        throw new Exception('Failed to update document');
    }
    $stmt->close();

    // Insert history record
    $stmt = $conn->prepare("
        INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at)
        VALUES (?, 'Document Completed', ?, ?, 'Completed', NOW(), NOW())
    ");
    $remarks = 'DORF Number assigned: ' . $dorf_no;
    $stmt->bind_param("iis", $dorf_id, $performed_by, $remarks);
    $stmt->execute();
    $stmt->close();

    // === NOTIFY ORIGINATOR ===
    $originator_user_id = $dorf['created_by'];
    $originator_role_id = $dorf['role_id'];
    $notif_message = 'Your document "' . $dorf['dorf_title'] . '" (Control No: ' . $dorf['control_no'] . ') has been completed and assigned DORF No: ' . $dorf_no . '.';

    $stmt = $conn->prepare("
        INSERT INTO notifications (users_id, role_id, notification_type, title, message, link, is_read, created_at)
        VALUES (?, ?, 'document_completed', 'Document Completed', ?, 'received.php', 0, NOW())
    ");
    $stmt->bind_param("iis", $originator_user_id, $originator_role_id, $notif_message);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document marked as Completed. Originator has been notified.'
    ]);
} catch (Exception $e) {
    $conn->rollback();
    error_log("Complete document error: " . $e->getMessage());

    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
