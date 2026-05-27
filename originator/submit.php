<?php
session_start();
require_once '../db_connect.php';

$users_id = $_SESSION['users_id'];
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Originator') {
    header('Location: ../index.php');
    exit();
}

// Pagination setup
$limit = 4; // rows per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max($page, 1);
$offset = ($page - 1) * $limit;

// Count total rows for this user and status
$countSql = "
SELECT COUNT(*) AS total
FROM dorf d
INNER JOIN originator o
    ON o.originator_id = (
        SELECT MIN(originator_id)
        FROM originator
        WHERE dorf_id = d.dorf_id
    )
WHERE o.users_id = ?
  AND d.status = 'Submitted'
";
$countStmt = $conn->prepare($countSql);
$countStmt->bind_param("i", $users_id);
$countStmt->execute();
$totalRows = $countStmt->get_result()->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $limit);

// Fetch paginated data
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
    h.current_status as status,
    o.originator_name
FROM dorf d
INNER JOIN originator o
    ON o.originator_id = (
        SELECT MIN(originator_id)
        FROM originator
        WHERE dorf_id = d.dorf_id
    )
        LEFT JOIN history h
    ON h.history_id = (
        SELECT MAX(history_id)
        FROM history
        WHERE dorf_id = d.dorf_id
    )
WHERE o.users_id = ?
  AND d.status IN ('Submitted', 'Resubmit', 'Completed', 'Approved', 'Document Updated')
ORDER BY d.date_submitted DESC
LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iii", $users_id, $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dorf Submit - ISO Documents Enrollment System</title>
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

