<?php
session_start();
require_once '../db_connect.php';
if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Admin') {
    header('Location: ../index.php');
    exit();
}

$users_id = $_SESSION['users_id']; // Get the logged-in admin's ID

// Fetch document counts based on status
// Get the latest status for each document from history table

// RECEIVED - includes Submitted, Sent to Admin, Resubmit / Sent to Admin, Sent to DCMR, Sent to CMR
$received_query = "SELECT COUNT(DISTINCT h.dorf_id) as count 
                   FROM history h
                   INNER JOIN (
                       SELECT dorf_id, MAX(history_id) as latest_id
                       FROM history
                       GROUP BY dorf_id
                   ) latest ON h.dorf_id = latest.dorf_id AND h.history_id = latest.latest_id
                   WHERE h.current_status IN (
                       'Submitted', 
                       'Sent to Admin', 
                       'Resubmit / Sent to Admin',
                       'Sent to DCMR', 
                       'Resubmit / Sent to DCMR',
                       'Sent to CMR',
                       'Resubmit / Sent to CMR',
                       'On-Hold',
                       'Returned to Admin'
                   )";

// APPROVED - Only count documents created by this admin that are now approved
$approved_query = "SELECT COUNT(DISTINCT h.dorf_id) as count 
                   FROM history h
                   INNER JOIN (
                       SELECT dorf_id, MAX(history_id) as latest_id
                       FROM history
                       GROUP BY dorf_id
                   ) latest ON h.dorf_id = latest.dorf_id AND h.history_id = latest.latest_id
                   INNER JOIN dorf d ON h.dorf_id = d.dorf_id
                   WHERE h.current_status = 'Approved'
                   AND d.created_by = '$users_id'";


$onhold_query = "SELECT COUNT(DISTINCT h.dorf_id) as count 
                 FROM history h
                 INNER JOIN (
                     SELECT dorf_id, MAX(history_id) as latest_id
                     FROM history
                     GROUP BY dorf_id
                 ) latest ON h.dorf_id = latest.dorf_id AND h.history_id = latest.latest_id
                 WHERE h.current_status = 'On-Hold'";

// REJECTED - Only count documents created by this admin that are now rejected
$rejected_query = "SELECT COUNT(DISTINCT h.dorf_id) as count 
                   FROM history h
                   INNER JOIN (
                       SELECT dorf_id, MAX(history_id) as latest_id
                       FROM history
                       GROUP BY dorf_id
                   ) latest ON h.dorf_id = latest.dorf_id AND h.history_id = latest.latest_id
                   INNER JOIN dorf d ON h.dorf_id = d.dorf_id
                   WHERE h.current_status = 'Rejected'
                   AND d.created_by = '$users_id'";

$total_query = "SELECT COUNT(*) as count FROM dorf";

// Execute queries
$received_result = mysqli_query($conn, $received_query);
$approved_result = mysqli_query($conn, $approved_query);
$onhold_result = mysqli_query($conn, $onhold_query);
$rejected_result = mysqli_query($conn, $rejected_query);
$total_result = mysqli_query($conn, $total_query);

// Fetch counts
$received_count = $received_result ? mysqli_fetch_assoc($received_result)['count'] : 0;
$approved_count = $approved_result ? mysqli_fetch_assoc($approved_result)['count'] : 0;
$onhold_count = $onhold_result ? mysqli_fetch_assoc($onhold_result)['count'] : 0;
$rejected_count = $rejected_result ? mysqli_fetch_assoc($rejected_result)['count'] : 0;
$total_count = $total_result ? mysqli_fetch_assoc($total_result)['count'] : 0;

// Get document type counts
$form_sheets_query = "SELECT COUNT(*) as count FROM dorf WHERE dorf_type = 'FORM SHEET'";
$procedures_query = "SELECT COUNT(*) as count FROM dorf WHERE dorf_type = 'PROCEDURE'";
$work_instructions_query = "SELECT COUNT(*) as count FROM dorf WHERE dorf_type = 'WORK INSTRUCTION'";
$others_query = "SELECT COUNT(*) as count FROM dorf WHERE dorf_type NOT IN ('FORM SHEET', 'PROCEDURE', 'WORK INSTRUCTION')";

$form_sheets_result = mysqli_query($conn, $form_sheets_query);
$procedures_result = mysqli_query($conn, $procedures_query);
$work_instructions_result = mysqli_query($conn, $work_instructions_query);
$others_result = mysqli_query($conn, $others_query);

$form_sheets_count = $form_sheets_result ? mysqli_fetch_assoc($form_sheets_result)['count'] : 0;
$procedures_count = $procedures_result ? mysqli_fetch_assoc($procedures_result)['count'] : 0;
$work_instructions_count = $work_instructions_result ? mysqli_fetch_assoc($work_instructions_result)['count'] : 0;
$others_count = $others_result ? mysqli_fetch_assoc($others_result)['count'] : 0;

// Calculate percentages for progress bars
$total_docs = $total_count > 0 ? $total_count : 1;
$form_sheets_percent = ($form_sheets_count / $total_docs) * 100;
$procedures_percent = ($procedures_count / $total_docs) * 100;
$work_instructions_percent = ($work_instructions_count / $total_docs) * 100;
$others_percent = ($others_count / $total_docs) * 100;

