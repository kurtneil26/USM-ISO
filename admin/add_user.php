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
    $fname = isset($_POST['fname']) ? trim($_POST['fname']) : '';
    $mname = isset($_POST['mname']) ? trim($_POST['mname']) : '';
    $lname = isset($_POST['lname']) ? trim($_POST['lname']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $role_id = isset($_POST['role_id']) ? intval($_POST['role_id']) : 0;

    // Validate input
    if (empty($fname) || empty($lname) || empty($email) || empty($password)) {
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

    // Validate password length
    if (strlen($password) < 6) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters long']);
        exit();
    }

    try {
        // Check if email already exists
        $checkEmail = $conn->prepare("SELECT users_id FROM users WHERE Email = ?");
        $checkEmail->bind_param("s", $email);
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

        // Hash the password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Insert new user with Inactive status by default
        $stmt = $conn->prepare("INSERT INTO users (FName, MName, LName, Email, Password, role_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Inactive', NOW())");
        $stmt->bind_param("sssssi", $fname, $mname, $lname, $email, $hashedPassword, $role_id);

        if ($stmt->execute()) {
            // Get Admin role_id
            $admin_role_query = $conn->query("SELECT role_id FROM roles WHERE role_name = 'Admin'");

            if ($admin_role_query && $admin_role_query->num_rows > 0) {
                $admin_role = $admin_role_query->fetch_assoc();
                $admin_role_id = $admin_role['role_id'];

                // Create ONE notification for all Admins
                $notif_title = 'New User Registered';
                $notif_message = 'A new user ("' . $fname . ' ' . $lname . '") has registered.';
                $notif_type = 'user_registration';
                $notif_link = 'users.php';

                $notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
                $notif_stmt->bind_param("issss", $admin_role_id, $notif_type, $notif_title, $notif_message, $notif_link);
                $notif_stmt->execute();
                $notif_stmt->close();
            }

            echo json_encode(['success' => true, 'message' => 'User added successfully']);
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
