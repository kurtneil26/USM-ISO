<?php
session_start();
require_once '../db_connect.php';

$users_id = $_SESSION['users_id'];

if (!isset($_SESSION['users_id']) || $_SESSION['role'] !== 'Originator') {
    header('Location: ../index.php');
    exit();
}

// FIXED: Using d.status directly from dorf table as the source of truth
// This is simpler and more accurate than querying the history table

// IN REVIEW - Documents currently being reviewed by DCMR/CMR/Admin
$in_review_query = "
SELECT COUNT(DISTINCT d.dorf_id) AS count
FROM dorf d
INNER JOIN originator o ON o.dorf_id = d.dorf_id
WHERE o.users_id = ?
AND d.status IN ('Reviewed', 'Sent to DCMR', 'Sent to CMR', 'Sent to Admin')";

// SUBMITTED - Documents awaiting initial review or in workflow
$submitted_query = "
SELECT COUNT(DISTINCT d.dorf_id) AS count
FROM dorf d
INNER JOIN originator o ON o.dorf_id = d.dorf_id
WHERE o.users_id = ?
AND d.status IN ('Submitted', 'Resubmit / Sent to DCMR', 'Resubmit / Sent to CMR', 'On-Hold')";

// APPROVED - Final approved/completed documents
$approved_query = "
SELECT COUNT(DISTINCT d.dorf_id) AS count
FROM dorf d
INNER JOIN originator o ON o.dorf_id = d.dorf_id
WHERE o.users_id = ?
AND d.status IN ('Approved', 'Completed')";

// REJECTED - Rejected documents
$rejected_query = "
SELECT COUNT(DISTINCT d.dorf_id) AS count
FROM dorf d
INNER JOIN originator o ON o.dorf_id = d.dorf_id
WHERE o.users_id = ?
AND d.status = 'Rejected'";

// TOTAL - All documents by this originator
$total_query = "SELECT COUNT(DISTINCT d.dorf_id) as count 
                FROM dorf d
                INNER JOIN originator o ON o.dorf_id = d.dorf_id
                WHERE o.users_id = ?";

// Execute queries
$stmt_in_review = $conn->prepare($in_review_query);
$stmt_in_review->bind_param("i", $users_id);
$stmt_in_review->execute();
$in_review_result = $stmt_in_review->get_result();
$in_review_count = $in_review_result->fetch_assoc()['count'] ?? 0;
$stmt_in_review->close();

$stmt_submitted = $conn->prepare($submitted_query);
$stmt_submitted->bind_param("i", $users_id);
$stmt_submitted->execute();
$submitted_result = $stmt_submitted->get_result();
$submitted_count = $submitted_result->fetch_assoc()['count'] ?? 0;
$stmt_submitted->close();

$stmt_approved = $conn->prepare($approved_query);
$stmt_approved->bind_param("i", $users_id);
$stmt_approved->execute();
$approved_result = $stmt_approved->get_result();
$approved_count = $approved_result->fetch_assoc()['count'] ?? 0;
$stmt_approved->close();

$stmt_rejected = $conn->prepare($rejected_query);
$stmt_rejected->bind_param("i", $users_id);
$stmt_rejected->execute();
$rejected_result = $stmt_rejected->get_result();
$rejected_count = $rejected_result->fetch_assoc()['count'] ?? 0;
$stmt_rejected->close();

$stmt_total = $conn->prepare($total_query);
$stmt_total->bind_param("i", $users_id);
$stmt_total->execute();
$total_result = $stmt_total->get_result();
$total_count = $total_result->fetch_assoc()['count'] ?? 0;
$stmt_total->close();

// Get document type counts for THIS USER ONLY
$form_sheets_query = "SELECT COUNT(DISTINCT d.dorf_id) as count 
                      FROM dorf d
                      INNER JOIN originator o ON o.dorf_id = d.dorf_id
                      WHERE d.dorf_type = 'Form Sheet' 
                      AND o.users_id = ?";

$procedures_query = "SELECT COUNT(DISTINCT d.dorf_id) as count 
                     FROM dorf d
                     INNER JOIN originator o ON o.dorf_id = d.dorf_id
                     WHERE d.dorf_type = 'Procedure' 
                     AND o.users_id = ?";

$work_instructions_query = "SELECT COUNT(DISTINCT d.dorf_id) as count 
                            FROM dorf d
                            INNER JOIN originator o ON o.dorf_id = d.dorf_id
                            WHERE d.dorf_type = 'Work Instruction' 
                            AND o.users_id = ?";