<body>
    <?php include 'sidebar.php'; ?>


    <!-- Header Section -->

    <div class="mb-8 pb-4 border-b border-gray-300">
        <h2 class="text-2xl font-bold text-gray-800">Submitted Dorf</h2>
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
                <div class="table-responsive max-h-[500px] overflow-y-auto">
                    <table class="table whitespace-nowrap table-bordered table-bordered-primary border-primary/10 min-w-full  [&_th]:text-center [&_td]:text-center">
                        <thead class="bg-success/50 sticky top-0 z-10">
                            <tr class="border-b border-primary/10">
                                <th scope="col" class="text-start">Document Title</th>
                                <th scope="col" class="text-start">Control No.</th>
                                <th scope="col" class="text-start">Document type</th>
                                <th scope="col" class="text-start">Reason</th>
                                <th scope="col" class="text-start">Originator</th>
                                <th scope="col" class="text-start">Date Submitted</th>
                                <th scope="col" class="text-start">Status</th>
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
                                            $status = htmlspecialchars($row['status']);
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
                                                        <?php if ($row['status'] !== 'Rejected' && $row['status'] !== 'Completed' && $row['status'] !== 'Completed'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-blue-700 hover:bg-blue-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openEditDorfModal(
                                                                <?= $row['dorf_id'] ?>, 
                                                                '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>', 
                                                                '<?= addslashes(htmlspecialchars($row['control_no'])) ?>', 
                                                                '<?= addslashes(htmlspecialchars($row['revision_no'])) ?>', 
                                                                '<?= addslashes(htmlspecialchars($row['dorf_type'])) ?>', 
                                                                '<?= addslashes(htmlspecialchars($row['reason'])) ?>'
                                                            ); return false;">
                                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                                    Edit
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>
                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-gray-700 hover:bg-gray-200"
                                                                href="print_dorf.php?id=<?= $row['dorf_id'] ?>" target="_blank">
                                                                <i class="fa-solid fa-print"></i>
                                                                Print DORF
                                                            </a>
                                                        </li>
                                                        <?php if ($row['status'] !== 'Rejected' && $row['status'] !== 'Completed' && $row['status'] !== 'Completed'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-purple-700 hover:bg-purple-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openUpdateDocumentModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>', '<?= addslashes(htmlspecialchars($row['file_name'])) ?>'); return false;">
                                                                    <i class="fa-solid fa-pen"></i>
                                                                    Update Document
                                                                </a>
                                                            </li>
                                                        <?php endif; ?>
                                                        <?php if ($row['status'] === 'Rejected'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-purple-700 hover:bg-purple-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="event.stopPropagation(); openResubmitModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>', '<?= addslashes(htmlspecialchars($row['file_name'])) ?>'); return false;">
                                                                    <i class="fa-solid fa-recycle"></i>
                                                                    Resubmit Document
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

            <!-- Pagination -->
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

        </div>

    </div>

    <!-- Resubmit Document Modal -->
    <div id="resubmitModal" class="hidden fixed inset-0 z-[9999] overflow-y-auto" style="background-color: rgba(0, 0, 0, 0.5);">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:block sm:p-0">
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
                <!-- Modal Header -->
                <div class="bg-white px-6 pt-6 pb-4">
                    <div class="flex justify-center mb-4">
                        <div class="w-20 h-20 rounded-full border-4 border-purple-400 flex items-center justify-center">
                            <svg class="w-12 h-12 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                            </svg>
                        </div>
                    </div>

                    <div class="text-center mb-2">
                        <h3 class="text-2xl font-bold text-gray-900">Resubmit Document</h3>
                    </div>

                    <div class="text-center mb-3">
                        <span id="resubmitDocTitle" class="text-lg font-semibold text-gray-700"></span>
                    </div>
                </div>

                <!-- Modal Body -->
                <form id="resubmitForm" onsubmit="handleResubmitSubmit(event)">
                    <input type="hidden" id="resubmitDorfId" name="dorf_id">

                    <div class="px-6 pb-6">
                        <!-- Current Document Info -->
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Current Document:
                            </label>
                            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 flex items-center gap-2">
                                <i class="fa-solid fa-file text-blue-600"></i>
                                <span id="resubmitCurrentFile" class="text-sm text-blue-700"></span>
                            </div>
                        </div>

                        <!-- New Document Upload -->
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                New Document File: <span class="text-red-500">*</span>
                            </label>
                            <input type="file" id="resubmitNewFile" name="new_document" accept=".xlsx,.xls,.docx"
                                class="w-full px-4 py-2 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent" required>
                            <p class="text-xs text-gray-500 mt-1">Accepted formats: Excel (XLSX, XLS) and Word (DOCX) - Max 10MB</p>
                        </div>

                        <!-- Reason for Resubmission -->
                        <div class="mb-6">
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Reason for Resubmission: <span class="text-red-500">*</span>
                            </label>
                            <textarea name="reason" id="resubmitReason" rows="4"
                                placeholder="Please explain the changes made and why you're resubmitting this document..."
                                required
                                class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent resize-none"></textarea>
                        </div>

                        <div class="bg-purple-50 border border-purple-200 rounded-lg p-3 flex items-start gap-2 mb-6">
                            <svg class="w-5 h-5 text-purple-600 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                            </svg>
                            <span class="text-sm text-purple-700">Your document will be reviewed again after resubmission.</span>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex gap-3 justify-center">
                            <button type="submit" class="px-8 py-3 bg-purple-600 text-white font-semibold rounded-lg hover:bg-purple-700 transition-colors duration-200 shadow-md hover:shadow-lg">
                                <i class="fa-solid fa-paper-plane mr-2"></i>
                                Resubmit Document
                            </button>
                            <button type="button" onclick="closeResubmitModal()" class="px-8 py-3 bg-gray-400 text-white font-semibold rounded-lg hover:bg-gray-500 transition-colors duration-200 shadow-md hover:shadow-lg">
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
    // Open Edit DORF Modal
    function openEditDorfModal(dorfId, title, controlNo, revisionNo, dorfType, reason) {
        // Determine if it's Origination or Revision based on revision_no
        // NULL or 0 = Origination, >0 = Revision
        const isOrigination = !revisionNo || revisionNo == 0 || revisionNo === null;
        const displayRevisionNo = (revisionNo && revisionNo > 0) ? revisionNo : '';

        Swal.fire({
            title: 'Edit Document Information',
            html: `
            <div class="text-left space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Document Title <span class="text-red-500">*</span></label>
                    <input type="text" id="edit_dorf_title" value="${title}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Enter document title">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Control No. <span class="text-red-500">*</span></label>
                    <input type="text" id="edit_control_no" value="${controlNo}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Enter control number">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Type <span class="text-red-500">*</span></label>
                    <div class="flex gap-6">
                        <label class="flex items-center cursor-pointer">
                            <input type="radio" name="edit_type" value="Origination" 
                                ${isOrigination ? 'checked' : ''}
                                onchange="toggleRevisionInput(false)"
                                class="w-4 h-4 text-blue-600 focus:ring-2 focus:ring-blue-500">
                            <span class="ml-2 text-gray-700">Origination</span>
                        </label>
                        <label class="flex items-center cursor-pointer">
                            <input type="radio" name="edit_type" value="Revision" 
                                ${!isOrigination ? 'checked' : ''}
                                onchange="toggleRevisionInput(true)"
                                class="w-4 h-4 text-blue-600 focus:ring-2 focus:ring-blue-500">
                            <span class="ml-2 text-gray-700">Revision</span>
                        </label>
                    </div>
                </div>
                
                <div id="revision_no_container" style="display: ${!isOrigination ? 'block' : 'none'}">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Revision No. <span class="text-red-500">*</span></label>
                    <input type="number" id="edit_revision_no" value="${displayRevisionNo}" min="1"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Enter revision number">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">DORF Type <span class="text-red-500">*</span></label>
                    <select id="edit_dorf_type"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Type</option>
                        <option value="FORM SHEET" ${dorfType === 'Form Sheet' || dorfType === 'FORM SHEET' ? 'selected' : ''}>Form Sheet</option>
                        <option value="PROCEDURE" ${dorfType === 'Procedure' || dorfType === 'PROCEDURE' ? 'selected' : ''}>Procedure</option>
                        <option value="WORK INSTRUCTION" ${dorfType === 'Work Instruction' || dorfType === 'WORK INSTRUCTION' ? 'selected' : ''}>Work Instruction</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Reason <span class="text-red-500">*</span></label>
                    <textarea id="edit_reason" rows="3"
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                        placeholder="Enter reason">${reason}</textarea>
                </div>
            </div>
        `,
            width: '600px',
            showCancelButton: true,
            confirmButtonText: 'Update',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#3b82f6',
            cancelButtonColor: '#6b7280',
            didOpen: () => {
                // Define the toggle function in the modal context
                window.toggleRevisionInput = function(show) {
                    const container = document.getElementById('revision_no_container');
                    const input = document.getElementById('edit_revision_no');
                    if (show) {
                        container.style.display = 'block';
                        input.required = true;
                    } else {
                        container.style.display = 'none';
                        input.required = false;
                        input.value = '';
                    }
                };
            },
            preConfirm: () => {
                const title = document.getElementById('edit_dorf_title').value.trim();
                const controlNo = document.getElementById('edit_control_no').value.trim();
                const selectedType = document.querySelector('input[name="edit_type"]:checked').value;
                const revisionNoInput = document.getElementById('edit_revision_no').value.trim();
                const dorfType = document.getElementById('edit_dorf_type').value;
                const reason = document.getElementById('edit_reason').value.trim();

                // Validation
                if (!title || !controlNo || !selectedType || !dorfType || !reason) {
                    Swal.showValidationMessage('Please fill in all required fields');
                    return false;
                }

                // Determine revision_no based on selection
                let finalRevisionNo;
                if (selectedType === 'Origination') {
                    finalRevisionNo = 0;
                } else {
                    if (!revisionNoInput) {
                        Swal.showValidationMessage('Please enter a revision number');
                        return false;
                    }
                    finalRevisionNo = parseInt(revisionNoInput);
                    if (isNaN(finalRevisionNo) || finalRevisionNo < 1) {
                        Swal.showValidationMessage('Revision number must be at least 1');
                        return false;
                    }
                }

                return {
                    dorf_id: dorfId,
                    dorf_title: title,
                    control_no: controlNo,
                    revision_no: finalRevisionNo,
                    dorf_type: dorfType,
                    reason: reason
                };
            },
            willClose: () => {
                // Clean up the global function
                delete window.toggleRevisionInput;
            }
        }).then((result) => {
            if (result.isConfirmed) {
                updateDorfData(result.value);
            }
        });
    }

    // Update DORF Data Function
    function updateDorfData(data) {
        const formData = new FormData();
        formData.append('dorf_id', data.dorf_id);
        formData.append('dorf_title', data.dorf_title);
        formData.append('control_no', data.control_no);
        formData.append('revision_no', data.revision_no);
        formData.append('dorf_type', data.dorf_type);
        formData.append('reason', data.reason);

        // Show processing
        Swal.fire({
            title: 'Updating...',
            text: 'Please wait while we update the document information',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        fetch('edit_dorf.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: data.message,
                        confirmButtonColor: '#16a34a'
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error!',
                        text: data.message,
                        confirmButtonColor: '#dc2626'
                    });
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while updating the document. Please try again.',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Open Resubmit Modal
    function openResubmitModal(dorfId, docTitle, currentFileName) {
        const modal = document.getElementById('resubmitModal');
        if (!modal) {
            console.error('Resubmit modal not found!');
            return;
        }

        modal.classList.remove('hidden');
        document.getElementById('resubmitDorfId').value = dorfId;
        document.getElementById('resubmitDocTitle').textContent = docTitle;
        document.getElementById('resubmitCurrentFile').textContent = currentFileName || 'No file attached';
        document.body.style.overflow = 'hidden';
    }

    // Close Resubmit Modal
    function closeResubmitModal() {
        const modal = document.getElementById('resubmitModal');
        modal.classList.add('hidden');
        document.getElementById('resubmitForm').reset();
        document.body.style.overflow = 'auto';
    }

    // Handle Resubmit form submission
    function handleResubmitSubmit(event) {
        event.preventDefault();

        const formData = new FormData(event.target);
        const fileInput = document.getElementById('resubmitNewFile');
        const reason = document.getElementById('resubmitReason').value;

        // Validate file
        if (!fileInput.files[0]) {
            Swal.fire({
                title: 'File Required',
                text: 'Please select a new document file to resubmit.',
                icon: 'warning',
                confirmButtonColor: '#7c3aed'
            });
            return;
        }

        // Check file size (10MB max)
        if (fileInput.files[0].size > 10 * 1024 * 1024) {
            Swal.fire({
                title: 'File Too Large',
                text: 'File size must not exceed 10MB',
                icon: 'warning',
                confirmButtonColor: '#7c3aed'
            });
            return;
        }

        // Validate reason
        if (!reason || reason.trim() === '') {
            Swal.fire({
                title: 'Reason Required',
                text: 'Please provide a reason for resubmitting the document.',
                icon: 'warning',
                confirmButtonColor: '#7c3aed'
            });
            return;
        }

        // Close the modal
        closeResubmitModal();

        // Show processing
        Swal.fire({
            title: 'Processing...',
            text: 'Please wait while we resubmit your document',
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
                Swal.showLoading();
            }
        });

        fetch('resubmit_document.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Document Resubmitted!',
                        text: data.message,
                        icon: 'success',
                        confirmButtonColor: '#7c3aed'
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
                    text: 'An error occurred while resubmitting your document. Please try again.',
                    icon: 'error',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Close resubmit modal when clicking outside
    document.addEventListener('DOMContentLoaded', function() {
        const resubmitModal = document.getElementById('resubmitModal');
        if (resubmitModal) {
            resubmitModal.addEventListener('click', function(event) {
                if (event.target === this) {
                    closeResubmitModal();
                }
            });
        }
    });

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

    // Update Document Modal
    function openUpdateDocumentModal(dorfId, docTitle, currentFileName) {
        Swal.fire({
            title: 'Update Document',
            html: `
            <div class="text-left">
                <p class="text-gray-700 mb-4">Document: <strong>${docTitle}</strong></p>
                
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Current Document:
                    </label>
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 flex items-center gap-2">
                        <i class="fa-solid fa-file text-blue-600"></i>
                        <span class="text-sm text-blue-700">${currentFileName || 'No file attached'}</span>
                    </div>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        New Document File: <span class="text-red-500">*</span>
                    </label>
                    <input type="file" id="newDocumentFile" accept=".xlsx,.xls,.docx" 
    class="w-full px-4 py-2 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
<p class="text-xs text-gray-500 mt-1">Accepted formats: Excel (XLSX, XLS) and Word (DOCX) - Max 10MB</p>
                </div>
                
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        Reason for Update: <span class="text-red-500">*</span>
                    </label>
                    <textarea id="updateReason" rows="3" 
                        placeholder="Please specify the reason for updating this document..."
                        class="w-full px-4 py-3 border-2 border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent resize-none"></textarea>
                </div>
            </div>
        `,
            showCancelButton: true,
            confirmButtonText: 'Update Document',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#7c3aed',
            cancelButtonColor: '#9ca3af',
            width: '600px',
            preConfirm: () => {
                const fileInput = document.getElementById('newDocumentFile');
                const reason = document.getElementById('updateReason').value;

                if (!fileInput.files[0]) {
                    Swal.showValidationMessage('Please select a new document file');
                    return false;
                }

                if (!reason || reason.trim() === '') {
                    Swal.showValidationMessage('Please provide a reason for the update');
                    return false;
                }

                // Check file size (10MB max)
                if (fileInput.files[0].size > 10 * 1024 * 1024) {
                    Swal.showValidationMessage('File size must not exceed 10MB');
                    return false;
                }

                return {
                    file: fileInput.files[0],
                    reason: reason,
                    dorf_id: dorfId
                };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('dorf_id', result.value.dorf_id);
                formData.append('new_document', result.value.file);
                formData.append('reason', result.value.reason);

                // Show processing
                Swal.fire({
                    title: 'Uploading...',
                    text: 'Please wait while we update the document',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                // Submit to backend
                fetch('update_document.php', {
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
                                confirmButtonColor: '#7c3aed'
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
                            text: 'An error occurred while updating the document. Please try again.',
                            icon: 'error',
                            confirmButtonColor: '#dc2626'
                        });
                    });
            }
        });
    }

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
</script>

</html>