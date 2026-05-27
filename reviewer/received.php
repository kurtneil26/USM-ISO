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
$role     = $_SESSION['role']; // DCMR or CMR

/* 🎯 Role → status mapping */
$roleToStatuses = [
    'DCMR' => ['Sent to DCMR', 'Resubmit / Sent to DCMR', 'Document Updated / Sent to DCMR'],
    'CMR'  => ['Sent to CMR',  'Resubmit / Sent to CMR', 'Document Updated / Sent to CMR'],
];

$statuses = $roleToStatuses[$role];

$limit = 4; // rows per page
$page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$countSql = "
SELECT COUNT(*) AS total
FROM dorf d
INNER JOIN history h
    ON h.history_id = (
        SELECT h2.history_id
        FROM history h2
        WHERE h2.dorf_id = d.dorf_id
        ORDER BY h2.history_id DESC
        LIMIT 1
    )
WHERE h.current_status IN (?, ?, ?)
";

$countStmt = $conn->prepare($countSql);
$countStmt->bind_param("sss", $statuses[0], $statuses[1], $statuses[2]);
$countStmt->execute();
$totalRecords = $countStmt->get_result()->fetch_assoc()['total'];

$totalPages = ceil($totalRecords / $limit);


/* 📄 Query */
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
    h.current_status,
    o.originator_name
FROM dorf d

INNER JOIN history h
    ON h.history_id = (
        SELECT h2.history_id
        FROM history h2
        WHERE h2.dorf_id = d.dorf_id
        ORDER BY h2.history_id DESC
        LIMIT 1
    )

INNER JOIN originator o
    ON o.originator_id = (
        SELECT MIN(o2.originator_id)
        FROM originator o2
        WHERE o2.dorf_id = d.dorf_id
    )

WHERE h.current_status IN (?, ?, ?)
ORDER BY d.date_submitted DESC
LIMIT ? OFFSET?";


$stmt = $conn->prepare($sql);
$stmt->bind_param(
    "sssii",
    $statuses[0],
    $statuses[1],
    $statuses[2],
    $limit,
    $offset
);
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
                <div class="table-responsive max-h-[520px] overflow-y-auto">
                    <table class="table whitespace-nowrap table-bordered table-bordered-primary border-primary/10 min-w-full  [&_th]:text-center [&_td]:text-center">
                        <thead class="bg-success/50 sticky top-0 z-10">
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
                                            $status = htmlspecialchars($row['current_status']);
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

                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-green-700 hover:bg-green-200 approve-btn"
                                                                href="javascript:void(0);"
                                                                data-dorf-id="<?= $row['dorf_id'] ?>"
                                                                data-title="<?= htmlspecialchars($row['dorf_title']) ?>"
                                                                data-originator="<?= htmlspecialchars($row['originator_name']) ?>"
                                                                data-status="<?= htmlspecialchars($row['current_status']) ?>">
                                                                <i class="fa-solid fa-circle-check"></i>
                                                                Approve Document
                                                            </a>

                                                        </li>

                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-red-700 hover:bg-red-200"
                                                                href="javascript:void(0);"
                                                                onclick="event.stopPropagation(); openRejectModal(<?= $row['dorf_id'] ?>, '<?= addslashes(htmlspecialchars($row['dorf_title'])) ?>'); return false;">
                                                                <i class="fa-solid fa-circle-xmark"></i>
                                                                Reject Document
                                                            </a>
                                                        </li>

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
       <?= $page == 1 ? 'pointer-events-none text-gray-400' : 'text-gray-700 hover:bg-green-100 hover:text-green-700' ?>">
                    Previous
                </a>

                <!-- Current Page -->
                <span class="min-h-[38px] min-w-[38px] flex items-center justify-center
        border border-green-600 bg-green-600 text-white rounded-md font-semibold">
                    <?= $page ?>
                </span>

                <span class="text-gray-500 text-sm">of <?= $totalPages ?></span>

                <!-- Next -->
                <a href="?page=<?= min($totalPages, $page + 1) ?>"
                    class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border
       <?= $page == $totalPages ? 'pointer-events-none text-gray-400' : 'text-gray-700 hover:bg-green-100 hover:text-green-700' ?>">
                    Next
                </a>

            </nav>

        </div>

    </div>

    <!-- Approve Modal -->
    <div id="approveModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center">
        <div class="bg-white w-full max-w-lg rounded-xl shadow-lg p-6 relative">

            <!-- Header -->
            <div class="text-center mb-4">
                <div class="mx-auto mb-2 h-14 w-14 rounded-full bg-green-100 flex items-center justify-center">
                    <i class="fa-solid fa-check text-green-600 text-2xl"></i>
                </div>
                <h2 class="text-xl font-bold">Approve Document</h2>
                <p id="modalOriginator" class="text-sm text-gray-600"></p>
            </div>

            <!-- Status -->
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-sm mb-4">
                <strong>Current Status:</strong>
                <span id="modalStatus" class="ml-2 text-orange-600 font-semibold"></span>
            </div>

            <!-- Form -->
            <form action="approve_document.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="dorf_id" id="modalDorfId">

                <!-- Signature -->
                <div class="border border-green-300 rounded-lg p-4 mb-4">
                    <p class="text-sm font-semibold text-green-700 mb-2">
                        Attach Signature
                    </p>

                    <div class="bg-yellow-100 border border-yellow-300 text-yellow-800 text-sm p-2 rounded mb-2">
                        You haven't uploaded a signature yet. Please upload your signature to approve this document.
                    </div>

                    <input type="file" name="signature"
                        accept=".jpg,.jpeg,.png,.gif"
                        class="block w-full text-sm border rounded p-2"
                        required>
                    <p class="text-xs text-gray-500 mt-1">
                        JPG, PNG, GIF (max 2MB)
                    </p>
                </div>

                <!-- Remarks -->
                <div class="mb-4">
                    <label class="block text-sm font-medium mb-1">Remarks (Optional)</label>
                    <textarea name="remarks"
                        class="w-full border rounded-lg p-2 text-sm"
                        rows="3"
                        placeholder="Enter remarks..."></textarea>
                </div>

                <!-- Buttons -->
                <div class="flex justify-end gap-2">
                    <button type="button"
                        onclick="closeApproveModal()"
                        class="px-4 py-2 bg-gray-500 text-white rounded-lg">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-green-600 text-white rounded-lg">
                        Yes, Approve
                    </button>
                </div>
            </form>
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

    //approve modal handling
    const modal = document.getElementById('approveModal');

    document.querySelectorAll('.approve-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('modalDorfId').value = btn.dataset.dorfId;
            document.getElementById('modalOriginator').textContent = btn.dataset.originator;
            document.getElementById('modalStatus').textContent = btn.dataset.status;

            modal.classList.remove('hidden');
        });
    });

    function closeApproveModal() {
        modal.classList.add('hidden');
    }

    // Close when clicking outside
    modal.addEventListener('click', e => {
        if (e.target === modal) {
            closeApproveModal();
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