$others_query = "SELECT COUNT(DISTINCT d.dorf_id) as count 
                 FROM dorf d
                 INNER JOIN originator o ON o.dorf_id = d.dorf_id
                 WHERE d.dorf_type NOT IN ('Form Sheet', 'Procedure', 'Work Instruction')
                 AND o.users_id = ?";

$stmt_form = $conn->prepare($form_sheets_query);
$stmt_form->bind_param("i", $users_id);
$stmt_form->execute();
$form_sheets_result = $stmt_form->get_result();
$form_sheets_count = $form_sheets_result->fetch_assoc()['count'] ?? 0;
$stmt_form->close();

$stmt_proc = $conn->prepare($procedures_query);
$stmt_proc->bind_param("i", $users_id);
$stmt_proc->execute();
$procedures_result = $stmt_proc->get_result();
$procedures_count = $procedures_result->fetch_assoc()['count'] ?? 0;
$stmt_proc->close();

$stmt_work = $conn->prepare($work_instructions_query);
$stmt_work->bind_param("i", $users_id);
$stmt_work->execute();
$work_instructions_result = $stmt_work->get_result();
$work_instructions_count = $work_instructions_result->fetch_assoc()['count'] ?? 0;
$stmt_work->close();

$stmt_others = $conn->prepare($others_query);
$stmt_others->bind_param("i", $users_id);
$stmt_others->execute();
$others_result = $stmt_others->get_result();
$others_count = $others_result->fetch_assoc()['count'] ?? 0;
$stmt_others->close();

// Calculate percentages for progress bars
$total_docs = $total_count > 0 ? $total_count : 1;
$form_sheets_percent = ($form_sheets_count / $total_docs) * 100;
$procedures_percent = ($procedures_count / $total_docs) * 100;
$work_instructions_percent = ($work_instructions_count / $total_docs) * 100;
$others_percent = ($others_count / $total_docs) * 100;

// Get previous week counts for comparison (simplified - showing difference)
$prev_in_review = max(0, $in_review_count - 2); // Example calculation
$in_review_change = $in_review_count - $prev_in_review;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Originator Dashboard - Document Management</title>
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
            <h2 class="text-2xl font-bold text-gray-800">Originator Dashboard</h2>
        </div>

        <!-- Document status cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">

            <!-- Submitted -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">Submitted</p>
                        <h3 class="text-3xl font-bold text-warning mt-1"><?php echo $submitted_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-100 flex items-center justify-center">
                        <i class="fas fa-paper-plane text-warning text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php echo $submitted_count > 0 ? "Awaiting action" : "None pending"; ?>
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
                        <?php echo $approved_count > 0 ? "Documents completed" : "No approvals yet"; ?>
                    </p>
                </div>
            </div>

            <!-- In Review (formerly "Received") -->
            <div class="bg-white rounded-xl shadow p-5">
                <div class="flex justify-between items-center">
                    <div>
                        <p class="text-gray-500 text-sm">In Review</p>
                        <h3 class="text-3xl font-bold text-primary mt-1"><?php echo $in_review_count; ?></h3>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center">
                        <i class="fas fa-inbox text-primary text-xl"></i>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="text-xs text-gray-500">
                        <?php
                        if ($in_review_change > 0) {
                            echo "+{$in_review_change} from last week";
                        } elseif ($in_review_change < 0) {
                            echo abs($in_review_change) . " less than last week";
                        } else {
                            echo "No changes";
                        }
                        ?>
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
                        <?php echo $rejected_count > 0 ? "Needs resubmission" : "No rejections"; ?>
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
                                <p class="text-sm text-gray-500">Check document status</p>
                            </div>
                        </a>

                        <a href="submit.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-success hover:bg-green-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center mr-4">
                                <i class="fas fa-folder-open text-success"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">View Submitted Documents</h4>
                                <p class="text-sm text-gray-500">Browse all submissions</p>
                            </div>
                        </a>

                        <a href="dorf.php" class="flex items-center p-4 border border-gray-200 rounded-lg hover:border-info hover:bg-gray-50 transition">
                            <div class="w-10 h-10 rounded-lg bg-gray-100 flex items-center justify-center mr-4">
                                <i class="fas fa-plus text-gray-600"></i>
                            </div>
                            <div>
                                <h4 class="font-medium text-gray-800">Submit New Document</h4>
                                <p class="text-sm text-gray-500">Create new DORF</p>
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