<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

$users_id = $_SESSION['users_id'];
$dorf_id = $_POST['dorf_id'] ?? null;
$remarks = $_POST['remarks'] ?? '';

if (!$dorf_id) {
    echo json_encode(['success' => false, 'message' => 'DORF ID is required']);
    exit();
}

if (empty(trim($remarks))) {
    echo json_encode(['success' => false, 'message' => 'Remarks are required']);
    exit();
}

try {
    $conn->begin_transaction();

    // Insert into history table
    $sql = "INSERT INTO history (dorf_id, action, performed_by, remarks, current_status, created_at, updated_at) 
            VALUES (?, 'Put On-Hold', ?, ?, 'On-Hold', NOW(), NOW())";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iis", $dorf_id, $users_id, $remarks);
    $stmt->execute();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Document successfully put on hold'
    ]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
