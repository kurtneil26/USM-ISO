<?php
session_start();
require_once '../db_connect.php';
$users_id = $_SESSION['users_id'];
if (!isset($_SESSION['users_id']) || !in_array($_SESSION['role'], ['DCMR', 'CMR'])) {
    header('Location: ../index.php');
    exit();
}

// Get dorf_id from URL parameter
$dorf_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$role_name = 'Originator'; // Default value

// Get the originator name for this specific DORF
$originator_sql = "SELECT originator_name FROM originator WHERE dorf_id = ? LIMIT 1";
$stmt = $conn->prepare($originator_sql);
$stmt->bind_param("i", $dorf_id);
$stmt->execute();
$originator_result = $stmt->get_result();
if ($originator_row = $originator_result->fetch_assoc()) {
    $role_name = $originator_row['originator_name'];
}
$stmt->close();

// Main history query - filter by dorf_id
$sql = "
    SELECT 
        h.action,
        h.remarks,
        h.qc_reason,
        h.current_status,
        h.created_at,
        u.FName,
        u.MName,
        u.LName,
        r.role_name,
        CONCAT(
            u.FName, ' ',
            IFNULL(CONCAT(LEFT(u.MName, 1), '. '), ''),
            u.LName
        ) AS user_name
    FROM history h 
    LEFT JOIN users u 
        ON h.performed_by = u.users_id
    LEFT JOIN roles r
        ON u.role_id = r.role_id
    WHERE h.dorf_id = ?
    ORDER BY h.history_id DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $dorf_id);
$stmt->execute();
$result = $stmt->get_result();

$history_by_date = [];
while ($row = $result->fetch_assoc()) {
    $date = date('F d, Y', strtotime($row['created_at']));
    $history_by_date[$date][] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document History - ISO Documents Enrollment System</title>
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

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

</head>

<body>
    <?php include 'sidebar.php'; ?>


    <!-- Start::row-1 -->
    <div class="grid grid-cols-20 gap-x-4 px-15">
        <div class="col-span-12 xl:col-span-6">
            <div class="box">
                <div class="mt-4 ms-4 cursor-pointer text-gray-600 hover:text-gray-900"
                    onclick="history.back()">
                    <i class="fa-solid fa-reply text-4xl"></i>
                </div>
                <div class="box-header">
                    <h1 class="box-title text-center">Document History</h1>
                    <br>
                    <h1 class="box-title text-center">
                        DORFs is submitted by <?php echo htmlspecialchars($role_name); ?>
                    </h1>
                </div>
                <br>
                <div class="overflow-x-auto">
                    <table class="table whitespace-nowrap table-bordered table-bordered-primary border-primary/10 min-w-full [&_th]:text-center [&_td]:text-center">
                        <thead class="bg-success/50">
                            <tr class="border-b border-primary/10">
                                <th scope="col" class="text-start px-4 py-3">Position</th>
                                <th scope="col" class="text-start px-4 py-3">Action By</th>
                                <th scope="col" class="text-start px-4 py-3">Status</th>
                                <th scope="col" class="text-start px-4 py-3">Date</th>
                                <th scope="col" class="text-start px-4 py-3">Comments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($history_by_date)): ?>
                                <?php foreach ($history_by_date as $date => $entries): ?>

                                    <!-- History Entries for this date -->
                                    <?php foreach ($entries as $entry): ?>
                                        <tr class="border-b border-gray-200 hover:bg-gray-50">
                                            <td class="text-start py-2 px-4">
                                                <?php echo htmlspecialchars($entry['role_name'] ?? 'N/A'); ?>
                                            </td>
                                            <td class="text-start py-2 px-4">
                                                <?php echo htmlspecialchars($entry['user_name'] ?? 'Unknown'); ?>
                                            </td>
                                            <td class="text-start py-2 px-4">
                                                <?php
                                                $current_status = $entry['current_status'] ?? 'N/A';
                                                $statusClass = '';
                                                switch (strtolower($current_status)) {
                                                    case 'submitted':
                                                        $statusClass = 'bg-blue-100 text-blue-800';
                                                        break;
                                                    case 'sent to admin':
                                                    case 'sent to dcmr':
                                                    case 'sent to cmr':
                                                        $statusClass = 'bg-green-100 text-green-800';
                                                        break;
                                                    case 'rejected':
                                                        $statusClass = 'bg-red-100 text-red-800';
                                                        break;
                                                    case 'on-hold':
                                                        $statusClass = 'bg-yellow-100 text-yellow-800';
                                                        break;
                                                    case 'reviewed':
                                                        $statusClass = 'bg-pink-100 text-pink-800';
                                                        break;
                                                    default:
                                                        $statusClass = 'bg-gray-100 text-gray-800';
                                                }
                                                ?>
                                                <span class="px-2 py-1 rounded-full text-xs font-semibold <?php echo $statusClass; ?>">
                                                    <?php echo htmlspecialchars($entry['current_status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-start py-2 px-4">
                                                <?= date('M d, Y', strtotime($entry['created_at'])) ?>
                                            </td>
                                            <td class="text-start py-2 px-4">
                                                <?php
                                                $remarks = $entry['remarks'] ?: ($entry['qc_reason'] ?? '-');
                                                echo htmlspecialchars($remarks);
                                                ?>

                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-8 text-gray-500">
                                        <i class="fa-solid fa-inbox text-4xl mb-2"></i>
                                        <p>No document history found</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <!-- End::row-1 -->
    <?php include 'footer.php'; ?>

</body>

</html>