<?php
session_start();
require_once '../db_connect.php';

/* 🔐 Session & role guard */
if (
    !isset($_SESSION['users_id'], $_SESSION['role'])
    || !in_array($_SESSION['role'], ['DCMR', 'CMR'])
) {
    header('Location: ../index.php');
    exit();
}

$users_id = $_SESSION['users_id'];
$role = $_SESSION['role'];

/* 🚫 Validate POST request */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: received.php');
    exit();
}

/* 📝 Get form data */
$dorf_id = isset($_POST['dorf_id']) ? intval($_POST['dorf_id']) : 0;
$remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';

/* ✅ Validate dorf_id */
if ($dorf_id <= 0) {
    $_SESSION['error'] = 'Invalid document ID.';
    header('Location: received.php');
    exit();
}

/* 📸 Validate signature file */
if (!isset($_FILES['signature']) || $_FILES['signature']['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['error'] = 'Signature file is required.';
    header('Location: received.php');
    exit();
}

$signature_file = $_FILES['signature'];
$allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
$max_size = 2 * 1024 * 1024; // 2MB

/* 🔍 Validate file type */
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime_type = finfo_file($finfo, $signature_file['tmp_name']);
finfo_close($finfo);

if (!in_array($mime_type, $allowed_types)) {
    $_SESSION['error'] = 'Invalid file type. Only JPG, PNG, and GIF are allowed.';
    header('Location: received.php');
    exit();
}

/* 📏 Validate file size */
if ($signature_file['size'] > $max_size) {
    $_SESSION['error'] = 'File size exceeds 2MB limit.';
    header('Location: received.php');
    exit();
}

/* 📁 Create upload directory if it doesn't exist */
$upload_dir = '../uploads/signatures/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

/* 🎯 Generate unique filename with role prefix */
$file_extension = pathinfo($signature_file['name'], PATHINFO_EXTENSION);
$role_prefix = strtolower($role); // 'dcmr' or 'cmr'
$unique_filename = 'signature_' . $role_prefix . '_' . $users_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
$upload_path = $upload_dir . $unique_filename;
$relative_path = 'uploads/signatures/' . $unique_filename;

/* 📤 Move uploaded file */
if (!move_uploaded_file($signature_file['tmp_name'], $upload_path)) {
    $_SESSION['error'] = 'Failed to upload signature file.';
    header('Location: received.php');
    exit();
}

/* 🔄 Start database transaction */
$conn->begin_transaction();

try {
    /* 1️⃣ Get role_id for the current user's role */
    $role_query = "SELECT role_id FROM roles WHERE role_name = ?";
    $role_stmt = $conn->prepare($role_query);
    $role_stmt->bind_param("s", $role);
    $role_stmt->execute();
    $role_result = $role_stmt->get_result();

    if ($role_result->num_rows === 0) {
        throw new Exception('Invalid role.');
    }

    $role_data = $role_result->fetch_assoc();
    $role_id = $role_data['role_id'];
    $role_stmt->close();

    /* 2️⃣ Determine which signature field to update based on role */
    $signature_field = '';
    if ($role === 'DCMR') {
        $signature_field = 'dcmr_signature';
    } elseif ($role === 'CMR') {
        $signature_field = 'cmr_signature';
    } else {
        throw new Exception('Invalid role for signature assignment.');
    }

    /* 3️⃣ Check if signature record exists for this dorf_id */
    $check_query = "SELECT signature_id FROM signatures WHERE dorf_id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("i", $dorf_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $record_exists = $check_result->num_rows > 0;
    $check_stmt->close();

    if ($record_exists) {
        /* 📝 Update existing signature record */
        $update_query = "UPDATE signatures SET {$signature_field} = ? WHERE dorf_id = ?";
        $signature_stmt = $conn->prepare($update_query);
        $signature_stmt->bind_param("si", $relative_path, $dorf_id);

        if (!$signature_stmt->execute()) {
            throw new Exception('Failed to update signature: ' . $signature_stmt->error);
        }
        $signature_stmt->close();
    } else {
        /* ➕ Insert new signature record with role-specific field */
        $insert_query = "
            INSERT INTO signatures (dorf_id, users_id, role_id, {$signature_field}, created_at)
            VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
        ";

        $signature_stmt = $conn->prepare($insert_query);
        $signature_stmt->bind_param("iiis", $dorf_id, $users_id, $role_id, $relative_path);

        if (!$signature_stmt->execute()) {
            throw new Exception('Failed to save signature: ' . $signature_stmt->error);
        }
        $signature_stmt->close();
    }

    /* 4️⃣ Insert approval record into history table with current_status = 'Reviewed' */
    // Only the NEW record will have current_status = 'Reviewed'
    // Previous history records will keep their original current_status values
    $current_status = 'Reviewed';
    $action = "Approved by {$role}";

    $history_query = "
        INSERT INTO history (dorf_id, action, performed_by, remarks, created_at, current_status)
        VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, ?)
    ";

    $history_stmt = $conn->prepare($history_query);
    $history_stmt->bind_param("isiss", $dorf_id, $action, $users_id, $remarks, $current_status);

    if (!$history_stmt->execute()) {
        throw new Exception('Failed to record approval in history: ' . $history_stmt->error);
    }
    $history_stmt->close();

    // === NOTIFY ORIGINATOR ===
    if (isset($dorf_info['originator_user_id']) && !empty($dorf_info['originator_user_id'])) {
        $originator_user_id = $dorf_info['originator_user_id'];

        // Get originator's role_id
        $orig_role_query = $conn->prepare("SELECT role_id FROM users WHERE users_id = ?");
        $orig_role_query->bind_param("i", $originator_user_id);
        $orig_role_query->execute();
        $orig_role_result = $orig_role_query->get_result();

        if ($orig_role_result->num_rows > 0) {
            $orig_role_data = $orig_role_result->fetch_assoc();
            $originator_role_id = $orig_role_data['role_id'];

            $notif_title = 'Document Rejected';
            $notif_message = 'Your document ID #' . $dorf_id . ' has been rejected.';
            $notif_type = 'document_rejected';
            $notif_link = 'submit.php';

            $orig_notif_stmt = $conn->prepare("INSERT INTO notifications (users_id, role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
            $orig_notif_stmt->bind_param("iissss", $originator_user_id, $originator_role_id, $notif_type, $notif_title, $notif_message, $notif_link);
            $orig_notif_stmt->execute();
            $orig_notif_stmt->close();
        }
        $orig_role_query->close();
    }

    // Commit transaction
    $conn->commit();

    $_SESSION['success'] = "Document approved successfully by {$role}!";
    header('Location: reviewed.php');
    exit();
} catch (Exception $e) {
    /* ❌ Rollback on error */
    $conn->rollback();

    /* 🗑️ Delete uploaded file if database operation failed */
    if (file_exists($upload_path)) {
        unlink($upload_path);
    }

    $_SESSION['error'] = 'Approval failed: ' . $e->getMessage();
    header('Location: received.php');
    exit();
}
