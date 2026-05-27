<?php
session_start();
require_once '../db_connect.php';
$users_id = $_SESSION['users_id'];
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    header('Location: ../index.php');
    exit();
}

$limit = 4; // rows per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max($page, 1);
$offset = ($page - 1) * $limit;

$countSql = "
SELECT COUNT(DISTINCT d.dorf_id) AS total
FROM dorf d
LEFT JOIN history h
    ON h.history_id = (
        SELECT h2.history_id
        FROM history h2
        WHERE h2.dorf_id = d.dorf_id
        ORDER BY h2.history_id DESC
        LIMIT 1
    )
WHERE
    COALESCE(h.current_status, d.status) NOT IN ('Rejected','Approved')
    OR h.current_status = 'Resubmit / Sent to Admin'
";

$countResult = $conn->query($countSql);
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = max(1, ceil($totalRows / $limit));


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

    COALESCE(h.current_status, d.status) AS display_status,

    o.originator_name
FROM dorf d

LEFT JOIN history h
    ON h.history_id = (
        SELECT h2.history_id
        FROM history h2
        WHERE h2.dorf_id = d.dorf_id
        ORDER BY h2.history_id DESC
        LIMIT 1
    )

INNER JOIN originator o
    ON o.originator_id = (
        SELECT MIN(originator_id)
        FROM originator
        WHERE dorf_id = d.dorf_id
    )

WHERE
    COALESCE(h.current_status, d.status) NOT IN ('Rejected','Approved','Completed', 'On-Hold')
    OR h.current_status = 'Resubmit / Sent to Admin'

ORDER BY d.date_submitted DESC
LIMIT ? OFFSET  ?";



$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();

$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dorf Received - ISO Documents Enrollment System</title>
    <link rel="icon" type="image/png" href="../USM_Logo.png">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Main JS -->
    <script src="../assets/main.js"></script>

    <!-- Style Css -->
    <link rel="stylesheet" href="../assets/style.css">

    <!-- Preline JS -->
    <script src="../assets/preline.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</head>
<style>
    /* Smooth transition for signature section */
    .signature-section {
        transition: all 0.3s ease-out;
        overflow: hidden;
    }
</style>

