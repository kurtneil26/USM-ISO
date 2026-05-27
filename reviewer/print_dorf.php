<?php
session_start();
require_once '../db_connect.php';

if (!isset($_SESSION['users_id']) || ($_SESSION['role'] !== 'DCMR' && $_SESSION['role'] !== 'CMR')) {
    header('Location: ../index.php');
    exit();
}

// Get the DORF ID from URL parameter
$dorf_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($dorf_id === 0) {
    die('Invalid DORF ID');
}

// Fetch DORF details along with latest history
$sql = "
SELECT 
    d.dorf_id,
    d.dorf_type,
    d.control_no,
    d.revision_no,
    d.dorf_title,
    d.reason,
    d.file_name,
    d.date_submitted,
    d.status,
    d.dorf_no,
    h.current_status,
    h.remarks as qc_reason
FROM dorf d
LEFT JOIN history h ON h.history_id = (
    SELECT h2.history_id
    FROM history h2
    WHERE h2.dorf_id = d.dorf_id
    ORDER BY h2.history_id DESC
    LIMIT 1
)
WHERE d.dorf_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $dorf_id);
$stmt->execute();
$result = $stmt->get_result();
$dorf = $result->fetch_assoc();

if (!$dorf) {
    die('DORF not found');
}

// Use the latest status from history if available, otherwise use dorf status
$currentStatus = $dorf['current_status'] ?? $dorf['status'];

// Define $hasRevision AFTER $dorf is populated
$hasRevision = !empty($dorf['revision_no']);

// Fetch Admin (QC) signature for QC Disposition
$sql_admin = "
SELECT 
    s.admin_signature as signature_file,
    s.created_at as date_signed
FROM signatures s
WHERE s.dorf_id = ?
LIMIT 1";

$stmt_admin = $conn->prepare($sql_admin);
$stmt_admin->bind_param("i", $dorf_id);
$stmt_admin->execute();
$admin_result = $stmt_admin->get_result();
$admin = $admin_result->fetch_assoc();

// ===== QC DISPOSITION LOGIC =====
$isOnHold = ($currentStatus === 'On-Hold');
$isForEncoding = ($currentStatus !== 'On-Hold');  // TRUE for any status except 'On-Hold'

// Show signature only if Admin has signed
$adminSignatureExists = ($admin && !empty($admin['signature_file']));


// ===== QC DISPOSITION LOGIC =====
$isOnHold = ($currentStatus === 'On-Hold');
$isForEncoding = ($currentStatus !== 'On-Hold');

// Show checkbox and signature only if Admin has signed
$showCheckbox = ($admin && !empty($admin['signature_file']));
$adminSignatureExists = ($admin && !empty($admin['signature_file']));

// Fetch all originators for this DORF
$sql_originators = "
SELECT 
    o.originator_id,
    o.originator_name,
    o.dorf_id,
    o.users_id,
    o.role_id,
    r.role_name
FROM originator o
LEFT JOIN roles r ON o.role_id = r.role_id
WHERE o.dorf_id = ?
ORDER BY o.originator_id ASC
LIMIT 5";

$stmt_orig = $conn->prepare($sql_originators);
$stmt_orig->bind_param("i", $dorf_id);
$stmt_orig->execute();
$originators_result = $stmt_orig->get_result();
$originators = $originators_result->fetch_all(MYSQLI_ASSOC);

// Fetch all signatures for this DORF ordered by signature_id
$sql_signatures = "
SELECT 
    signature_id,
    signature_file,
    created_at,
    users_id,
    role_id
FROM signatures
WHERE dorf_id = ?
ORDER BY signature_id ASC";

$stmt_sigs = $conn->prepare($sql_signatures);
$stmt_sigs->bind_param("i", $dorf_id);
$stmt_sigs->execute();
$signatures_result = $stmt_sigs->get_result();
$all_signatures = $signatures_result->fetch_all(MYSQLI_ASSOC);

// Match signatures to originators by index (sequential matching)
// Assuming the first signature goes to the first originator, etc.
foreach ($originators as $index => &$originator) {
    if (isset($all_signatures[$index])) {
        $originator['signature_file'] = $all_signatures[$index]['signature_file'];
        $originator['date_signed'] = $all_signatures[$index]['created_at'];
    } else {
        $originator['signature_file'] = null;
        $originator['date_signed'] = null;
    }
}
unset($originator); // Break reference

