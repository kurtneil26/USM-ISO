<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

if (!isset($_SESSION['users_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dorf_id = intval($_POST['dorf_id']);
    $dorf_title = trim($_POST['dorf_title']);
    $control_no = trim($_POST['control_no']);
    $revision_no = intval($_POST['revision_no']);
    $dorf_type = trim($_POST['dorf_type']);
    $reason = trim($_POST['reason']);
    $users_id = $_SESSION['users_id'];

    // Validate inputs
    if (empty($dorf_title) || empty($control_no) || $revision_no < 0 || empty($dorf_type) || empty($reason)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        exit();
    }

    // Verify that the user is the originator of this DORF
    $checkSql = "
        SELECT COUNT(*) as count 
        FROM originator 
        WHERE dorf_id = ? AND users_id = ?
    ";
    $checkStmt = $conn->prepare($checkSql);
    $checkStmt->bind_param("ii", $dorf_id, $users_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result()->fetch_assoc();

    if ($checkResult['count'] == 0) {
        echo json_encode(['success' => false, 'message' => 'You are not authorized to edit this document']);
        exit();
    }

    // Update the DORF
    $updateSql = "
        UPDATE dorf 
        SET dorf_title = ?, 
            control_no = ?, 
            revision_no = ?, 
            dorf_type = ?, 
            reason = ?
        WHERE dorf_id = ?
    ";

    $updateStmt = $conn->prepare($updateSql);
    $updateStmt->bind_param("ssissi", $dorf_title, $control_no, $revision_no, $dorf_type, $reason, $dorf_id);

    if ($updateStmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Document information updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update document information']);
    }

    $updateStmt->close();
    $checkStmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

$conn->close();
