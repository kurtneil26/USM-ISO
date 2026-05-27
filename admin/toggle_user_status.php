<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check if user is logged in and is Admin
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access'
    ]);
    exit();
}

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
    exit();
}

// Get POST data
$users_id = isset($_POST['users_id']) ? intval($_POST['users_id']) : 0;
$new_status = isset($_POST['status']) ? trim($_POST['status']) : '';

// Validate input
if ($users_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid user ID'
    ]);
    exit();
}

if (!in_array($new_status, ['Active', 'Inactive'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid status value'
    ]);
    exit();
}

// Prevent admin from deactivating themselves
if ($users_id == $_SESSION['users_id']) {
    echo json_encode([
        'success' => false,
        'message' => 'You cannot deactivate your own account'
    ]);
    exit();
}

try {
    // Update user status
    $sql = "UPDATE users SET status = ? WHERE users_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $new_status, $users_id);

    if ($stmt->execute()) {
        $action = ($new_status === 'Active') ? 'activated' : 'deactivated';

        echo json_encode([
            'success' => true,
            'message' => "User account has been {$action} successfully"
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to update user status'
        ]);
    }

    $stmt->close();
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

$conn->close();