<body>
    <?php include 'sidebar.php'; ?>


    <!-- Header Section -->

    <div class="mb-8 pb-4 border-b border-gray-300">
        <h2 class="text-2xl font-bold text-gray-800">Received Dorf</h2>
    </div>

    <div class="xl:col-span-20 col-span-12">
        <div class="box custom-box">
            <div class="box-header !pb-3 flex justify-between">
                <!-- Search Input -->
                <div class="flex-1 xl:col-span-10">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <i class="fa-solid fa-search text-gray-400"></i>
                        </div>
                        <input
                            type="text"
                            id="searchInput"
                            placeholder="Search by title, control no., originator..."
                            class="w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition-all duration-300 hover:border-gray-300" />
                    </div>
                </div>

                <!-- Document Type Select -->
                <div class="relative">
                    <select id="dorfTypeFilter" class="appearance-none w-full sm:w-48 px-4 py-3 pr-17 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition-all duration-300 hover:border-gray-300 bg-white cursor-pointer">
                        <option value="">All Dorf Type</option>
                        <option value="Form Sheet">Form Sheet</option>
                        <option value="Procedure">Procedure</option>
                        <option value="Work Instruction">Work Instruction</option>
                    </select>
                    <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none">
                        <i class="fa-solid fa-chevron-down text-gray-400"></i>
                    </div>
                </div>
            </div>
            <div class="box-body !p-0">
                <div class="table-responsive">
                    <table class="table whitespace-nowrap table-bordered table-bordered-primary border-primary/10 min-w-full  [&_th]:text-center [&_td]:text-center">
                        <thead class="bg-success/50">
                            <tr class="border-b border-primary/10">
                                <th scope="col" class="text-start">Document Title</th>
                                <th scope="col" class="text-start">Control No.</th>
                                <th scope="col" class="text-start">Document type</th>
                                <th scope="col" class="text-start">Reason</th>
                                <th scope="col" class="text-start">Originator</th>
                                <th scope="col" class="text-start">Date Submitted</th>
                                <th scope="col" class="text-start">Current Status</th>
                                <th scope="col" class="text-start">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($rows)): ?>
                                <?php foreach ($rows as $row): ?>
                                    <tr class="border-b border-primary/10">
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['dorf_title']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['control_no']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['dorf_type']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['reason']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['originator_name']) ?></td>
                                        <td class="text-start">
                                            <?= date('M d, Y', strtotime($row['date_submitted'])) ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php
                                            $status = htmlspecialchars($row['display_status']);
                                            $badgeClass = 'bg-outline-info'; // default

                                            // Determine badge color based on status
                                            if (in_array($status, ['Sent to Admin', 'Sent to DCMR', 'Sent to CMR'])) {
                                                $badgeClass = 'bg-outline-primary'; // Blue
                                            } elseif ($status === 'Completed') {
                                                $badgeClass = 'bg-outline-success'; // Green
                                            } elseif ($status === 'Approved') {
                                                $badgeClass = 'bg-outline-warning'; // Yellow
                                            } elseif ($status === 'Rejected') {
                                                $badgeClass = 'bg-outline-danger'; // Red
                                            } elseif ($status === 'Submitted') {
                                                $badgeClass = 'bg-outline-secondary'; // Gray
                                            } elseif ($status === 'On-Hold') {
                                                $badgeClass = 'bg-outline-warning'; // Yellow/Orange
                                            }
                                            ?>
                                            <span class="badge <?= $badgeClass ?>">
                                                <?= $status ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="ti-btn-group !me-2">
                                                <div class="hs-dropdown ti-dropdown">
                                                    <button class="ti-btn ti-btn-outline-primary !border-primary ti-dropdown-toggle"
                                                        type="button" id="dropdownMenuButton1" data-bs-toggle="dropdown"
                                                        aria-expanded="false">
                                                        Action<i class="fa-solid fa-chevron-down text-gray-400 text-sm"></i>
                                                    </button>
                                                    <ul class="hs-dropdown-menu ti-dropdown-menu hidden"
                                                        aria-labelledby="dropdownMenuButton1">
                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-blue-700 hover:bg-blue-200"
                                                                href="view_document.php?id=<?= $row['dorf_id'] ?>" target="_blank">
                                                                <i class="fa-solid fa-file-lines"></i>
                                                                View Document
                                                            </a>
                                                        </li>

                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-gray-700 hover:bg-gray-200"
                                                                href="print_dorf.php?id=<?= $row['dorf_id'] ?>" target="_blank">
                                                                <i class="fa-solid fa-print"></i>
                                                                Print DORF
                                                            </a>
                                                        </li>

                                                        <?php if ($row['display_status'] !== 'Sent to DCMR' && $row['display_status'] !== 'Sent to CMR' && $row['display_status'] !== 'On-Hold' && $row['display_status'] !== 'Approved'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-green-700 hover:bg-green-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openApproveModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>', '<?= addslashes(htmlspecialchars($row['display_status'])) ?>'); return false;">
                                                                    <i class="fa-solid fa-circle-check"></i>
                                                                    Approve & Send
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>

                                                        <?php if ($row['display_status'] !== 'Sent to DCMR' && $row['display_status'] !== 'Sent to CMR' && $row['display_status'] !== 'Approved' && $row['display_status'] !== 'On-Hold'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-red-700 hover:bg-red-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openRejectModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>'); return false;">
                                                                    <i class="fa-solid fa-circle-xmark"></i>
                                                                    Reject Document
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>

                                                        <?php if ($row['display_status'] !== 'Sent to DCMR' && $row['display_status'] !== 'Sent to CMR' && $row['display_status'] !== 'On-Hold' && $row['display_status'] !== 'Approved'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-yellow-800 hover:bg-yellow-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openOnHoldModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>'); return false;">
                                                                    <i class="fa-solid fa-pause-circle"></i>
                                                                    Put On-Hold
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>

                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-slate-700 hover:bg-slate-200"
                                                                href="history.php?id=<?= $row['dorf_id'] ?>">
                                                                <i class="fa-solid fa-clock-rotate-left"></i>
                                                                View History
                                                            </a>
                                                        </li>

                                                    </ul>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-6 text-gray-500">
                                        No records found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <nav class="flex justify-end items-center gap-x-2 mt-6 pb-4 pr-4">

                <!-- Previous -->
                <a href="?page=<?= max(1, $page - 1) ?>"
                    class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border
       <?= $page <= 1 ? 'opacity-50 pointer-events-none' : 'hover:bg-green-100 hover:text-green-700' ?>">
                    <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                    <span class="hidden sm:block">Previous</span>
                </a>

                <!-- Current Page -->
                <span
                    class="min-h-[38px] min-w-[38px] flex items-center justify-center border border-green-600 bg-green-600 text-white rounded-md font-semibold">
                    <?= $page ?>
                </span>

                <span class="text-gray-500 text-sm">of <?= $totalPages ?></span>

                <!-- Next -->
                <a href="?page=<?= min($totalPages, $page + 1) ?>"
                    class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border
       <?= $page >= $totalPages ? 'opacity-50 pointer-events-none' : 'hover:bg-green-100 hover:text-green-700' ?>">
                    <span class="hidden sm:block">Next</span>
                    <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2">
                        <path d="m9 18 6-6-6-6" />
                    </svg>
                </a>
            </nav>


            <!-- Approve Document Modal -->
            <div id="approveModal" class="hidden fixed inset-0 z-[9999] overflow-y-auto modal-backdrop" style="background-color: rgba(0, 0, 0, 0.5);">
                <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                    <!-- Modal panel -->
                    <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full modal-content-animate">
                        <!-- Modal Header -->
                        <div class="bg-white px-6 pt-6 pb-4">
                            <!-- Success Icon -->
                            <div class="flex justify-center mb-4">
                                <div class="w-20 h-20 rounded-full border-4 border-green-400 flex items-center justify-center">
                                    <svg class="w-12 h-12 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                                    </svg>
                                </div>
                            </div>

                            <!-- Title -->
                            <div class="text-center mb-2">
                                <h3 class="text-2xl font-bold text-gray-900">Approve Document</h3>
                            </div>

                            <!-- Document Type -->
                            <div class="text-center mb-3">
                                <span id="modalDocType" class="text-lg font-semibold text-gray-700">Practice</span>
                            </div>

                            <!-- Confirmation Text -->
                            <div class="text-center mb-4">
                                <p class="text-gray-600">Are you sure you want to approve this document?</p>
                            </div>
                        </div>

                        <!-- Modal Body -->
                        <form id="approveForm" onsubmit="handleApproveSubmit(event)">
                            <input type="hidden" id="dorfIdInput" name="dorf_id">

                            <div class="px-6 pb-6">
                                <!-- Send Document Section -->
                                <div class="border-l-4 border-green-500 pl-4 mb-6">
                                    <div class="flex items-center gap-2 mb-4">
                                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                                        </svg>
                                        <span class="text-green-700 font-semibold">Send this document to:</span>
                                    </div>

                                    <!-- Radio Options -->
                                    <div class="grid grid-cols-3 gap-4 mb-4">
                                        <!-- Originator Option -->
                                        <label class="cursor-pointer">
                                            <input type="radio" name="send_to" value="originator" class="peer sr-only" checked onchange="toggleSignatureSection()">
                                            <div class="border-2 border-gray-200 rounded-lg p-4 text-center transition-all duration-200
                    hover:shadow-lg hover:-translate-y-1
                    peer-checked:bg-sky-50 peer-checked:border-sky-500 peer-checked:ring-2 peer-checked:ring-sky-500 peer-checked:ring-opacity-50">
                                                <div class="flex justify-center mb-2">
                                                    <svg class="w-8 h-8 text-blue-500" fill="currentColor" viewBox="0 0 20 20">
                                                        <path d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"></path>
                                                    </svg>
                                                </div>
                                                <div class="font-semibold text-gray-800">Originator</div>
                                                <div class="text-xs text-gray-500 mt-1">No corrections needed, send back to originator</div>
                                            </div>
                                        </label>

                                        <!-- DCMR Option -->
                                        <label class="cursor-pointer">
                                            <input type="radio" name="send_to" value="dcmr" class="peer sr-only" onchange="toggleSignatureSection()">
                                            <div class="border-2 border-gray-200 rounded-lg p-4 text-center transition-all duration-200
                    hover:shadow-lg hover:-translate-y-1
                    peer-checked:bg-sky-50 peer-checked:border-sky-500 peer-checked:ring-2 peer-checked:ring-sky-500 peer-checked:ring-opacity-50">
                                                <div class="flex justify-center mb-2">
                                                    <svg class="w-8 h-8 text-gray-600" fill="currentColor" viewBox="0 0 20 20">
                                                        <path d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"></path>
                                                    </svg>
                                                </div>
                                                <div class="font-semibold text-gray-800">DCMR</div>
                                                <div class="text-xs text-gray-500 mt-1">Send to DCMR for review</div>
                                            </div>
                                        </label>

                                        <!-- CMR Option -->
                                        <label class="cursor-pointer">
                                            <input type="radio" name="send_to" value="cmr" class="peer sr-only" onchange="toggleSignatureSection()">
                                            <div class="border-2 border-gray-200 rounded-lg p-4 text-center transition-all duration-200
                    hover:shadow-lg hover:-translate-y-1
                    peer-checked:bg-sky-50 peer-checked:border-sky-500 peer-checked:ring-2 peer-checked:ring-sky-500 peer-checked:ring-opacity-50">
                                                <div class="flex justify-center mb-2">
                                                    <svg class="w-8 h-8 text-gray-600" fill="currentColor" viewBox="0 0 20 20">
                                                        <path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"></path>
                                                    </svg>
                                                </div>
                                                <div class="font-semibold text-gray-800">CMR</div>
                                                <div class="text-xs text-gray-500 mt-1">Send to CMR for approval</div>
                                            </div>
                                        </label>
                                    </div>

                                    <!-- Notification Info -->
                                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-blue-500 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                                        </svg>
                                        <span class="text-sm text-blue-700">Notification will be sent to the recipient</span>
                                    </div>
                                </div>

                                <!-- Signature Upload Section -->
                                <div id="signatureSection" class="signature-section border-l-4 border-orange-500 pl-4 mb-6 max-h-[500px] opacity-100">
                                    <div class="flex items-center gap-2 mb-3">
                                        <svg class="w-5 h-5 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path>
                                        </svg>
                                        <span class="text-orange-700 font-semibold">Attach Signature (Required when sending to Originator)</span>
                                    </div>

                                    <div class="mb-3">
                                        <label class="block text-sm text-gray-600 mb-2">Signature File (JPG, PNG, GIF - max 2MB)</label>
                                        <input type="file" name="signature" id="signatureFile" accept=".jpg,.jpeg,.png,.gif" class="w-full px-4 py-2 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent">
                                    </div>

                                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 flex items-start gap-2">
                                        <svg class="w-5 h-5 text-amber-600 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                                        </svg>
                                        <span class="text-sm text-amber-700">Your signature will be attached to the DORF form when printed.</span>
                                    </div>
                                </div>

                                <!-- Remarks Section -->
                                <div class="mb-6">
                                    <label class="block text-gray-700 font-semibold mb-2">Remarks (Optional):</label>
                                    <textarea name="remarks" id="remarksInput" rows="4" placeholder="Enter remarks..." class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent resize-none"></textarea>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex gap-3 justify-center">
                                    <button type="submit" class="px-8 py-3 bg-green-600 text-white font-semibold rounded-lg hover:bg-green-700 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Approve & Send
                                    </button>
                                    <button type="button" onclick="event.stopPropagation(); closeApproveModal(); return false;" class="px-8 py-3 bg-gray-400 text-white font-semibold rounded-lg hover:bg-gray-500 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </form>


                    </div>

                </div>
            </div>


            <!-- Put On-Hold Modal -->
            <div id="onHoldModal" class="hidden fixed inset-0 z-[9999] overflow-y-auto modal-backdrop" style="background-color: rgba(0, 0, 0, 0.5);">
                <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                    <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                        <!-- Modal Header -->
                        <div class="bg-white px-6 pt-6 pb-4">
                            <div class="flex justify-center mb-4">
                                <div class="w-20 h-20 rounded-full border-4 border-yellow-400 flex items-center justify-center">
                                    <svg class="w-12 h-12 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                            </div>

                            <div class="text-center mb-2">
                                <h3 class="text-2xl font-bold text-gray-900">Put Document On-Hold</h3>
                            </div>

                            <div class="text-center mb-3">
                                <span id="onHoldDocTitle" class="text-lg font-semibold text-gray-700"></span>
                            </div>

                            <div class="text-center mb-4">
                                <p class="text-gray-600">This will temporarily suspend the document processing.</p>
                            </div>
                        </div>

                        <!-- Modal Body -->
                        <form id="onHoldForm" onsubmit="handleOnHoldSubmit(event)">
                            <input type="hidden" id="onHoldDorfId" name="dorf_id">

                            <div class="px-6 pb-6">
                                <!-- Remarks Section -->
                                <div class="mb-6">
                                    <label class="block text-gray-700 font-semibold mb-2">
                                        Reason for holding (Required):
                                        <span class="text-red-500">*</span>
                                    </label>
                                    <textarea
                                        name="remarks"
                                        id="onHoldRemarks"
                                        rows="4"
                                        placeholder="Please specify the reason for putting this document on hold..."
                                        required
                                        class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:border-transparent resize-none"></textarea>
                                </div>

                                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 flex items-start gap-2 mb-6">
                                    <svg class="w-5 h-5 text-yellow-600 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path>
                                    </svg>
                                    <span class="text-sm text-yellow-700">Document status will change to "On-Hold" and processing will be paused.</span>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex gap-3 justify-center">
                                    <button type="submit" class="px-8 py-3 bg-yellow-600 text-white font-semibold rounded-lg hover:bg-yellow-700 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Confirm Hold
                                    </button>
                                    <button type="button" onclick="event.stopPropagation(); closeOnHoldModal(); return false;" class="px-8 py-3 bg-gray-400 text-white font-semibold rounded-lg hover:bg-gray-500 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>


            <!-- Reject Document Modal -->
            <div id="rejectModal" class="hidden fixed inset-0 z-[9999] overflow-y-auto modal-backdrop" style="background-color: rgba(0, 0, 0, 0.5);">
                <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
                    <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                        <!-- Modal Header -->
                        <div class="bg-white px-6 pt-6 pb-4">
                            <div class="flex justify-center mb-4">
                                <div class="w-20 h-20 rounded-full border-4 border-red-400 flex items-center justify-center">
                                    <svg class="w-12 h-12 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                            </div>

                            <div class="text-center mb-2">
                                <h3 class="text-2xl font-bold text-gray-900">Reject Document</h3>
                            </div>

                            <div class="text-center mb-3">
                                <span id="rejectDocTitle" class="text-lg font-semibold text-gray-700"></span>
                            </div>

                            <div class="text-center mb-4">
                                <p class="text-gray-600">This action will reject the document and send it back to the originator.</p>
                            </div>
                        </div>

                        <!-- Modal Body -->
                        <form id="rejectForm" onsubmit="handleRejectSubmit(event)">
                            <input type="hidden" id="rejectDorfId" name="dorf_id">

                            <div class="px-6 pb-6">
                                <!-- Remarks Section -->
                                <div class="mb-6">
                                    <label class="block text-gray-700 font-semibold mb-2">
                                        Reason for rejection (Required):
                                        <span class="text-red-500">*</span>
                                    </label>
                                    <textarea
                                        name="remarks"
                                        id="rejectRemarks"
                                        rows="4"
                                        placeholder="Please specify the reason for rejecting this document..."
                                        required
                                        class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500 focus:border-transparent resize-none"></textarea>
                                </div>

                                <div class="bg-red-50 border border-red-200 rounded-lg p-3 flex items-start gap-2 mb-6">
                                    <svg class="w-5 h-5 text-red-600 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                                    </svg>
                                    <span class="text-sm text-red-700">Document status will change to "Rejected" and the originator will be notified.</span>
                                </div>

                                <!-- Action Buttons -->
                                <div class="flex gap-3 justify-center">
                                    <button type="submit" class="px-8 py-3 bg-red-600 text-white font-semibold rounded-lg hover:bg-red-700 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Confirm Rejection
                                    </button>
                                    <button type="button" onclick="event.stopPropagation(); closeRejectModal(); return false;" class="px-8 py-3 bg-gray-400 text-white font-semibold rounded-lg hover:bg-gray-500 transition-colors duration-200 shadow-md hover:shadow-lg">
                                        Cancel
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <?php include 'footer.php'; ?>
</body>
<script>
    // Search and Filter Functionality
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchInput');
        const dorfTypeFilter = document.getElementById('dorfTypeFilter');
        const tableBody = document.querySelector('tbody');
        const allRows = Array.from(tableBody.querySelectorAll('tr')).filter(row => !row.querySelector('td[colspan]'));

        function performSearch() {
            const searchTerm = searchInput.value.toLowerCase().trim();
            const selectedType = dorfTypeFilter.value.toUpperCase(); // Convert to uppercase to match database values

            let visibleCount = 0;

            allRows.forEach(row => {
                const title = row.cells[0].textContent.toLowerCase();
                const controlNo = row.cells[1].textContent.toLowerCase();
                const dorfType = row.cells[2].textContent.toUpperCase(); // Convert to uppercase
                const reason = row.cells[3].textContent.toLowerCase();
                const originator = row.cells[4].textContent.toLowerCase();

                // Check if row matches search term
                const matchesSearch = searchTerm === '' ||
                    title.includes(searchTerm) ||
                    controlNo.includes(searchTerm) ||
                    reason.includes(searchTerm) ||
                    originator.includes(searchTerm);

                // Check if row matches type filter
                const matchesType = selectedType === '' || dorfType === selectedType;

                // Show/hide row based on both conditions
                if (matchesSearch && matchesType) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            // Update "No records found" message
            updateNoRecordsMessage(visibleCount);
        }

        function updateNoRecordsMessage(visibleCount) {
            // Remove existing "no records" row if it exists
            const existingNoRecords = tableBody.querySelector('.no-records-row');
            if (existingNoRecords) {
                existingNoRecords.remove();
            }

            // Add "no records" message if no rows are visible
            if (visibleCount === 0) {
                const noRecordsRow = document.createElement('tr');
                noRecordsRow.className = 'no-records-row';
                noRecordsRow.innerHTML = `
                <td colspan="8" class="text-center py-6 text-gray-500">
                    No records found matching your search criteria
                </td>
            `;
                tableBody.appendChild(noRecordsRow);
            }
        }

        // Event listener for filter dropdown
        dorfTypeFilter.addEventListener('change', performSearch);

        // Real-time search as user types (debounced)
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(performSearch, 300);
        });

        // Also search on Enter key
        searchInput.addEventListener('keyup', function(e) {
            if (e.key === 'Enter') {
                performSearch();
            }
        });
    });

    // ===== REJECT DOCUMENT FUNCTIONS =====

    // Open Reject Modal
    function openRejectModal(dorfId, docTitle) {
        console.log('Opening reject modal for:', dorfId, docTitle);

        const modal = document.getElementById('rejectModal');
        if (!modal) {
            console.error('Reject modal not found!');
            return;
        }

        modal.classList.remove('hidden');

        setTimeout(() => {
            modal.style.display = 'block';
        }, 10);

        document.getElementById('rejectDorfId').value = dorfId;
        document.getElementById('rejectDocTitle').textContent = docTitle;
        document.body.style.overflow = 'hidden';
    }

    // Close Reject Modal
    function closeRejectModal() {
        const modal = document.getElementById('rejectModal');
        modal.classList.add('hidden');
        modal.style.display = 'none';

        document.getElementById('rejectForm').reset();
        document.body.style.overflow = 'auto';

        return false;
    }

    // Handle Reject form submission
    function handleRejectSubmit(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const remarks = formData.get('remarks');

        if (!remarks || remarks.trim() === '') {
            Swal.fire({
                title: 'Remarks Required',
                text: 'Please provide a reason for rejecting the document.',
                icon: 'warning',
                confirmButtonColor: '#dc2626'
            });
            return;
        }

        // Close the modal first
        closeRejectModal();

        // Show processing
        Swal.fire({
            title: 'Processing...',
            text: 'Please wait while we process your request',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        fetch('reject_document.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Document Rejected!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#dc2626'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message,
                        icon: 'error',
                        confirmButtonColor: '#dc2626'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while processing your request. Please try again.',
                    icon: 'error',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Close reject modal when clicking outside
    document.addEventListener('DOMContentLoaded', function() {
        const rejectModal = document.getElementById('rejectModal');
        if (rejectModal) {
            rejectModal.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeRejectModal();
                }
            });
        }
    });



    // Open On-Hold Modal
    function openOnHoldModal(dorfId, docTitle) {
        console.log('Opening on-hold modal for:', dorfId, docTitle);

        const modal = document.getElementById('onHoldModal');
        if (!modal) {
            console.error('On-Hold modal not found!');
            return;
        }

        modal.classList.remove('hidden');

        setTimeout(() => {
            modal.style.display = 'block';
        }, 10);

        document.getElementById('onHoldDorfId').value = dorfId;
        document.getElementById('onHoldDocTitle').textContent = docTitle;
        document.body.style.overflow = 'hidden';
    }

    // Close On-Hold Modal
    function closeOnHoldModal() {
        const modal = document.getElementById('onHoldModal');
        modal.classList.add('hidden');
        modal.style.display = 'none';

        document.getElementById('onHoldForm').reset();
        document.body.style.overflow = 'auto';

        return false;
    }

    // Handle On-Hold form submission
    function handleOnHoldSubmit(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const remarks = formData.get('remarks');

        if (!remarks || remarks.trim() === '') {
            Swal.fire({
                title: 'Remarks Required',
                text: 'Please provide a reason for putting the document on hold.',
                icon: 'warning',
                confirmButtonColor: '#ca8a04'
            });
            return;
        }

        // Close the modal first
        closeOnHoldModal();

        // Show processing
        Swal.fire({
            title: 'Processing...',
            text: 'Please wait while we process your request',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        fetch('put_on_hold.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Success!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#ca8a04'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message,
                        icon: 'error',
                        confirmButtonColor: '#dc2626'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while processing your request. Please try again.',
                    icon: 'error',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Close on-hold modal when clicking outside
    document.addEventListener('DOMContentLoaded', function() {
        const onHoldModal = document.getElementById('onHoldModal');
        if (onHoldModal) {
            onHoldModal.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeOnHoldModal();
                }
            });
        }
    });
    // Toggle dropdown visibility
    function toggleDropdown(id) {
        // Close all other dropdowns first
        const allDropdowns = document.querySelectorAll('[id^="dropdown-"]');
        allDropdowns.forEach(dropdown => {
            if (dropdown.id !== `dropdown-${id}`) {
                dropdown.classList.add('hidden');
            }
        });

        // Toggle the clicked dropdown
        const dropdown = document.getElementById(`dropdown-${id}`);
        const button = dropdown.previousElementSibling; // Get the button element

        if (dropdown.classList.contains('hidden')) {
            // Check if there's enough space below
            const buttonRect = button.getBoundingClientRect();
            const dropdownMaxHeight = 320; // max-h-80 = 320px
            const spaceBelow = window.innerHeight - buttonRect.bottom;

            // Remove existing positioning classes
            dropdown.classList.remove('top-full', 'bottom-full', 'mt-2', 'mb-2');

            if (spaceBelow < dropdownMaxHeight) {
                // Not enough space below, open upward
                dropdown.classList.add('bottom-full', 'mb-2');
            } else {
                // Enough space below, open downward
                dropdown.classList.add('top-full', 'mt-2');
            }

            dropdown.classList.remove('hidden');
        } else {
            dropdown.classList.add('hidden');
        }
    }

    // Toggle signature section based on recipient selection
    function toggleSignatureSection() {
        const sendTo = document.querySelector('input[name="send_to"]:checked').value;
        const signatureSection = document.getElementById('signatureSection');
        const signatureFile = document.getElementById('signatureFile');

        if (sendTo === 'originator') {
            // Show signature section with smooth animation
            signatureSection.classList.remove('max-h-0', 'opacity-0', 'mb-0');
            signatureSection.classList.add('max-h-[500px]', 'opacity-100', 'mb-6');
            signatureFile.required = true;
        } else {
            // Hide signature section with smooth animation
            signatureSection.classList.remove('max-h-[500px]', 'opacity-100', 'mb-6');
            signatureSection.classList.add('max-h-0', 'opacity-0', 'mb-0');
            signatureFile.required = false;
            signatureFile.value = ''; // Clear file input
        }
    }


    // Close dropdowns when clicking outside
    document.addEventListener('click', function(event) {
        // Check if the click is outside any action button or dropdown
        const isClickInsideButton = event.target.closest('.action-button');
        const isClickInsideDropdown = event.target.closest('[id^="dropdown-"]');

        if (!isClickInsideButton && !isClickInsideDropdown) {
            const dropdowns = document.querySelectorAll('[id^="dropdown-"]');
            dropdowns.forEach(dropdown => {
                dropdown.classList.add('hidden');
            });
        }
    });

    // Close dropdowns on scroll
    window.addEventListener('scroll', function() {
        const dropdowns = document.querySelectorAll('[id^="dropdown-"]');
        dropdowns.forEach(dropdown => {
            dropdown.classList.add('hidden');
        });
    });

    // Close dropdowns on window resize
    window.addEventListener('resize', function() {
        const dropdowns = document.querySelectorAll('[id^="dropdown-"]');
        dropdowns.forEach(dropdown => {
            dropdown.classList.add('hidden');
        });
    });

    // Open Approve Modal
    function openApproveModal(dorfId, docTitle, currentStatus) {
        console.log('Opening modal for:', dorfId, docTitle, currentStatus); // Debug log

        const modal = document.getElementById('approveModal');
        if (!modal) {
            console.error('Modal not found!');
            return;
        }

        modal.classList.remove('hidden');

        // Force display
        setTimeout(() => {
            modal.style.display = 'block';
        }, 10);

        // Set hidden input
        document.getElementById('dorfIdInput').value = dorfId;

        // Set document title
        document.getElementById('modalDocType').textContent = docTitle;

        // Lock background scroll
        document.body.style.overflow = 'hidden';

        // Default selection: Originator
        const originatorRadio = document.querySelector(
            'input[name="send_to"][value="originator"]'
        );
        originatorRadio.checked = true;

        // Ensure signature section state is correct
        toggleSignatureSection();
    }



    // Close Approve Modal
    function closeApproveModal() {
        const modal = document.getElementById('approveModal');
        modal.classList.add('hidden');
        modal.style.display = 'none';

        document.getElementById('approveForm').reset();
        document.body.style.overflow = 'auto';

        // Reset signature section
        toggleSignatureSection();

        return false;
    }

    // Handle form submission
    function handleApproveSubmit(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const sendTo = formData.get('send_to');
        const signature = formData.get('signature');

        // Validate signature if sending to originator
        if (sendTo === 'originator' && (!signature || signature.size === 0)) {
            Swal.fire({
                title: 'Signature Required',
                text: 'Please attach a signature file when sending to originator.',
                icon: 'warning',
                confirmButtonColor: '#16a34a'
            });
            return;
        }

        // Close the modal first
        closeApproveModal();

        // Show processing with SweetAlert
        Swal.fire({
            title: 'Processing...',
            text: 'Please wait while we process your request',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        // Submit form via AJAX
        fetch('approve_document.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Success!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#16a34a'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        title: 'Error!',
                        text: data.message,
                        icon: 'error',
                        confirmButtonColor: '#dc2626'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    title: 'Error!',
                    text: 'An error occurred while processing your request. Please try again.',
                    icon: 'error',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Close modal when clicking outside
    document.getElementById('approveModal').addEventListener('click', function(event) {
        if (event.target === this) {
            closeApproveModal();
        }
    });

    // Close modal on ESC key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeApproveModal();
        }
    });
</script>

</html>