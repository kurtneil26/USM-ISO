<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Originator') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$role_id = $_SESSION['role_id'];
$user_id = $_SESSION['users_id'];

// Mark all unread notifications for this role OR this specific user as read
$stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE (role_id = ? OR users_id = ?) AND is_read = 0");
$stmt->bind_param("ii", $role_id, $user_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
}

$stmt->close();
$conn->close();
