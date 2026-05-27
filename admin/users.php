<?php
session_start();
require_once '../db_connect.php';
$users_id = $_SESSION['users_id'];
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    header('Location: ../index.php');
    exit();
}

$limit = 6; // users per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;


$countSql = "SELECT COUNT(*) AS total FROM users";
$countResult = $conn->query($countSql);
$totalUsers = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalUsers / $limit);

// Query to fetch users
$sql = "
SELECT 
    u.users_id,
    u.FName,
    u.MName,
    u.LName,
    u.Email,
    u.role_id,
    u.status,
    DATE_FORMAT(u.created_at, '%b %d, %Y') AS created_at,
    r.role_name
FROM users u
INNER JOIN roles r 
    ON u.role_id = r.role_id
ORDER BY u.users_id DESC
LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();

$result = $stmt->get_result();
$rows = $result->fetch_all(MYSQLI_ASSOC);

// Query to fetch roles for the dropdown
$rolesQuery = "SELECT role_id, role_name FROM roles ORDER BY role_name";
$rolesStmt = $conn->prepare($rolesQuery);
$rolesStmt->execute();
$rolesResult = $rolesStmt->get_result();
$roles = $rolesResult->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - ISO Documents Enrollment System</title>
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

    <div class="mb-8 pb-4 border-b border-gray-300 flex items-center justify-between">
        <h2 class="text-2xl font-bold text-gray-800">
            User Management
        </h2>

        <button type="button" onclick="openAddUserModal()" class="ti-btn ti-btn-outline-success ti-btn-wave  me-[0.375rem] flex items-center gap-2 text-1xl font-bold">
            <i class="fa-solid fa-plus"></i>
            Add User
        </button>
    </div>

    <div class="xl:col-span-20 col-span-12">
        <div class="box custom-box">
            <div class="box-header !pb-3 flex justify-between gap-4">
                <!-- Search Input -->
                <div class="flex-1 xl:col-span-10">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                            <i class="fa-solid fa-search text-gray-400"></i>
                        </div>
                        <input
                            type="text"
                            id="searchInput"
                            placeholder="Search by Name, E-Mail..."
                            class="w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition-all duration-300 hover:border-gray-300" />
                    </div>
                </div>

                <!-- Status Filter Select -->
                <div class="relative">
                    <select id="statusFilter" class="appearance-none w-full sm:w-48 px-4 py-3 pr-17 border-2 border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-transparent transition-all duration-300 hover:border-gray-300 bg-white cursor-pointer">
                        <option value="">All Status</option>
                        <option value="Active">Active Account</option>
                        <option value="Inactive">Inactive Account</option>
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
                                <th scope="col" class="text-start">Full Name</th>
                                <th scope="col" class="text-start">E-Mail</th>
                                <th scope="col" class="text-start">Role Type</th>
                                <th scope="col" class="text-start">Status</th>
                                <th scope="col" class="text-start">Account Created</th>
                                <th scope="col" class="text-start">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($rows)): ?>
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                    // Prepare data for JavaScript
                                    $userData = [
                                        'users_id' => $row['users_id'],
                                        'FName' => $row['FName'],
                                        'MName' => $row['MName'],
                                        'LName' => $row['LName'],
                                        'Email' => $row['Email'],
                                        'role_id' => $row['role_id'],
                                        'status' => $row['status']
                                    ];
                                    $userDataJson = htmlspecialchars(json_encode($userData), ENT_QUOTES, 'UTF-8');
                                    $fullName = htmlspecialchars($row['FName'] . ' ' . $row['LName']);
                                    $status = htmlspecialchars($row['status']);
                                    ?>
                                    <tr class="border-b border-primary/10">
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['FName'] . ' ' . ($row['MName'] ? $row['MName'] . ' ' : '') . $row['LName']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['Email']) ?></td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['role_name']) ?></td>
                                        <td class="px-3 py-2">
                                            <?php
                                            $badgeClass = 'bg-outline-info';
                                            if ($status === 'Inactive') {
                                                $badgeClass = 'bg-outline-danger';
                                            } elseif ($status === 'Active') {
                                                $badgeClass = 'bg-outline-success';
                                            }
                                            ?>
                                            <span class="badge <?= $badgeClass ?>">
                                                <?= $status ?>
                                            </span>
                                        </td>
                                        <td class="px-3 py-2"><?= htmlspecialchars($row['created_at']) ?></td>
                                        <td class="cursor-pointer">
                                            <!-- Edit icon (always visible) -->
                                            <i class="fa-regular fa-pen-to-square text-blue-600 hover:text-blue-700"
                                                title="Edit User"
                                                data-user='<?= $userDataJson ?>'
                                                onclick="openEditModal(this.getAttribute('data-user'))"></i>
                                            &nbsp;&nbsp;

                                            <?php if ($status === 'Inactive'): ?>
                                                <!-- Show Unlock icon for Inactive users -->
                                                <i class="fa-solid fa-unlock text-green-600 hover:text-green-700"
                                                    title="Activate Account"
                                                    onclick="toggleUserStatus(<?= $row['users_id'] ?>, 'Active', '<?= $fullName ?>')"></i>
                                                &nbsp;&nbsp;
                                            <?php endif; ?>

                                            <?php if ($status === 'Active'): ?>
                                                <!-- Show Lock icon for Active users -->
                                                <i class="fa-solid fa-user-lock text-red-600 hover:text-red-700"
                                                    title="Deactivate Account"
                                                    onclick="toggleUserStatus(<?= $row['users_id'] ?>, 'Inactive', '<?= $fullName ?>')"></i>
                                            <?php endif; ?>
                                            &nbsp;&nbsp;

                                            <i class="fa-solid fa-trash text-red-600 hover:text-red-700 cursor-pointer"
                                                title="Delete User"
                                                onclick="deleteUser(<?= $row['users_id'] ?>, '<?= $fullName ?>')"></i>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-6 text-gray-500">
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
                    <i class="fa-solid fa-chevron-left"></i>
                    <span class="hidden sm:block">Previous</span>
                </a>

                <!-- Page Info -->
                <span class="min-h-[38px] min-w-[38px] flex items-center justify-center border 
        border-green-600 bg-green-600 text-white rounded-md font-semibold">
                    <?= $page ?>
                </span>

                <span class="text-gray-500 text-sm">of <?= $totalPages ?></span>

                <!-- Next -->
                <a href="?page=<?= min($totalPages, $page + 1) ?>"
                    class="min-h-[38px] min-w-[38px] px-3 inline-flex items-center gap-x-2 text-sm rounded-md border 
       <?= $page >= $totalPages ? 'opacity-50 pointer-events-none' : 'hover:bg-green-100 hover:text-green-700' ?>">
                    <span class="hidden sm:block">Next</span>
                    <i class="fa-solid fa-chevron-right"></i>
                </a>
            </nav>


        </div>

    </div>



    <?php include 'footer.php'; ?>
