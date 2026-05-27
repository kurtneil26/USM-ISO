<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Check if user is logged in and is an Admin
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and sanitize POST data
    $users_id = isset($_POST['users_id']) ? intval($_POST['users_id']) : 0;
    $fname = isset($_POST['fname']) ? trim($_POST['fname']) : '';
    $mname = isset($_POST['mname']) ? trim($_POST['mname']) : '';
    $lname = isset($_POST['lname']) ? trim($_POST['lname']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $role_id = isset($_POST['role_id']) ? intval($_POST['role_id']) : 0;

    // Validate input
    if ($users_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid user ID']);
        exit();
    }

    if (empty($fname) || empty($lname) || empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Please fill in all required fields']);
        exit();
    }

    if ($role_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid role selected']);
        exit();
    }

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        exit();
    }

    try {
        // Check if email already exists for another user
        $checkEmail = $conn->prepare("SELECT users_id FROM users WHERE Email = ? AND users_id != ?");
        $checkEmail->bind_param("si", $email, $users_id);
        $checkEmail->execute();
        $result = $checkEmail->get_result();

        if ($result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Email already exists']);
            exit();
        }
        $checkEmail->close();

        // Check if role exists
        $checkRole = $conn->prepare("SELECT role_id FROM roles WHERE role_id = ?");
        $checkRole->bind_param("i", $role_id);
        $checkRole->execute();
        $roleResult = $checkRole->get_result();

        if ($roleResult->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid role selected']);
            exit();
        }
        $checkRole->close();

        // Update user
        $stmt = $conn->prepare("UPDATE users SET FName = ?, MName = ?, LName = ?, Email = ?, role_id = ? WHERE users_id = ?");
        $stmt->bind_param("ssssii", $fname, $mname, $lname, $email, $role_id, $users_id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['success' => true, 'message' => 'User updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No changes made']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }

        $stmt->close();
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

$conn->close();