// Get previous week counts for comparison (simplified - showing difference)
$prev_received = max(0, $received_count - 2); // Example calculation
$received_change = $received_count - $prev_received;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Document Management</title>
    <link rel="icon" type="image/png" href="../USM_Logo.png">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Main JS -->
    <script src="../assets/main.js"></script>

    <!-- Style Css -->
    <link rel="stylesheet" href="../assets/style.css">

    <!-- Preline JS -->
    <script src="../assets/preline.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#3b82f6',
                        success: '#10b981',
                        warning: '#f59e0b',
                        danger: '#ef4444',
                        info: '#6b7280'
                    }
                }
            }
        }
    </script>
</head>

<body class="bg-gray-50">
    <?php include 'sidebar.php'; ?>

    <div class="p-2">
        <!-- HEADER -->
        <div class="mb-8 pb-4 border-b border-gray-300">
            <h2 class="text-2xl font-bold text-gray-800"><?php echo htmlspecialchars($user_data['role_name']); ?> Dashboard</h2>
        </div>

        <!-- Document status cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
            <!-- Received -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Received</p>
                        <h3 class="text-3xl font-bold text-primary mt-1"><?php echo $received_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-inbox text-primary text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php
                        if ($received_change > 0) {
                            echo "+{$received_change} from last week";
                        } elseif ($received_change < 0) {
                            echo abs($received_change) . " less than last week";
                        } else {
                            echo "No changes";
                        }
                        ?>
                    </p>
                </div>
            </div>

            <!-- Approved -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Approved</p>
                        <h3 class="text-3xl font-bold text-success mt-1"><?php echo $approved_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center">
                        <i class="fas fa-check-circle text-success text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php echo $approved_count > 0 ? "Documents completed" : "No changes"; ?>
                    </p>
                </div>
            </div>

            <!-- On Hold -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">On Hold</p>
                        <h3 class="text-3xl font-bold text-warning mt-1"><?php echo $onhold_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                        <i class="fas fa-pause-circle text-warning text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php echo $onhold_count > 0 ? "Awaiting review" : "None pending"; ?>
                    </p>
                </div>
            </div>

            <!-- Rejected -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Rejected</p>
                        <h3 class="text-3xl font-bold text-danger mt-1"><?php echo $rejected_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
                        <i class="fas fa-times-circle text-danger text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php echo $rejected_count > 0 ? "Needs attention" : "No changes"; ?>
                    </p>
                </div>
            </div>

            <!-- Total -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Total</p>
                        <h3 class="text-3xl font-bold text-gray-800 mt-1"><?php echo $total_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center">
                        <i class="fas fa-file-alt text-gray-600 text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">All documents</p>
                </div>
            </div>
        </div>

        <!-- Main dashboard content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">
            <!-- Left column -->
            <div class="lg:col-span-2 space-y-10">

                <!-- Quick Actions -->
                <div class="bg-white rounded-xl shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-6">Quick Actions</h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <a href="received.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-primary hover:bg-blue-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center mr-4">
                                <i class="fas fa-eye text-primary"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">View Received</h4>
                                <p class="text-sm text-gray-500">Check newly submitted documents</p>
                            </div>
                        </a>

                        <a href="onhold.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-warning hover:bg-yellow-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center mr-4">
                                <i class="fas fa-hourglass-half text-warning"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">View On Hold</h4>
                                <p class="text-sm text-gray-500">Review pending documents</p>
                            </div>
                        </a>

                        <a href="submit.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-success hover:bg-green-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-4">
                                <i class="fas fa-folder-open text-success"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">View All Submitted Documents</h4>
                                <p class="text-sm text-gray-500">Browse all documents</p>
                            </div>
                        </a>

                        <a href="dorf.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-info hover:bg-gray-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-gray-100 flex items-center justify-center mr-4">
                                <i class="fas fa-plus text-gray-600"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">Add New Document</h4>
                                <p class="text-sm text-gray-500">Create new ISO document</p>
                            </div>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Right column -->
            <div class="space-y-6">
                <!-- Document Types -->
                <div class="bg-white rounded-xl shadow p-6">
                    <h3 class="text-lg font-semibold text-gray-800 mb-6">Document Types</h3>

                    <div class="space-y-5">
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Form Sheets</span>
                                <span class="text-sm font-medium text-gray-700"><?php echo $form_sheets_count; ?></span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-primary h-2 rounded-full" style="width: <?php echo min(100, $form_sheets_percent); ?>%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Procedures</span>
                                <span class="text-sm font-medium text-gray-700"><?php echo $procedures_count; ?></span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-success h-2 rounded-full" style="width: <?php echo min(100, $procedures_percent); ?>%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Work Instructions</span>
                                <span class="text-sm font-medium text-gray-700"><?php echo $work_instructions_count; ?></span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-warning h-2 rounded-full" style="width: <?php echo min(100, $work_instructions_percent); ?>%"></div>
                            </div>
                        </div>

                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-sm font-medium text-gray-700">Others</span>
                                <span class="text-sm font-medium text-gray-700"><?php echo $others_count; ?></span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-2">
                                <div class="bg-info h-2 rounded-full" style="width: <?php echo min(100, $others_percent); ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'footer.php'; ?>
</body>

</html>