<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['users_id']) || !in_array($_SESSION['role'], ['DCMR', 'CMR', 'Originator'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$users_id = $_SESSION['users_id'];
$dorf_id = $_POST['dorf_id'] ?? null;

if (!$dorf_id) {
    echo json_encode(['success' => false, 'message' => 'DORF ID is required']);
    exit();
}

try {
    $conn->begin_transaction();

    // Insert into history table
    $sql = "INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at) 
            VALUES (?, 'Sent to Admin', ?, 'Document sent to Admin for final processing', 'Sent to Admin', NOW(), NOW())";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Failed to prepare history statement: ' . $conn->error);
    }
    $stmt->bind_param("ii", $dorf_id, $users_id);
    if (!$stmt->execute()) {
        throw new Exception('Failed to insert history record: ' . $stmt->error);
    }
    $stmt->close();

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
        $sender_role = $_SESSION['role'];
        $notif_title = 'Document Received from ' . $sender_role;
        $notif_message = 'Document ID #' . $dorf_id . ' has been forwarded by ' . $sender_role . ' for your review.';
        $notif_type = 'document_received';
        $notif_link = 'received.php';

        $admin_notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
        if (!$admin_notif_stmt) {
            throw new Exception('Failed to prepare admin notification statement: ' . $conn->error);
        }
        $admin_notif_stmt->bind_param("issss", $admin_role_id, $notif_type, $notif_title, $notif_message, $notif_link);
        if (!$admin_notif_stmt->execute()) {
            throw new Exception('Failed to insert admin notification: ' . $admin_notif_stmt->error);
        }
        $admin_notif_stmt->close();
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document successfully sent to Admin'
    ]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