</body>
<script>
    // Delete User Function
    function deleteUser(userId, userName) {
        Swal.fire({
            title: 'Delete User?',
            html: `Are you sure you want to permanently delete <strong>${userName}</strong>'s account?<br><br>
               <span class="text-red-600">This action cannot be undone!</span>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('users_id', userId);

                fetch('delete_user.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Deleted!',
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
                        Swal.fire({
                            icon: 'error',
                            title: 'Error!',
                            text: 'An error occurred while deleting the user',
                            confirmButtonColor: '#dc2626'
                        });
                    });
            }
        });
    }

    // Search and Filter Functionality for Users
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchInput');
        const statusFilter = document.getElementById('statusFilter');
        const tableBody = document.querySelector('tbody');
        const allRows = Array.from(tableBody.querySelectorAll('tr')).filter(row => !row.querySelector('td[colspan]'));

        function performSearch() {
            const searchTerm = searchInput.value.toLowerCase().trim();
            const selectedStatus = statusFilter.value.toLowerCase();

            let visibleCount = 0;

            allRows.forEach(row => {
                const fullName = row.cells[0].textContent.toLowerCase();
                const email = row.cells[1].textContent.toLowerCase();
                const roleType = row.cells[2].textContent.toLowerCase();
                const status = row.cells[3].textContent.toLowerCase().trim();

                // Check if row matches search term
                const matchesSearch = searchTerm === '' ||
                    fullName.includes(searchTerm) ||
                    email.includes(searchTerm) ||
                    roleType.includes(searchTerm);

                // Check if row matches status filter
                const matchesStatus = selectedStatus === '' || status === selectedStatus.toLowerCase();

                // Show/hide row based on both conditions
                if (matchesSearch && matchesStatus) {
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
                <td colspan="6" class="text-center py-6 text-gray-500">
                    No records found matching your search criteria
                </td>
            `;
                tableBody.appendChild(noRecordsRow);
            }
        }

        // Real-time search as user types (debounced)
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(performSearch, 300);
        });

        // Status filter change
        statusFilter.addEventListener('change', performSearch);
    });

    // Open Add User Modal
    function openAddUserModal() {
        Swal.fire({
            title: 'Add New User',
            html: `
            <div class="text-left space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First Name <span class="text-red-500">*</span></label>
                    <input type="text" id="add_fname" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Enter first name">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Middle Name</label>
                    <input type="text" id="add_mname" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Enter middle name (optional)">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name <span class="text-red-500">*</span></label>
                    <input type="text" id="add_lname" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Enter last name">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                    <input type="email" id="add_email" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Enter email address">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password <span class="text-red-500">*</span></label>
                    <input type="password" id="add_password" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Enter password">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password <span class="text-red-500">*</span></label>
                    <input type="password" id="add_confirm_password" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500"
                        placeholder="Confirm password">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role <span class="text-red-500">*</span></label>
                    <select id="add_role" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                        <option value="">Select Role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= $role['role_id'] ?>">
                                <?= htmlspecialchars($role['role_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        `,
            width: '500px',
            showCancelButton: true,
            confirmButtonText: 'Add User',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            preConfirm: () => {
                const fname = document.getElementById('add_fname').value.trim();
                const mname = document.getElementById('add_mname').value.trim();
                const lname = document.getElementById('add_lname').value.trim();
                const email = document.getElementById('add_email').value.trim();
                const password = document.getElementById('add_password').value;
                const confirm_password = document.getElementById('add_confirm_password').value;
                const role_id = document.getElementById('add_role').value;

                // Validation
                if (!fname || !lname || !email || !password || !confirm_password || !role_id) {
                    Swal.showValidationMessage('Please fill in all required fields');
                    return false;
                }

                // Email validation
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    Swal.showValidationMessage('Please enter a valid email address');
                    return false;
                }

                // Password length validation
                if (password.length < 6) {
                    Swal.showValidationMessage('Password must be at least 6 characters long');
                    return false;
                }

                // Password match validation
                if (password !== confirm_password) {
                    Swal.showValidationMessage('Passwords do not match');
                    return false;
                }

                return {
                    fname: fname,
                    mname: mname,
                    lname: lname,
                    email: email,
                    password: password,
                    role_id: role_id
                };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                addUser(result.value);
            }
        });
    }

    // Add User Function
    function addUser(data) {
        const formData = new FormData();
        formData.append('fname', data.fname);
        formData.append('mname', data.mname);
        formData.append('lname', data.lname);
        formData.append('email', data.email);
        formData.append('password', data.password);
        formData.append('role_id', data.role_id);

        fetch('add_user.php', {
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
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while adding the user',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Open Edit User Modal
    function openEditModal(userDataString) {
        // Parse the JSON string to an object
        const userData = JSON.parse(userDataString);

        // Escape special characters
        const fname = (userData.FName || '').replace(/'/g, "\\'");
        const mname = (userData.MName || '').replace(/'/g, "\\'");
        const lname = (userData.LName || '').replace(/'/g, "\\'");
        const email = (userData.Email || '').replace(/'/g, "\\'");

        Swal.fire({
            title: 'Edit User',
            html: `
            <div class="text-left space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                    <input type="text" id="edit_fname" value="${fname}" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Middle Name</label>
                    <input type="text" id="edit_mname" value="${mname}" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                    <input type="text" id="edit_lname" value="${lname}" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" id="edit_email" value="${email}" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                    <select id="edit_role" 
                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-green-500">
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= $role['role_id'] ?>">
                                <?= htmlspecialchars($role['role_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        `,
            width: '500px',
            showCancelButton: true,
            confirmButtonText: 'Update',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#6b7280',
            didOpen: () => {
                // Set the selected role after modal opens
                document.getElementById('edit_role').value = userData.role_id;
            },
            preConfirm: () => {
                const fname = document.getElementById('edit_fname').value.trim();
                const mname = document.getElementById('edit_mname').value.trim();
                const lname = document.getElementById('edit_lname').value.trim();
                const email = document.getElementById('edit_email').value.trim();
                const role_id = document.getElementById('edit_role').value;

                if (!fname || !lname || !email) {
                    Swal.showValidationMessage('Please fill in all required fields');
                    return false;
                }

                return {
                    users_id: userData.users_id,
                    fname: fname,
                    mname: mname,
                    lname: lname,
                    email: email,
                    role_id: role_id
                };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                updateUser(result.value);
            }
        });
    }

    // Update User Function
    function updateUser(data) {
        const formData = new FormData();
        formData.append('users_id', data.users_id);
        formData.append('fname', data.fname);
        formData.append('mname', data.mname);
        formData.append('lname', data.lname);
        formData.append('email', data.email);
        formData.append('role_id', data.role_id);

        fetch('update_user.php', {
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
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: 'An error occurred while updating the user',
                    confirmButtonColor: '#dc2626'
                });
            });
    }

    // Toggle User Status (Activate/Deactivate)
    function toggleUserStatus(userId, newStatus, userName) {
        const action = newStatus === 'Active' ? 'activate' : 'deactivate';
        const actionText = newStatus === 'Active' ? 'Activate' : 'Deactivate';
        const color = newStatus === 'Active' ? '#16a34a' : '#dc2626';

        Swal.fire({
            title: `${actionText} User?`,
            html: `Are you sure you want to ${action} <strong>${userName}</strong>'s account?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: `Yes, ${actionText}`,
            cancelButtonText: 'Cancel',
            confirmButtonColor: color,
            cancelButtonColor: '#6b7280'
        }).then((result) => {
            if (result.isConfirmed) {
                const formData = new FormData();
                formData.append('users_id', userId);
                formData.append('status', newStatus);

                fetch('toggle_user_status.php', {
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
                        Swal.fire({
                            icon: 'error',
                            title: 'Error!',
                            text: 'An error occurred while updating the status',
                            confirmButtonColor: '#dc2626'
                        });
                    });
            }
        });
    }
</script>

</html>