// Separate primary originator and additional originators
$primary_originator = isset($originators[0]) ? $originators[0] : null;
$additional_originators = array_slice($originators, 1, 4); // Get only 4 additional originators (max 5 total)

// Fetch DCMR signature - FIXED QUERY
$sql_dcmr = "
SELECT 
    u.FName,
    u.MName,
    u.LName,
    u.users_id,
    s.dcmr_signature as signature_file,
    s.created_at as date_signed
FROM users u
LEFT JOIN signatures s ON s.dorf_id = ?
WHERE u.role_id = (SELECT role_id FROM roles WHERE role_name = 'DCMR' LIMIT 1)
LIMIT 1";

$stmt_dcmr = $conn->prepare($sql_dcmr);
$stmt_dcmr->bind_param("i", $dorf_id);
$stmt_dcmr->execute();
$dcmr_result = $stmt_dcmr->get_result();
$dcmr = $dcmr_result->fetch_assoc();

// Only show date if dcmr_signature field is not NULL/empty
if ($dcmr && empty($dcmr['signature_file'])) {
    $dcmr['date_signed'] = null;
}

// Fetch CMR signature - FIXED QUERY
$sql_cmr = "
SELECT 
    u.FName,
    u.MName,
    u.LName,
    u.users_id,
    s.cmr_signature as signature_file,
    s.created_at as date_signed
FROM users u
LEFT JOIN signatures s ON s.dorf_id = ?
WHERE u.role_id = (SELECT role_id FROM roles WHERE role_name = 'CMR' LIMIT 1)
LIMIT 1";

$stmt_cmr = $conn->prepare($sql_cmr);
$stmt_cmr->bind_param("i", $dorf_id);
$stmt_cmr->execute();
$cmr_result = $stmt_cmr->get_result();
$cmr = $cmr_result->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print DORF - <?= htmlspecialchars($dorf['control_no']) ?></title>
    <link rel="icon" type="image/png" href="../USM_Logo.png">
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        @media print {
            @page {
                size: landscape;
                margin: 0.5cm;
            }

            body {
                margin: 0;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }
        }

        body {
            font-family: Arial, sans-serif;
        }

        table {
            border-collapse: collapse;
        }

        td {
            vertical-align: middle;
        }
    </style>
</head>

