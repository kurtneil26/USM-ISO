<?php
session_start();
require_once '../db_connect.php';

header('Content-Type: application/json');

// Add error logging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Check authentication
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access'
    ]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate inputs
    $dorf_id = isset($_POST['dorf_id']) ? intval($_POST['dorf_id']) : 0;
    $send_to = isset($_POST['send_to']) ? trim($_POST['send_to']) : '';
    $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';
    $performed_by = $_SESSION['users_id'];

    // Validate dorf_id
    if ($dorf_id <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid document ID'
        ]);
        exit();
    }

    // Validate send_to
    if (!in_array($send_to, ['originator', 'dcmr', 'cmr'])) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid recipient selected'
        ]);
        exit();
    }

    // Handle signature upload if sending to originator
    $signature_filename = null;
    $upload_success = false;
    $upload_path = '';

    if ($send_to === 'originator') {
        // Signature is required when sending to originator
        if (!isset($_FILES['signature']) || $_FILES['signature']['error'] !== UPLOAD_ERR_OK) {
            $error_message = 'Signature file is required when sending to originator';

            if (isset($_FILES['signature'])) {
                switch ($_FILES['signature']['error']) {
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $error_message = 'File size exceeds maximum allowed';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $error_message = 'No signature file was uploaded';
                        break;
                    case UPLOAD_ERR_PARTIAL:
                        $error_message = 'File upload was interrupted';
                        break;
                }
            }

            echo json_encode([
                'success' => false,
                'message' => $error_message
            ]);
            exit();
        }

        $signature_file = $_FILES['signature'];

        // Validate file type
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $file_type = finfo_file($finfo, $signature_file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($file_type, $allowed_types)) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid file type. Only JPG, PNG, and GIF are allowed'
            ]);
            exit();
        }

        // Validate file size (2MB max)
        if ($signature_file['size'] > 2 * 1024 * 1024) {
            echo json_encode([
                'success' => false,
                'message' => 'File size must not exceed 2MB'
            ]);
            exit();
        }

        // Generate unique filename
        $file_extension = strtolower(pathinfo($signature_file['name'], PATHINFO_EXTENSION));
        $signature_filename = 'admin_sig_' . $dorf_id . '_' . time() . '.' . $file_extension;

        // Define upload directory
        $upload_dir = '../uploads/signatures/';

        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Failed to create upload directory'
                ]);
                exit();
            }
        }

        // Upload file
        $upload_path = $upload_dir . $signature_filename;
        if (move_uploaded_file($signature_file['tmp_name'], $upload_path)) {
            $upload_success = true;
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Failed to upload signature file'
            ]);
            exit();
        }
    }

    try {
        $conn->begin_transaction();

        // Determine action and new status based on send_to
        $action = '';
        $history_status = '';

        if ($send_to === 'originator') {
            // Update dorf table status to 'Approved' when sending to originator
            $update_dorf_sql = "UPDATE dorf SET status = 'Approved' WHERE dorf_id = ?";
            $update_dorf_stmt = $conn->prepare($update_dorf_sql);

            if (!$update_dorf_stmt) {
                throw new Exception("Failed to prepare update statement: " . $conn->error);
            }

            $update_dorf_stmt->bind_param("i", $dorf_id);

            if (!$update_dorf_stmt->execute()) {
                throw new Exception("Failed to update dorf status: " . $update_dorf_stmt->error);
            }

            if ($update_dorf_stmt->affected_rows === 0) {
                // Check if document exists
                $check_sql = "SELECT dorf_id FROM dorf WHERE dorf_id = ?";
                $check_stmt = $conn->prepare($check_sql);
                $check_stmt->bind_param("i", $dorf_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();

                if ($check_result->num_rows === 0) {
                    throw new Exception("Document not found");
                }
                $check_stmt->close();
            }

            $update_dorf_stmt->close();

            $action = 'Document approved and sent to ORIGINATOR';
            $history_status = 'Approved';
        } elseif ($send_to === 'dcmr') {
            // Only insert into history, don't update dorf table
            $action = 'Document approved and sent to DCMR';
            $history_status = 'Sent to DCMR';
        } elseif ($send_to === 'cmr') {
            // Only insert into history, don't update dorf table
            $action = 'Document approved and sent to CMR';
            $history_status = 'Sent to CMR';
        }

        // Insert into history table
        $history_sql = "INSERT INTO history 
            (dorf_id, action, performed_by, remarks, current_status, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())";

        $history_stmt = $conn->prepare($history_sql);

        if (!$history_stmt) {
            throw new Exception("Failed to prepare history statement: " . $conn->error);
        }

        $history_stmt->bind_param(
            "isiss",
            $dorf_id,
            $action,
            $performed_by,
            $remarks,
            $history_status
        );

        if (!$history_stmt->execute()) {
            throw new Exception("Failed to insert history: " . $history_stmt->error);
        }

        $history_stmt->close();

        // Save signature to database if uploading to originator
        if ($send_to === 'originator' && $upload_success && $signature_filename) {
            // Check if signature record exists for this dorf_id
            $check_sql = "SELECT signature_id FROM signatures WHERE dorf_id = ?";
            $check_stmt = $conn->prepare($check_sql);

            if (!$check_stmt) {
                throw new Exception("Failed to prepare signature check: " . $conn->error);
            }

            $check_stmt->bind_param("i", $dorf_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();

            if ($check_result->num_rows > 0) {
                // Update existing signature record
                $update_sig_sql = "UPDATE signatures SET admin_signature = ?, users_id = ? WHERE dorf_id = ?";
                $update_sig_stmt = $conn->prepare($update_sig_sql);

                if (!$update_sig_stmt) {
                    throw new Exception("Failed to prepare signature update: " . $conn->error);
                }

                $update_sig_stmt->bind_param("sii", $signature_filename, $performed_by, $dorf_id);

                if (!$update_sig_stmt->execute()) {
                    throw new Exception("Failed to update signature: " . $update_sig_stmt->error);
                }

                $update_sig_stmt->close();
            } else {
                // Insert new signature record
                // Get the admin role_id
                $role_query = "SELECT role_id FROM users WHERE users_id = ?";
                $role_stmt = $conn->prepare($role_query);

                if (!$role_stmt) {
                    throw new Exception("Failed to prepare role query: " . $conn->error);
                }

                $role_stmt->bind_param("i", $performed_by);
                $role_stmt->execute();
                $role_result = $role_stmt->get_result();
                $role_data = $role_result->fetch_assoc();
                $role_id = $role_data['role_id'] ?? 1;
                $role_stmt->close();

                $insert_sig_sql = "INSERT INTO signatures (dorf_id, users_id, role_id, admin_signature, created_at) 
                                   VALUES (?, ?, ?, ?, NOW())";
                $insert_sig_stmt = $conn->prepare($insert_sig_sql);

                if (!$insert_sig_stmt) {
                    throw new Exception("Failed to prepare signature insert: " . $conn->error);
                }

                $insert_sig_stmt->bind_param("iiis", $dorf_id, $performed_by, $role_id, $signature_filename);

                if (!$insert_sig_stmt->execute()) {
                    throw new Exception("Failed to insert signature: " . $insert_sig_stmt->error);
                }

                $insert_sig_stmt->close();
            }

            $check_stmt->close();
        }

        // === SEND NOTIFICATIONS ===

        if ($send_to === 'originator') {
            // Notify the originator that their document has been approved
            $orig_query = $conn->prepare("SELECT created_by FROM dorf WHERE dorf_id = ?");
            $orig_query->bind_param("i", $dorf_id);
            $orig_query->execute();
            $orig_result = $orig_query->get_result();

            if ($orig_result->num_rows > 0) {
                $orig_data = $orig_result->fetch_assoc();
                $originator_user_id = $orig_data['created_by'];

                $orig_role_query = $conn->prepare("SELECT role_id FROM users WHERE users_id = ?");
                $orig_role_query->bind_param("i", $originator_user_id);
                $orig_role_query->execute();
                $orig_role_result = $orig_role_query->get_result();
                $orig_role_data = $orig_role_result->fetch_assoc();
                $originator_role_id = $orig_role_data['role_id'];
                $orig_role_query->close();

                $notif_stmt = $conn->prepare("INSERT INTO notifications (users_id, role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, 'document_approved', 'Document Approved', ?, 'received.php', 0, NOW())");
                $notif_msg = 'Your document ID #' . $dorf_id . ' has been approved by Admin.';
                $notif_stmt->bind_param("iis", $originator_user_id, $originator_role_id, $notif_msg);
                $notif_stmt->execute();
                $notif_stmt->close();
            }
            $orig_query->close();
        } elseif ($send_to === 'dcmr') {
            // Notify all DCMR users (role_id = 3)
            $dcmr_role_id = 3;
            $notif_title = 'Document Sent for Review';
            $notif_message = 'Document ID #' . $dorf_id . ' has been sent to DCMR for review.';
            $notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, 'document_sent', ?, ?, 'received.php', 0, NOW())");
            $notif_stmt->bind_param("iss", $dcmr_role_id, $notif_title, $notif_message);
            $notif_stmt->execute();
            $notif_stmt->close();
        } elseif ($send_to === 'cmr') {
            // Notify all CMR users (role_id = 4)
            $cmr_role_id = 4;
            $notif_title = 'Document Sent for Review';
            $notif_message = 'Document ID #' . $dorf_id . ' has been sent to CMR for review.';
            $notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, 'document_sent', ?, ?, 'received.php', 0, NOW())");
            $notif_stmt->bind_param("iss", $cmr_role_id, $notif_title, $notif_message);
            $notif_stmt->execute();
            $notif_stmt->close();
        }

        // Commit the transaction
        $conn->commit();

        $success_message = 'Document approved and sent successfully!';
        if ($send_to === 'originator' && $upload_success) {
            $success_message .= ' Signature has been attached.';
        }

        echo json_encode([
            'success' => true,
            'message' => $success_message
        ]);
    } catch (Exception $e) {
        $conn->rollback();

        // Delete uploaded signature file if transaction fails
        if ($upload_success && $signature_filename && !empty($upload_path) && file_exists($upload_path)) {
            unlink($upload_path);
        }

        error_log("Approval error: " . $e->getMessage());

        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
}
