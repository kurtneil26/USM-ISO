<?php

// Check if user is logged in
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    header('Location: ../index.php');
    exit();
}

// Get role_id if not in session
if (!isset($_SESSION['role_id'])) {
    $user_id = $_SESSION['users_id'];
    $role_query = $conn->prepare("SELECT role_id FROM users WHERE users_id = ?");
    $role_query->bind_param("i", $user_id);
    $role_query->execute();
    $role_result = $role_query->get_result();
    if ($role_result->num_rows > 0) {
        $role_data = $role_result->fetch_assoc();
        $_SESSION['role_id'] = $role_data['role_id'];
    }
    $role_query->close();
}

// Fetch user details including role_name
$user_id = $_SESSION['users_id'];
$stmt = $conn->prepare("
    SELECT u.FName, u.MName, u.LName, u.Email, r.role_name
    FROM users u
    JOIN roles r ON u.role_id = r.role_id
    WHERE u.users_id = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();

// Get first letter for avatar
$first_letter = substr($user_data['FName'], 0, 1);
$full_name = $user_data['FName'] . ' ' . $user_data['LName'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ISO Documents Enrollment System</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
        }

        .sidebar-icon {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        .stat-card {
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .submenu {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
        }

        .submenu.active {
            max-height: 200px;
        }

        .chevron-icon {
            transition: transform 0.3s ease;
        }

        .chevron-icon.rotated {
            transform: rotate(90deg);
        }

        .dropdown {
            display: none;
        }

        .dropdown.active {
            display: block;
        }
    </style>
</head>

<body class="bg-gray-100">

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        <aside class="w-60 bg-green-700 text-white p-5 flex flex-col fixed left-0 top-0 h-full z-50">

            <div class="text-center mb-8">
                <!-- Logo placeholder -->
                <img src="../USM_Logo.png" alt="Logo" class="mx-auto w-25 h-20">
                <h2 class="font-bold text-lg">ISO Documents<br>Enrollment System</h2>
            </div>
            <div class="mt-auto pt-4 border-t border-green-600"></div>

            <ul class="space-y-2 flex-grow">
                <li>
                    <a href="dashboard.php" class="p-3 hover:bg-green-600 rounded-lg font-medium flex items-center">
                        <i class="fas fa-chart-bar sidebar-icon"></i> Dashboard
                    </a>
                </li>
                <li>
                    <a href="dorf.php" class="p-3 hover:bg-green-600 rounded-lg cursor-pointer flex items-center">
                        <i class="fas fa-file-alt sidebar-icon"></i> DORF
                    </a>
                </li>
                <li>
                    <div id="documentsToggle" class="p-3 hover:bg-green-600 rounded-lg cursor-pointer flex items-center justify-between">
                        <div class="flex items-center">
                            <i class="fas fa-folder sidebar-icon"></i> Documents
                        </div>
                        <i class="fas fa-chevron-right chevron-icon text-sm"></i>
                    </div>
                    <ul id="documentsSubmenu" class="submenu ml-8 mt-1 space-y-1">
                        <li>
                            <a href="submit.php" class="p-2 text-sm hover:bg-green-600 rounded cursor-pointer flex items-center">
                                <i class="fas fa-chevron-right mr-2 text-xs"></i> Submitted
                            </a>
                        </li>

                        <li>
                            <a href="received.php" class="p-2 text-sm hover:bg-green-600 rounded cursor-pointer flex items-center">
                                <i class="fas fa-chevron-right mr-2 text-xs"></i> Received
                            </a>
                        </li>

                        <li>

                            <a href="onhold.php" class="p-2 text-sm hover:bg-green-600 rounded cursor-pointer flex items-center">
                                <i class="fas fa-chevron-right mr-2 text-xs"></i> On Hold
                            </a>
                        </li>
                        <li>

                            <a href="completed.php" class="p-2 text-sm hover:bg-green-600 rounded cursor-pointer flex items-center">
                                <i class="fas fa-chevron-right mr-2 text-xs"></i>Completed
                            </a>
                        </li>
                    </ul>
                </li>

                <li>
                    <a href="users.php" class="p-3 hover:bg-green-600 rounded-lg cursor-pointer flex items-center">
                        <i class="fas fa-users sidebar-icon"></i> Users
                    </a>
                </li>
            </ul>

        </aside>

        <!-- Main Content Area (includes navbar and main content) -->
        <div class="flex-1 ml-60"> <!-- ml-60 matches sidebar width -->
            <!-- Navbar -->
            <nav class="fixed top-0 inset-x-0 bg-white shadow z-40">
                <div class="px-6 py-1 flex items-center justify-end">
                    <!-- Right side - Search, Notifications, Profile -->
                    <div class="flex items-center space-x-6">

                        <?php
                        // Fetch unread notifications count for current user (role-based + user-specific)
                        $role_id = $_SESSION['role_id'];
                        $user_id = $_SESSION['users_id'];

                        $notif_stmt = $conn->prepare("
    SELECT COUNT(*) as unread_count 
    FROM notifications 
    WHERE is_read = 0 
    AND (role_id = ? OR users_id = ?)
");
                        $notif_stmt->bind_param("ii", $role_id, $user_id);
                        $notif_stmt->execute();
                        $notif_result = $notif_stmt->get_result();
                        $notif_data = $notif_result->fetch_assoc();
                        $unread_count = $notif_data ? (int)$notif_data['unread_count'] : 0;
                        ?>
                        <div class="relative">
                            <button id="notifBell" class="relative p-2 text-gray-600 hover:bg-gray-100 rounded-full focus:outline-none">
                                <i class="fas fa-bell text-xl"></i>
                                <?php if ($unread_count > 0): ?>
                                    <span class="absolute top-0 right-0 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center"><?php echo $unread_count; ?></span>
                                <?php endif; ?>
                            </button>
                            <!-- Notification Dropdown -->
                            <div id="notifDropdown" class="hidden absolute right-0 mt-2 w-96 bg-white rounded-lg shadow-lg z-50 border border-gray-200">
                                <div class="bg-green-500 rounded-t-lg px-5 py-4 flex items-center justify-between">
                                    <div>
                                        <p class="text-white font-bold text-lg">Notifications</p>
                                        <p class="text-green-100 text-xs">You have <?php echo $unread_count; ?> unread Notifications</p>
                                    </div>
                                    <button id="markAllReadBtn" class="bg-yellow-300 hover:bg-yellow-400 text-xs font-semibold px-3 py-1 rounded-full text-gray-800">Mark All Read</button>
                                </div>
                                <div class="max-h-80 overflow-y-auto divide-y divide-gray-100 bg-white">
                                    <?php
                                    $role_id = $_SESSION['role_id'];
                                    $user_id = $_SESSION['users_id'];

                                    $notif_stmt = $conn->prepare("
                SELECT notification_id, title, message, link, created_at 
                FROM notifications 
                WHERE is_read = 0 
                AND (role_id = ? OR users_id = ?)
                ORDER BY created_at DESC 
                LIMIT 10
            ");
                                    $notif_stmt->bind_param("ii", $role_id, $user_id);
                                    $notif_stmt->execute();
                                    $notif_result = $notif_stmt->get_result();

                                    if ($notif_result->num_rows > 0):
                                        while ($notif = $notif_result->fetch_assoc()):
                                            $created_at = strtotime($notif['created_at']);
                                            $today = strtotime('today');

                                            if ($created_at >= $today) {
                                                $time_display = date('g:i A', $created_at);
                                            } else {
                                                $time_display = date('M j, g:i A', $created_at);
                                            }
                                    ?>
                                            <a href="#"
                                                class="notif-link flex items-center gap-4 px-5 py-4 hover:bg-gray-50 transition"
                                                data-notif-id="<?php echo $notif['notification_id']; ?>"
                                                data-link="<?php echo htmlspecialchars($notif['link']); ?>">
                                                <div class="flex-shrink-0 w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                                                    <i class="fas fa-bell text-green-500"></i>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="font-medium text-gray-800 text-sm mb-1"><?php echo htmlspecialchars($notif['title']); ?></p>
                                                    <p class="text-xs text-gray-500 truncate"><?php echo htmlspecialchars($notif['message']); ?></p>
                                                </div>
                                                <span class="text-xs text-gray-400 ml-2 whitespace-nowrap"><?php echo $time_display; ?></span>
                                            </a>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <div class="px-5 py-6 text-center text-gray-400 text-sm">No new notifications</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- User Profile Dropdown -->
                        <div class="relative">
                            <button id="profileButton" class="flex items-center space-x-3 hover:bg-gray-100 rounded-lg p-2">
                                <div class="w-10 h-10 bg-green-600 rounded-full flex items-center justify-center text-white font-semibold">
                                    <?php echo $first_letter; ?>
                                </div>
                                <div class="hidden md:block text-left">
                                    <p class="text-sm font-semibold text-gray-700"><?php echo htmlspecialchars($full_name); ?></p>
                                    <p class="text-xs text-gray-500"><?php echo htmlspecialchars($user_data['role_name']); ?></p>
                                </div>
                                <i class="fas fa-chevron-down text-gray-400 text-sm"></i>
                            </button>

                            <!-- Dropdown Menu -->
                            <div id="profileDropdown" class="dropdown absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg py-2 z-10 border border-gray-100">
                                <a href="#" onclick="confirmLogout(event)" class="block px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                    <i class="fas fa-sign-out-alt mr-2"></i> Log Out
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Main Content -->
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    document.querySelectorAll('.notif-link').forEach(function(el) {
                        el.addEventListener('click', function(e) {
                            e.preventDefault();
                            var notifId = this.getAttribute('data-notif-id');
                            var link = this.getAttribute('data-link');
                            fetch('mark_notification_read.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/x-www-form-urlencoded'
                                    },
                                    body: 'notification_id=' + encodeURIComponent(notifId)
                                })
                                .then(function(response) {
                                    if (response.ok) {
                                        // Optionally remove the notification from the dropdown
                                        el.style.display = 'none';
                                        // Optionally reload or update the notification count
                                        // location.reload();
                                        window.location.href = link;
                                    }
                                });
                        });
                    });
                });
            </script>
            <main class="pt-20 p-6">
                <!-- Content will be inserted here by PHP files -->