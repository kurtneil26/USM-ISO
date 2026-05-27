<?php
session_start();
require_once '../db_connect.php';

// Security check
if (!isset($_SESSION['users_id']) || ($_SESSION['role'] !== 'DCMR' && $_SESSION['role'] !== 'CMR')) {
    header('Location: ../index.php');
    exit();
}

$users_id = $_SESSION['users_id'];

// Get user information
$sql = "SELECT u.FName, u.MName, u.LName, u.role_id, r.role_name 
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        WHERE u.users_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $users_id);
$stmt->execute();
$result = $stmt->get_result();

$full_name = '';
$role_name = '';
$user_role_id = null;

if ($result->num_rows === 1) {
    $row = $result->fetch_assoc();
    $full_name = trim($row['FName'] . ' ' . ($row['MName'] ? $row['MName'] . ' ' : '') . $row['LName']);
    $role_name = $row['role_name'] ?? '';
    $user_role_id = $row['role_id'];
}
$stmt->close();

$showSuccessAlert = false;

// ===========================
// FORM SUBMISSION PROCESSING
// ===========================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // File validation
    if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
        die("Error: Please upload a valid document file.");
    }

    $file = $_FILES['document_file'];
    $max_size = 10 * 1024 * 1024; // 10MB
    $allowed_extensions = ['xlsx', 'xls', 'docx'];
    $allowed_types = [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    ];

    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($file_extension, $allowed_extensions)) {
        die("Error: Invalid file type. Only Excel (XLSX, XLS) and Word (DOCX) files are allowed.");
    }

    if (!in_array($file['type'], $allowed_types)) {
        die("Error: Invalid file type. Only Excel (XLSX, XLS) and Word (DOCX) files are allowed.");
    }

    if ($file['size'] > $max_size) {
        die("Error: File size must not exceed 10MB.");
    }

    // Get form data
    $document_type = $_POST['document_type'];
    $type_option = $_POST['document_type_option'];
    $revision_no = $_POST['revision_no'] ?? '';
    $title = $_POST['document_title'];
    $control_no = $_POST['control_number'];
    $reason = $_POST['reason'];
    $date_submitted = $_POST['date_submitted_db'];
    $created_by = $_SESSION['users_id'];
    $status = 'Submitted';

    // Upload document file
    $docDir = "../uploads/documents/";
    if (!is_dir($docDir)) {
        mkdir($docDir, 0777, true);
    }

    $docFileName = time() . "_" . basename($_FILES['document_file']['name']);
    $docPath = $docDir . $docFileName;

    if (!move_uploaded_file($_FILES['document_file']['tmp_name'], $docPath)) {
        die("Document upload failed.");
    }

    // Insert into DORF table
    $stmt = $conn->prepare("
        INSERT INTO dorf 
        (dorf_type, dorf_no, control_no, revision_no, dorf_title, reason, file_name, date_submitted, created_by, status)
        VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ssissssis",
        $document_type,
        $control_no,
        $revision_no,
        $title,
        $reason,
        $docFileName,
        $date_submitted,
        $created_by,
        $status
    );

    $stmt->execute();
    $dorf_id = $stmt->insert_id;
    $stmt->close();

    // Insert primary originator
    $stmt = $conn->prepare("
        INSERT INTO originator (dorf_id, users_id, originator_name, role_id)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("iisi", $dorf_id, $users_id, $full_name, $user_role_id);
    $stmt->execute();
    $stmt->close();

    // Insert additional originators
    if (!empty($_POST['additional_originators'])) {
        foreach ($_POST['additional_originators'] as $name) {
            if (!empty(trim($name))) {
                $stmt = $conn->prepare("
                    INSERT INTO originator (dorf_id, users_id, originator_name, role_id)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->bind_param("iisi", $dorf_id, $users_id, $name, $user_role_id);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    // Upload primary signature
    $sigDir = "../uploads/signatures/";
    if (!is_dir($sigDir)) {
        mkdir($sigDir, 0777, true);
    }

    if (!empty($_FILES['signature']['name'])) {
        $primarySigName = time() . "_primary_" . $_FILES['signature']['name'];
        move_uploaded_file($_FILES['signature']['tmp_name'], $sigDir . $primarySigName);

        $stmt = $conn->prepare("
            INSERT INTO signatures (dorf_id, users_id, role_id, signature_file)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("iiis", $dorf_id, $users_id, $user_role_id, $primarySigName);
        $stmt->execute();
        $stmt->close();
    }

    // Upload additional signatures
    if (!empty($_FILES['additional_signatures']['name'][0])) {
        foreach ($_FILES['additional_signatures']['tmp_name'] as $i => $tmpName) {
            if (!empty($_FILES['additional_signatures']['name'][$i])) {
                $sigName = time() . "_extra_" . $_FILES['additional_signatures']['name'][$i];
                move_uploaded_file($tmpName, $sigDir . $sigName);

                $stmt = $conn->prepare("
                    INSERT INTO signatures (dorf_id, users_id, role_id, signature_file)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->bind_param("iiis", $dorf_id, $users_id, $user_role_id, $sigName);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    // Insert into history table
    $action = "Submitted";
    $current_status = "Submitted";
    $remarks = "DORF submitted by " . $full_name;
    $current_datetime = date('Y-m-d H:i:s');

    $stmt = $conn->prepare("
        INSERT INTO history 
        (dorf_id, action, performed_by, remarks, created_at, updated_at, current_status)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "isissss",
        $dorf_id,
        $action,
        $created_by,
        $remarks,
        $current_datetime,
        $current_datetime,
        $current_status
    );

    $stmt->execute();
    $stmt->close();

    // ===========================
    // SEND NOTIFICATION TO ADMIN (ROLE-BASED)
    // ===========================

    $notif_title = 'New DORF Submitted';
    $notif_message = 'A new DORF (ID #' . $dorf_id . ') has been submitted by ' . $full_name . ' (' . $role_name . ').';
    $notif_type = 'dorf_submitted';
    $notif_link = 'received.php';
    $notif_date = date('Y-m-d');

    // Get Admin role_id
    $role_query = $conn->query("SELECT role_id FROM roles WHERE role_name = 'Admin' LIMIT 1");
    if ($role_row = $role_query->fetch_assoc()) {
        $admin_role_id = $role_row['role_id'];

        // Insert ONE notification for the Admin role (not tied to specific user)
        $stmt = $conn->prepare("
            INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) 
            VALUES (?, ?, ?, ?, ?, 0, NOW())
        ");
        $stmt->bind_param(
            "issss",
            $admin_role_id,
            $notif_type,
            $notif_title,
            $notif_message,
            $notif_link
        );

        $stmt->execute();
        $stmt->close();
    }

    $showSuccessAlert = true;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DORF - ISO Documents Enrollment System</title>
    <link rel="icon" type="image/png" href="../USM_Logo.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="../assets/main.js"></script>
    <link rel="stylesheet" href="../assets/style.css">
    <script src="../assets/preline.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .custom-scrollbar::-webkit-scrollbar {
            width: 8px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #a1a1a1;
        }
    </style>
</head>

<body>
    <?php include 'sidebar.php'; ?>

    <!-- Header -->
    <div class="mb-8 pb-4 border-b border-gray-300">
        <h2 class="text-2xl font-bold text-gray-800">DORF Form</h2>
    </div>

    <h3 class="text-center text-xl font-bold mb-6">Document Origination/Revision Form</h3>

    <form method="POST" enctype="multipart/form-data" id="dorfForm" class="space-y-4">

        <!-- Document Type Tabs -->
        <div class="flex justify-center mb-6">
            <div class="inline-flex rounded-md bg-gray-200 p-1">
                <button type="button" class="px-4 py-2 font-bold rounded-md bg-green-700 text-white" data-tab="form-sheet">
                    FORM SHEET
                </button>
                <button type="button" class="px-4 py-2 font-bold rounded-md hover:bg-gray-300" data-tab="procedure">
                    PROCEDURE
                </button>
                <button type="button" class="px-4 py-2 font-bold rounded-md hover:bg-gray-300" data-tab="work-instruction">
                    WORK INSTRUCTION
                </button>
            </div>
        </div>

        <input type="hidden" name="document_type" id="documentType" value="Form Sheet">

        <!-- Origination/Revision Section -->
        <div class="bg-gray-50 p-4 rounded-lg border border-gray-300">
            <div class="font-bold text-gray-700 mb-3">Select Type:</div>
            <div class="flex flex-wrap items-center gap-6">
                <div class="flex items-center">
                    <input type="radio" id="origination" name="document_type_option" value="origination" class="w-4 h-4 text-primary">
                    <label for="origination" class="ml-2 font-medium cursor-pointer">Origination</label>
                </div>

                <div class="flex items-center gap-2">
                    <input type="radio" id="revision" name="document_type_option" value="revision" class="w-4 h-4 text-primary">
                    <label for="revision" class="font-medium cursor-pointer">Revision No.</label>
                    <input type="text" name="revision_no" class="w-32 px-3 py-1 border border-gray-500 rounded disabled:bg-gray-100 disabled:cursor-not-allowed" placeholder="Enter revision number">
                </div>
            </div>
        </div>

        <!-- Document Title -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Document Title</label>
            <input type="text" name="document_title" required class="w-full px-3 py-2 border border-gray-500 rounded" placeholder="Enter document title">
        </div>

        <!-- Control Number -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Document Control No.</label>
            <input type="text" name="control_number" required class="w-full px-3 py-2 border border-gray-500 rounded" placeholder="Enter control number">
        </div>

        <!-- Reason -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Reason</label>
            <textarea name="reason" required rows="4" class="w-full px-3 py-2 border border-gray-500 rounded resize-y" placeholder="Enter reason"></textarea>
        </div>

        <!-- Primary Originator -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Originator (Primary)</label>
            <input type="text" name="originator_name" readonly class="w-full px-3 py-2 border border-gray-500 rounded bg-gray-100 cursor-not-allowed" value="<?php echo htmlspecialchars($full_name); ?>">
        </div>

        <!-- Add Originator Button -->
        <button type="button" id="addOriginatorBtn" class="mt-2 px-4 py-2 bg-green-500 text-white rounded hover:bg-green-800 transition-colors">
            <i class="fas fa-plus mr-2"></i>Add New Originator
        </button>

        <!-- Additional Originators Container -->
        <div id="additionalOriginatorsContainer" class="space-y-2 mt-2"></div>

        <!-- Position -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Position</label>
            <input type="text" name="position" required readonly class="w-full px-3 py-2 border border-gray-500 rounded bg-gray-100 cursor-not-allowed" value="<?php echo htmlspecialchars($role_name); ?>">
        </div>

        <!-- Primary Signature -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">
                Signature (Primary)
                <span class="text-green-600 text-sm">Upload</span>
            </label>
            <input type="file" name="signature" class="w-full px-3 py-2 border border-gray-500 rounded" accept=".png,.jpg,.jpeg">
        </div>

        <!-- Additional Signatures Container -->
        <div id="additionalSignaturesContainer" class="space-y-3 mt-3"></div>

        <!-- Date -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">Date</label>
            <input type="text" readonly class="w-full px-3 py-2 border border-gray-500 rounded bg-gray-100 cursor-not-allowed" value="<?php echo date('m/d/Y'); ?>">
            <input type="hidden" name="date_submitted_db" value="<?php echo date('Y-m-d'); ?>">
        </div>

        <!-- Document File -->
        <div>
            <label class="block font-bold text-gray-700 mb-1">File</label>
            <input type="file" name="document_file" required class="w-full px-3 py-2 border border-gray-500 rounded" accept=".xlsx,.xls,.docx">
        </div>

        <!-- Submit Button -->
        <div class="pt-4">
            <button type="submit" class="ml-auto block px-6 py-2 bg-green-500 text-white rounded hover:bg-green-800 transition-colors">
                Submit
            </button>
        </div>
    </form>

    <?php include 'footer.php'; ?>

    <script>
        <?php if ($showSuccessAlert): ?>
            Swal.fire({
                icon: 'success',
                title: 'Submission Successful!',
                text: 'Your DORF has been submitted successfully.',
                confirmButtonColor: '#16a34a',
                confirmButtonText: 'OK'
            }).then(() => {
                window.location.href = 'submit.php';
            });
        <?php endif; ?>

        // Tab switching
        const tabs = document.querySelectorAll('[data-tab]');
        const documentTypeInput = document.getElementById('documentType');

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => {
                    t.classList.remove('bg-green-700', 'text-white');
                    t.classList.add('hover:bg-gray-300');
                });
                tab.classList.add('bg-green-700', 'text-white');
                tab.classList.remove('hover:bg-gray-300');

                const tabType = tab.getAttribute('data-tab');
                let documentType = '';

                switch (tabType) {
                    case 'form-sheet':
                        documentType = 'Form Sheet';
                        break;
                    case 'procedure':
                        documentType = 'Procedure';
                        break;
                    case 'work-instruction':
                        documentType = 'Work Instruction';
                        break;
                }

                documentTypeInput.value = documentType;
            });
        });

        // Origination/Revision logic
        const originationRadio = document.getElementById('origination');
        const revisionRadio = document.getElementById('revision');
        const revisionInput = document.querySelector('input[name="revision_no"]');

        function initializeRevisionInput() {
            if (revisionRadio.checked) {
                revisionInput.disabled = false;
                revisionInput.required = true;
            } else {
                revisionInput.disabled = true;
                revisionInput.required = false;
            }
        }

        document.addEventListener('DOMContentLoaded', initializeRevisionInput);

        originationRadio.addEventListener('change', function() {
            if (this.checked) {
                revisionInput.disabled = true;
                revisionInput.required = false;
                revisionInput.value = '';
            }
        });

        revisionRadio.addEventListener('change', function() {
            if (this.checked) {
                revisionInput.disabled = false;
                revisionInput.required = true;
                revisionInput.focus();
            }
        });

        // Additional originators management
        const addOriginatorBtn = document.getElementById('addOriginatorBtn');
        const originatorsContainer = document.getElementById('additionalOriginatorsContainer');
        const signaturesContainer = document.getElementById('additionalSignaturesContainer');

        const MAX_ORIGINATORS = 5;
        let originatorCount = 1;

        function updateAddButtonVisibility() {
            addOriginatorBtn.style.display = (originatorCount >= MAX_ORIGINATORS) ? 'none' : 'inline-block';
        }

        function updateLabels() {
            const originatorBlocks = originatorsContainer.querySelectorAll('.originator-block');
            const signatureBlocks = signaturesContainer.querySelectorAll('.signature-block');

            originatorBlocks.forEach((block, index) => {
                block.querySelector('label').textContent = `Originator (${index + 2})`;
            });

            signatureBlocks.forEach((block, index) => {
                block.querySelector('label').innerHTML = `Signature (${index + 2}) <span class="text-green-600 text-sm">Upload</span>`;
            });
        }

        addOriginatorBtn.addEventListener('click', () => {
            if (originatorCount >= MAX_ORIGINATORS) return;

            originatorCount++;

            const originatorDiv = document.createElement('div');
            originatorDiv.className = 'originator-block relative border border-gray-300 p-3 rounded-lg opacity-0 transform -translate-y-4 transition-all duration-300';
            originatorDiv.innerHTML = `
                <button type="button" class="remove-originator absolute top-2 right-2 text-red-600 hover:text-red-800 font-bold">✕</button>
                <label class="block font-bold text-gray-700 mb-1"></label>
                <input type="text" name="additional_originators[]" required class="w-full px-3 py-2 border border-gray-500 rounded" placeholder="Enter originator name">
            `;

            const signatureDiv = document.createElement('div');
            signatureDiv.className = 'signature-block relative border border-gray-300 p-3 rounded-lg opacity-0 transform -translate-y-4 transition-all duration-300';
            signatureDiv.innerHTML = `
                <label class="block font-bold text-gray-700 mb-1"></label>
                <input type="file" name="additional_signatures[]" required class="w-full px-3 py-2 border border-gray-500 rounded" accept=".png,.jpg,.jpeg">
            `;

            originatorDiv.querySelector('.remove-originator').addEventListener('click', () => {
                Swal.fire({
                    title: 'Are you sure?',
                    text: "This will remove this originator and their signature.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, remove it!',
                    cancelButtonText: 'Cancel'
                }).then((result) => {
                    if (result.isConfirmed) {
                        originatorDiv.classList.add('opacity-0', '-translate-y-4');
                        signatureDiv.classList.add('opacity-0', '-translate-y-4');

                        setTimeout(() => {
                            originatorDiv.remove();
                            signatureDiv.remove();
                            originatorCount--;
                            updateLabels();
                            updateAddButtonVisibility();
                        }, 300);
                    }
                });
            });

            originatorsContainer.appendChild(originatorDiv);
            signaturesContainer.appendChild(signatureDiv);

            requestAnimationFrame(() => {
                originatorDiv.classList.remove('opacity-0', '-translate-y-4');
                signatureDiv.classList.remove('opacity-0', '-translate-y-4');
            });

            updateLabels();
            updateAddButtonVisibility();
        });

        updateAddButtonVisibility();

        // Form submission with confirmation
        const dorfForm = document.getElementById('dorfForm');

        dorfForm.addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            const documentFile = formData.get('document_file');

            if (!documentFile || !documentFile.name) {
                Swal.fire({
                    icon: 'error',
                    title: 'File Required',
                    text: 'Please upload a document file.',
                    confirmButtonColor: '#dc2626'
                });
                return;
            }

            const allowedExtensions = ['xlsx', 'xls', 'docx'];
            const fileExtension = documentFile.name.split('.').pop().toLowerCase();

            if (!allowedExtensions.includes(fileExtension)) {
                Swal.fire({
                    icon: 'error',
                    title: 'Invalid File Type',
                    text: 'Only Excel (XLSX, XLS) and Word (DOCX) files are allowed.',
                    confirmButtonColor: '#dc2626'
                });
                return;
            }

            const maxSize = 10 * 1024 * 1024;
            if (documentFile.size > maxSize) {
                Swal.fire({
                    icon: 'error',
                    title: 'File Too Large',
                    text: 'File size must not exceed 10MB.',
                    confirmButtonColor: '#dc2626'
                });
                return;
            }

            const documentType = formData.get('document_type');
            const typeOption = formData.get('document_type_option');
            const revisionNo = formData.get('revision_no') || 'N/A';
            const title = formData.get('document_title');
            const controlNo = formData.get('control_number');
            const reason = formData.get('reason');
            const primaryOriginator = formData.get('originator_name');
            const additionalOriginators = formData.getAll('additional_originators[]');
            const position = formData.get('position');
            const date = formData.get('date_submitted_db');
            const primarySignature = formData.get('signature');
            const additionalSignatures = formData.getAll('additional_signatures[]');

            let originatorsHTML = `<div class="text-left mb-2"><strong>1. ${primaryOriginator}</strong> (Primary)</div>`;

            additionalOriginators.forEach((originator, index) => {
                if (originator) {
                    originatorsHTML += `<div class="text-left mb-2"><strong>${index + 2}. ${originator}</strong></div>`;
                }
            });

            let filesHTML = `<div class="text-left mb-2"><strong>Document:</strong> ${documentFile.name}</div>`;

            if (primarySignature.name) {
                filesHTML += `<div class="text-left mb-2"><strong>Primary Signature:</strong> ${primarySignature.name}</div>`;
            }

            additionalSignatures.forEach((sig, index) => {
                if (sig.name) {
                    filesHTML += `<div class="text-left mb-2"><strong>Signature ${index + 2}:</strong> ${sig.name}</div>`;
                }
            });

            Swal.fire({
                title: 'Review Your Submission',
                html: `
                    <div class="text-left space-y-4" style="max-height: 500px; overflow-y: auto;">
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Document Type:</p>
                            <p class="text-gray-600">${documentType}</p>
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Type:</p>
                            <p class="text-gray-600">${typeOption.charAt(0).toUpperCase() + typeOption.slice(1)}</p>
                            ${typeOption === 'revision' ? `<p class="text-gray-600"><strong>Revision No:</strong> ${revisionNo}</p>` : ''}
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Document Title:</p>
                            <p class="text-gray-600">${title}</p>
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Control Number:</p>
                            <p class="text-gray-600">${controlNo}</p>
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Reason:</p>
                            <p class="text-gray-600">${reason}</p>
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Originator(s):</p>
                            ${originatorsHTML}
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Position:</p>
                            <p class="text-gray-600">${position}</p>
                        </div>
                        <div class="border-b pb-3">
                            <p class="font-bold text-gray-700 mb-2">Date:</p>
                            <p class="text-gray-600">${date}</p>
                        </div>
                        <div>
                            <p class="font-bold text-gray-700 mb-2">Uploaded Files:</p>
                            ${filesHTML}
                        </div>
                    </div>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Yes, Submit!',
                cancelButtonText: 'Cancel',
                width: '600px',
                customClass: {
                    popup: 'custom-scrollbar'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Submitting...',
                        text: 'Please wait while we process your submission.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        showConfirmButton: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    dorfForm.submit();
                }
            });
        });
    </script>
</body>

</html>