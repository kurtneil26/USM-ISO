<?php
session_start();
require_once '../db_connect.php';
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Originator') {
    header('Location: ../index.php');
    exit();
}

// Get current user's ID
$current_user_id = $_SESSION['users_id'];

// Pagination settings
$limit = 4; // rows per page
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

// Count total records
$countQuery = "SELECT COUNT(*) AS total FROM dorf WHERE created_by = ? AND status IN ('Approved', 'Completed', 'Rejected')";
$stmtCount = $conn->prepare($countQuery);
$stmtCount->bind_param("i", $current_user_id);
$stmtCount->execute();
$totalResult = $stmtCount->get_result()->fetch_assoc();
$totalRows = $totalResult['total'];
$totalPages = ceil($totalRows / $limit);


// Fetch DORF records where created_by matches current user and status is Approved, Completed, or Rejected
$query = "
    SELECT 
        d.dorf_id,
        d.dorf_title,
        d.control_no,
        d.dorf_type,
        d.reason,
        d.date_submitted,
        d.status,
        d.file_name,
        d.created_by,
        CONCAT(u.FName, ' ', u.LName) AS originator_name,
        CASE 
            WHEN d.status = 'Approved' THEN 'Approved'
            WHEN d.status = 'Completed' THEN 'Completed'
            WHEN d.status = 'Rejected' THEN 'Rejected'
            WHEN d.status = 'Sent to DCMR' THEN 'Sent to DCMR'
            WHEN d.status = 'Sent to CMR' THEN 'Sent to CMR'
            WHEN d.status = 'Sent to Admin' THEN 'Sent to Admin'
            WHEN d.status = 'On-Hold' THEN 'On-Hold'
            ELSE d.status
        END AS display_status
    FROM dorf d
    LEFT JOIN users u ON d.created_by = u.users_id
    WHERE d.created_by = ? 
    AND d.status IN ('Approved', 'Completed', 'Rejected')
    
    ORDER BY d.date_submitted DESC
LIMIT ? OFFSET ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $current_user_id, $limit, $offset);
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
                <a href="?page=<?= max(1, $page - 1) ?>" class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border border-gray-300 text-gray-700 hover:bg-green-100 hover:text-green-700 transition <?= $page == 1 ? 'opacity-50 cursor-not-allowed' : '' ?>">
                    <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="m15 18-6-6 6-6" />
                    </svg>
                    <span class="hidden sm:block">Previous</span>
                </a>

                <!-- Current Page -->
                <span class="min-h-[38px] min-w-[38px] flex items-center justify-center border border-green-600 bg-green-600 text-white rounded-md font-semibold">
                    <?= $page ?>
                </span>

                <span class="text-gray-500 text-sm">of</span>
                <span class="text-gray-500 text-sm"><?= $totalPages ?></span>

                <!-- Next -->
                <a href="?page=<?= min($totalPages, $page + 1) ?>" class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border border-gray-300 text-gray-700 hover:bg-green-100 hover:text-green-700 transition <?= $page == $totalPages ? 'opacity-50 cursor-not-allowed' : '' ?>">
                    <span class="hidden sm:block">Next</span>
                    <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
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