<?php
include 'db_connect.php';
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

/* ───────────────────────────────────────────────
   STEP 1 – Verify email exists
─────────────────────────────────────────────── */
if ($action === 'check_email') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your email.']);
        exit;
    }


    // Check if email exists and is active
    // $stmt = $conn->prepare("SELECT users_id FROM users WHERE Email = ? AND status = 'Active'");

    // Check if email exists and is active or inactive
    $stmt = $conn->prepare("SELECT users_id FROM users WHERE Email = ? AND status IN ('Active','Inactive')");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'No active account found with that email.']);
        exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

/* ───────────────────────────────────────────────
   STEP 2 – Check if selected question matches stored
─────────────────────────────────────────────── */
if ($action === 'verify_question') {
    $email             = trim($_POST['email']    ?? '');
    $selected_question = trim($_POST['question'] ?? '');

    if (empty($email) || empty($selected_question)) {
        echo json_encode(['success' => false, 'message' => 'Please select a security question.']);
        exit;
    }

    //Active Only
    // $stmt = $conn->prepare("SELECT security_question FROM users WHERE Email = ? AND status = 'Inactive'");

    //Both Active and Inactive Accounts
    $stmt = $conn->prepare("SELECT security_question FROM users WHERE Email = ? AND status IN('Active','Inactive')");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Account not found.']);
        exit;
    }

    $row = $result->fetch_assoc();

    if ($selected_question !== $row['security_question']) {
        echo json_encode(['success' => false, 'message' => 'That is not the security question you chose during registration. Please try again.']);
        exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

/* ───────────────────────────────────────────────
   STEP 3 – Verify security answer
─────────────────────────────────────────────── */
if ($action === 'verify_answer') {
    $email  = trim($_POST['email']  ?? '');
    $answer = strtolower(trim($_POST['answer'] ?? ''));

    if (empty($email) || empty($answer)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your answer.']);
        exit;
    }

    //Active Only
    //$stmt = $conn->prepare("SELECT security_answer FROM users WHERE Email = ? AND status = 'Active'");

    //Both Active and Inactive Accounts
    $stmt = $conn->prepare("SELECT security_answer FROM users WHERE Email = ? AND status IN ('Active', 'Inactive')");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Account not found.']);
        exit;
    }

    $row = $result->fetch_assoc();

    if (!password_verify($answer, $row['security_answer'])) {
        echo json_encode(['success' => false, 'message' => 'Incorrect answer. Please try again.']);
        exit;
    }

    echo json_encode(['success' => true]);
    exit;
}

/* ───────────────────────────────────────────────
   STEP 4 – Reset password
─────────────────────────────────────────────── */
if ($action === 'reset_password') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';

    if (empty($email) || empty($password) || empty($confirm)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required.']);
        exit;
    }

    if ($password !== $confirm) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    // if (strlen($password) < 8) {
    //     echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters.']);
    //     exit;
    // }

    $hashed = password_hash($password, PASSWORD_DEFAULT);
    //Both Inactive and Active Account
    $stmt   = $conn->prepare("UPDATE users SET Password = ? WHERE Email = ? AND status IN ('Active', 'Inactive')");

    //Active Account Only
    // $stmt   = $conn->prepare("UPDATE users SET Password = ? WHERE Email = ? AND status = 'Active'");
    $stmt->bind_param("ss", $hashed, $email);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update password. Please try again.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
