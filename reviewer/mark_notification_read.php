<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Allow any logged-in user (Admin, DCMR, CMR, Originator)
if (!isset($_SESSION['users_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Check if notification_id is provided
if (!isset($_POST['notification_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Notification ID required']);
    exit();
}

$notif_id = intval($_POST['notification_id']);
$role_id  = $_SESSION['role_id'] ?? 0;
$user_id  = $_SESSION['users_id'];

// Only mark as read if this notification belongs to the current user or their role
$stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND (role_id = ? OR users_id = ?)");
$stmt->bind_param("iii", $notif_id, $role_id, $user_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
}

$stmt->close();
$conn->close();