<body class="bg-gray-100">
    <!-- Print Button (Hidden when printing) -->
    <div class="no-print bg-white shadow-md py-4 px-6 mb-6 flex justify-between items-center">
        <h1 class="text-2xl font-bold text-gray-800">DORF Print Preview</h1>
        <div class="flex gap-3">
            <button onclick="window.print()" class="bg-green-600 hover:bg-green-700 text-white px-6 py-2 rounded-lg font-semibold flex items-center gap-2 transition">
                <i class="fa-solid fa-print"></i>
                Print Document
            </button>
            <button onclick="window.close()" class="bg-gray-600 hover:bg-gray-700 text-white px-6 py-2 rounded-lg font-semibold transition">
                Close
            </button>
        </div>
    </div>

    <!-- DORF Form - Landscape Layout -->
    <div class="max-w-[1200px] mx-auto bg-white p-6 shadow-lg">

        <table class="w-full border-2 border-black text-[11px]">

            <!-- University Header -->
            <tr>
                <td rowspan="3" class="w-[100px] text-center align-middle p-2">
                    <img src="../USM_Logo.png" class="w-16 mx-auto">
                </td>
                <td colspan="14" class="text-center font-bold text-[14px] py-1">
                    UNIVERSITY OF SOUTHERN MINDANAO
                </td>
            </tr>
            <tr>
                <td colspan="14" class="text-center text-[12px]">
                    Kabacan, Cotabato
                </td>
            </tr>
            <tr>
                <td colspan="14" class="text-center text-[12px]">
                    Philippines
                </td>
            </tr>

            <!-- Form Title -->
            <tr class="bg-gray-200">
                <td colspan="15" class="border-2 border-black text-center font-bold py-2">
                    DOCUMENT ORIGINATION/ REVISION FORM<br>
                    <span class="text-[11px]">(FORM SHEET)</span>
                </td>
            </tr>

            <!-- DORF No + Type -->
            <tr>
                <td colspan="3" class="border-2 border-black font-bold px-2 py-2">
                    DORF No.
                </td>
                <td colspan="6" class="border-2 border-black px-20 py-2">
                    <?= htmlspecialchars($dorf['dorf_no']) ?>
                </td>
                <td colspan="6" class="border-2 border-black text-center py-2">
                    <label class="mr-10 font-bold">
                        <input type="checkbox" <?= !$hasRevision ? 'checked' : '' ?> disabled>
                        ORIGINATION
                    </label>

                    <label class="font-bold">
                        <input type="checkbox" <?= $hasRevision ? 'checked' : '' ?> disabled>
                        REVISION No.
                        <span class="ml-2 border-b border-black inline-block w-20 text-center">
                            <?= htmlspecialchars($dorf['revision_no'] ?? '') ?>
                        </span>
                    </label>
                </td>
            </tr>

            <!-- Document Title -->
            <tr>
                <td colspan="3" class="border-2 border-black font-bold px-2 py-2">
                    DOCUMENT TITLE
                </td>
                <td colspan="12" class="border-2 border-black px-2 py-2">
                    <?= htmlspecialchars($dorf['dorf_title']) ?>
                </td>
            </tr>

            <!-- Document Control Number -->
            <tr>
                <td colspan="3" class="border-2 border-black font-bold px-2 py-2">
                    DOCUMENT CONTROL NUMBER
                </td>
                <td colspan="12" class="border-2 border-black px-2 py-2">
                    <?= htmlspecialchars($dorf['control_no']) ?>
                </td>
            </tr>

            <!-- Reason Row -->
            <tr>
                <td colspan="3" class="border-2 border-black font-bold align-top px-2 py-2">
                    REASON FOR ORIGINATION / REVISION
                </td>
                <td colspan="12" class="border-2 border-black h-24 align-top p-2">
                    <?= nl2br(htmlspecialchars($dorf['reason'])) ?>
                </td>
            </tr>
        </table>

        <div class="italic text-[9px] mt-2 mb-2">
            Note: All originators must attach copy of concerned document.
        </div>

        <table class="w-full border-2 border-black text-[11px]">
            <!-- Signature Headers -->
            <tr class="bg-gray-100">
                <td colspan="2" class="border-2 border-black text-center font-bold px-1 py-1">Cycle</td>
                <td colspan="3" class="border-2 border-black text-center font-bold px-1 py-1">NAME</td>
                <td colspan="3" class="border-2 border-black text-center font-bold px-1 py-1">POSITION</td>
                <td colspan="4" class="border-2 border-black text-center font-bold px-1 py-1">SIGNATURE</td>
                <td colspan="3" class="border-2 border-black text-center font-bold px-1 py-1">DATE</td>
            </tr>

            <!-- Primary Prepared By -->
            <tr>
                <td colspan="2" class="border-2 border-black text-center font-bold px-2 py-3">Prepared:</td>
                <td colspan="3" class="border-2 border-black px-2 py-3">
                    <?php if ($primary_originator): ?>
                        <?= htmlspecialchars($primary_originator['originator_name']) ?>
                    <?php endif; ?>
                </td>
                <td colspan="3" class="border-2 border-black px-2 py-3">
                    Originator
                </td>
                <td colspan="4" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($primary_originator && $primary_originator['signature_file']): ?>
                        <img src="../uploads/signatures/<?= htmlspecialchars($primary_originator['signature_file']) ?>" alt="Signature" class="h-10 mx-auto">
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet signed</span>
                    <?php endif; ?>
                </td>
                <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($primary_originator && $primary_originator['date_signed']): ?>
                        <?= date('M d, Y', strtotime($primary_originator['date_signed'])) ?>
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet signed</span>
                    <?php endif; ?>
                </td>
            </tr>

            <!-- Additional Originators (Maximum 4) -->
            <?php foreach ($additional_originators as $originator): ?>
                <tr>
                    <td colspan="2" class="border-2 border-black text-center px-2 py-3"></td>
                    <td colspan="3" class="border-2 border-black px-2 py-3">
                        <?= htmlspecialchars($originator['originator_name']) ?>
                    </td>
                    <td colspan="3" class="border-2 border-black px-2 py-3">
                        Originator
                    </td>
                    <td colspan="4" class="border-2 border-black text-center px-2 py-3">
                        <?php if ($originator['signature_file']): ?>
                            <img src="../uploads/signatures/<?= htmlspecialchars($originator['signature_file']) ?>" alt="Signature" class="h-10 mx-auto">
                        <?php else: ?>
                            <span class="text-[8px] text-gray-400 italic">Not yet signed</span>
                        <?php endif; ?>
                    </td>
                    <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                        <?php if ($originator['date_signed']): ?>
                            <?= date('M d, Y', strtotime($originator['date_signed'])) ?>
                        <?php else: ?>
                            <span class="text-[8px] text-gray-400 italic">Not yet signed</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <!-- Empty rows to fill remaining space (if less than 4 additional originators) -->
            <?php
            $remaining_rows = 4 - count($additional_originators);
            for ($i = 0; $i < $remaining_rows; $i++):
            ?>
                <tr>
                    <td colspan="2" class="border-2 border-black text-center px-2 py-3"></td>
                    <td colspan="3" class="border-2 border-black px-2 py-3"></td>
                    <td colspan="3" class="border-2 border-black px-2 py-3"></td>
                    <td colspan="4" class="border-2 border-black text-center px-2 py-3"></td>
                    <td colspan="3" class="border-2 border-black text-center px-2 py-3"></td>
                </tr>
            <?php endfor; ?>

            <!-- Reviewed -->
            <tr>
                <td colspan="2" class="border-2 border-black text-center font-bold px-2 py-3">Reviewed:</td>
                <td colspan="3" class="border-2 border-black px-2 py-3">

                </td>
                <td colspan="3" class="border-2 border-black px-2 py-3">DCMR</td>
                <td colspan="4" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($dcmr && !empty($dcmr['signature_file'])): ?>
                        <img src="../<?= htmlspecialchars($dcmr['signature_file']) ?>" alt="DCMR Signature" class="h-10 mx-auto">
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet reviewed</span>
                    <?php endif; ?>
                </td>
                <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($dcmr && !empty($dcmr['signature_file']) && $dcmr['date_signed']): ?>
                        <?= date('M d, Y', strtotime($dcmr['date_signed'])) ?>
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet reviewed</span>
                    <?php endif; ?>
                </td>
            </tr>

            <!-- Approved Row -->
            <tr>
                <td colspan="2" class="border-2 border-black text-center font-bold px-2 py-3">Approved:</td>
                <td colspan="3" class="border-2 border-black px-2 py-3">

                </td>
                <td colspan="3" class="border-2 border-black px-2 py-3">CMR</td>
                <td colspan="4" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($cmr && !empty($cmr['signature_file'])): ?>
                        <img src="../<?= htmlspecialchars($cmr['signature_file']) ?>" alt="CMR Signature" class="h-10 mx-auto">
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet approved</span>
                    <?php endif; ?>
                </td>
                <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($cmr && !empty($cmr['signature_file']) && $cmr['date_signed']): ?>
                        <?= date('M d, Y', strtotime($cmr['date_signed'])) ?>
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet approved</span>
                    <?php endif; ?>
                </td>
            </tr>

            <!-- DC Disposition Rows -->
            <tr>
                <td rowspan="2" colspan="3" class="border-2 border-black font-bold text-center">
                    DC DISPOSITION
                </td>
                <td colspan="6" class="border-2 border-black px-2 py-2">
                    <label>
                        <input type="checkbox"
                            <?= $isForEncoding ? 'checked' : '' ?>
                            disabled>
                        FOR ENCODING
                    </label><br>

                    <label>
                        <input type="checkbox"
                            <?= $isOnHold ? 'checked' : '' ?>
                            disabled>
                        ON HOLD
                    </label>
                </td>
                <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($adminSignatureExists): ?>
                        <img src="../uploads/signatures/<?= htmlspecialchars($admin['signature_file']) ?>" alt="Admin Signature" class="h-10 mx-auto">
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet processed</span>
                    <?php endif; ?>
                </td>
                <td colspan="3" class="border-2 border-black text-center px-2 py-3">
                    <?php if ($adminSignatureExists && $admin['date_signed']): ?>
                        <?= date('M d, Y', strtotime($admin['date_signed'])) ?>
                    <?php else: ?>
                        <span class="text-[8px] text-gray-400 italic">Not yet processed</span>
                    <?php endif; ?>
                </td>
            </tr>

            <tr>
                <td colspan="12" class="border-2 border-black px-2 py-2 align-top" style="min-height: 40px;">
                    <strong class="text-[10px]">Reason for On Hold:</strong>
                    <?php if ($isOnHold && !empty($dorf['qc_reason'])): ?>
                        <div class="text-[10px] mt-1">
                            <?= nl2br(htmlspecialchars($dorf['qc_reason'])) ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>

        </table>

        <!-- Footer -->
        <div class="text-right text-[10px] text-gray-600 mt-2">
            USM-SYS-F01-Rev.2.2022.10.14
        </div>
    </div>

    <!-- Font Awesome for icons -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
</body>

</html>