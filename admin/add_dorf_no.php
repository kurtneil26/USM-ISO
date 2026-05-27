<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dorf_id = intval($_POST['dorf_id'] ?? 0);
    $dorf_no = trim($_POST['dorf_no'] ?? '');

    if (!$dorf_id || $dorf_no === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid input']);
        exit();
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Update dorf table
        $sql = "UPDATE dorf SET dorf_no = ?, status = 'Completed' WHERE dorf_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $dorf_no, $dorf_id);

        if (!$stmt->execute()) {
            throw new Exception('Failed to update dorf table');
        }

        // Insert into history table
        $action = "Updated DORF No to '$dorf_no' and set status to Completed";
        $performed_by = $_SESSION['users_id'];
        $current_status = 'Completed';

        $history_sql = "INSERT INTO history (dorf_id, action, performed_by, current_status, created_at, updated_at) 
                        VALUES (?, ?, ?, ?, NOW(), NOW())";
        $history_stmt = $conn->prepare($history_sql);
        $history_stmt->bind_param("isis", $dorf_id, $action, $performed_by, $current_status);

        if (!$history_stmt->execute()) {
            throw new Exception('Failed to insert into history table');
        }

        // Commit transaction
        $conn->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
