<?php
session_start();
require_once '../db_connect.php';

if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    header('Location: ../index.php');
    exit();
}
$limit = 4; // rows per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, $page);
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
WHERE h.current_status IN ('Approved', 'Completed')
";

$countResult = $conn->query($countSql);
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = max(1, ceil($totalRows / $limit));

$page = min($page, $totalPages); // prevent overflow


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
    h.current_status AS latest_status,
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
        SELECT h2.history_id
        FROM history h2
        WHERE h2.dorf_id = d.dorf_id
        ORDER BY h2.history_id DESC
        LIMIT 1
    )
WHERE h.current_status IN ('Approved', 'Completed')
ORDER BY d.date_submitted DESC
LIMIT ? OFFSET ?";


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
    <title>Submit</title>
    <link rel="icon" type="image/png" href="../USM_Logo.png">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Main JS -->
    <script src="../assets/main.js"></script>

    <!-- Style Css -->
    <link rel="stylesheet" href="../assets/style.css">

    <!-- Preline JS -->
    <script src="../assets/preline.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</head>

<body>
    <?php include 'sidebar.php'; ?>


    <!-- Header Section -->

    <div class="mb-8 pb-4 border-b border-gray-300">
        <h2 class="text-2xl font-bold text-gray-800">Completed Dorf</h2>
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
                                        <td class="text-start"><?= htmlspecialchars($row['dorf_title']) ?></td>
                                        <td class="text-start"><?= htmlspecialchars($row['control_no']) ?></td>
                                        <td class="text-start"><?= htmlspecialchars($row['dorf_type']) ?></td>
                                        <td class="text-start"><?= htmlspecialchars($row['reason']) ?></td>
                                        <td class="text-start"><?= htmlspecialchars($row['originator_name']) ?></td>
                                        <td class="text-start">
                                            <?= date('M d, Y', strtotime($row['date_submitted'])) ?>
                                        </td>
                                        <td class="px-3 py-2">
                                            <?php
                                            $status = htmlspecialchars($row['latest_status']); // <-- use 'latest_status'
                                            $badgeClass = 'bg-outline-info'; // default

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
                                                        type="button">
                                                        Action
                                                        <i class="fa-solid fa-chevron-down text-gray-400 text-sm"></i>
                                                    </button>
                                                    <ul class="hs-dropdown-menu ti-dropdown-menu hidden">


                                                        <li>
                                                            <a class="ti-dropdown-item flex items-center gap-2 text-blue-700 hover:bg-blue-200"
                                                                href="view_document.php?id=<?= $row['dorf_id'] ?>" target="_blank">
                                                                <i class="fa-solid fa-file-lines"></i>
                                                                View Document
                                                            </a>
                                                        </li>
                                                        <?php if ($row['status'] !== 'Completed'): ?>
                                                            <li>
                                                                <a class="ti-dropdown-item flex items-center gap-2 text-yellow-700 hover:bg-yellow-200"
                                                                    href="javascript:void(0);"
                                                                    onclick="addDorfNo(<?= $row['dorf_id'] ?>)">
                                                                    <i class="fa-solid fa-plus"></i> Add DORF Number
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
                                                    </ul>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-gray-500 py-4">
                                        No approved documents found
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

    function addDorfNo(dorfId) {
        Swal.fire({
            title: 'Add DORF Number',
            input: 'text',
            inputLabel: 'DORF Number',
            inputPlaceholder: 'Enter DORF Number',
            showCancelButton: true,
            confirmButtonText: 'Save',
            cancelButtonText: 'Cancel',
            inputValidator: (value) => {
                if (!value) {
                    return 'DORF Number is required!';
                }
            }
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('complete_document.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: `dorf_id=${dorfId}&dorf_no=${encodeURIComponent(result.value)}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Saved!',
                                text: 'DORF Number added successfully'
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire('Error', data.message || 'Failed to save', 'error');
                        }
                    })
                    .catch(() => {
                        Swal.fire('Error', 'Something went wrong', 'error');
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