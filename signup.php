<?php
include 'db_connect.php';

$swal = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $fname     = trim($_POST['fname']);
    $mname     = trim($_POST['mname']);
    $lname     = trim($_POST['lname']);
    $email     = trim($_POST['email']);
    $role      = trim($_POST['role']);
    $pass      = $_POST['password'];
    $cpass     = $_POST['confirmpassword'];
    $sec_q     = trim($_POST['security_question']);
    $sec_a     = strtolower(trim($_POST['security_answer']));

    /* Password match */
    if ($pass !== $cpass) {
        $swal = "
        Swal.fire({
            icon: 'error',
            title: 'Password Mismatch',
            text: 'Password and Confirm Password do not match!'
        });
        ";
    } elseif (empty($sec_q) || empty($sec_a)) {
        $swal = "
        Swal.fire({
            icon: 'error',
            title: 'Security Info Required',
            text: 'Please select a security question and provide an answer.'
        });
        ";
    } else {
        /* Email uniqueness */
        $checkEmail = $conn->prepare("SELECT users_id FROM users WHERE Email = ?");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $checkEmail->store_result();

        if ($checkEmail->num_rows > 0) {
            $swal = "
            Swal.fire({
                icon: 'error',
                title: 'Email Already Exists',
                text: 'This USM email is already registered.'
            });
            ";
        } else {

            /* Get role_id */
            $roleQuery = $conn->prepare("SELECT role_id FROM roles WHERE role_name = ?");
            $roleQuery->bind_param("s", $role);
            $roleQuery->execute();
            $roleResult = $roleQuery->get_result();

            if ($roleResult->num_rows === 0) {
                $swal = "
                Swal.fire({
                    icon: 'error',
                    title: 'Invalid Role',
                    text: 'Please select a valid role.'
                });
                ";
            } else {

                $role_id        = $roleResult->fetch_assoc()['role_id'];
                $hashedPassword = password_hash($pass, PASSWORD_DEFAULT);
                $hashedAnswer   = password_hash($sec_a, PASSWORD_DEFAULT); // hash the answer for security

                /* Insert user */
                $stmt = $conn->prepare("
                    INSERT INTO users 
                    (FName, MName, LName, Email, Password, role_id, status, security_question, security_answer, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'Inactive', ?, ?, NOW())
                ");

                $stmt->bind_param(
                    "sssssiss",
                    $fname,
                    $mname,
                    $lname,
                    $email,
                    $hashedPassword,
                    $role_id,
                    $sec_q,
                    $hashedAnswer
                );

                if ($stmt->execute()) {
                    // Get Admin role_id
                    $admin_role_query = $conn->query("SELECT role_id FROM roles WHERE role_name = 'Admin'");

                    if ($admin_role_query && $admin_role_query->num_rows > 0) {
                        $admin_role    = $admin_role_query->fetch_assoc();
                        $admin_role_id = $admin_role['role_id'];

                        $notif_title   = 'New User Registered';
                        $notif_message = 'A new user ("' . $fname . ' ' . $lname . '") has registered.';
                        $notif_type    = 'user_registration';
                        $notif_link    = 'admin/users.php';

                        $notif_stmt = $conn->prepare("INSERT INTO notifications (role_id, notification_type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
                        $notif_stmt->bind_param("issss", $admin_role_id, $notif_type, $notif_title, $notif_message, $notif_link);
                        $notif_stmt->execute();
                        $notif_stmt->close();
                    }

                    $swal = "
    Swal.fire({
        icon: 'success',
        title: 'Account Created',
        text: 'Your account was successfully created.',
        showConfirmButton: false,
        timer: 2000,
        timerProgressBar: true
    });

    setTimeout(() => {
        window.location.href = 'index.php';
    }, 2000);
    ";
                } else {
                    $swal = "
                    Swal.fire({
                        icon: 'error',
                        title: 'Registration Failed',
                        text: 'Please try again.'
                    });
                    ";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signup - ISO Documents Enrollment System</title>

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="icon" type="image/png" href="USM_Logo.png">

    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
</head>

<body class="bg-white">

    <div class="flex flex-col md:flex-row h-screen md:h-screen border-[3px] border-black/20">

        <!-- Left Section -->
        <div class="w-full md:w-1/2 flex flex-col justify-center items-center gap-4 p-5 mt-5 md:mt-0">
            <img src="USM_Logo.png" alt="USM Logo" class="w-64 max-w-[70%]">
            <h2 class="text-lg md:text-2xl font-bold text-center">ISO DOCUMENTS</h2>
            <h2 class="text-lg md:text-2xl font-bold text-center">ENROLLMENT SYSTEM</h2>
        </div>

        <div class="w-1/2 flex items-start justify-center overflow-y-auto pt-12 pb-12">
            <div class="w-full max-w-lg px-8 py-6 border-[3px] border-black/[0.27] rounded-[35px]">
                <h1 class="text-3xl font-bold text-center mb-8">Registration</h1>
                <form id="registrationForm" method="POST" class="space-y-4">

                    <!-- First Name -->
                    <div>
                        <label for="fname" class="block text-sm font-medium mb-2">First Name</label>
                        <div class="relative">
                            <input type="text" id="fname" name="fname" placeholder="Enter your First Name" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- Middle Name -->
                    <div>
                        <label for="mname" class="block text-sm font-medium mb-2">Middle Name</label>
                        <div class="relative">
                            <input type="text" id="mname" name="mname" placeholder="Enter your Middle Name"
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- Last Name -->
                    <div>
                        <label for="lname" class="block text-sm font-medium mb-2">Last Name</label>
                        <div class="relative">
                            <input type="text" id="lname" name="lname" placeholder="Enter your Last Name" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- Role -->
                    <div>
                        <label for="role" class="block text-sm font-medium mb-2">Role</label>
                        <div class="relative">
                            <select id="role" name="role" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm appearance-none focus:outline-none focus:ring-2 focus:ring-gray-400 text-gray-600">
                                <option value="">Select your role</option>
                                <option value="DCMR">DCMR</option>
                                <option value="CMR">CMR</option>
                                <option value="Originator">Originator</option>
                            </select>
                            <i class="fa-solid fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- USM Email -->
                    <div>
                        <label for="email" class="block text-sm font-medium mb-2">USM Email</label>
                        <div class="relative">
                            <input type="email" id="email" name="email" placeholder="Enter your USM email" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-envelope absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-sm font-medium mb-2">Password</label>
                        <div class="relative">
                            <input type="password" id="password" name="password" placeholder="Enter your password" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-eye toggle-pass absolute right-3 top-1/2 -translate-y-1/2 cursor-pointer text-gray-500 text-sm"
                                data-target="password"></i>
                        </div>
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label for="confirmpassword" class="block text-sm font-medium mb-2">Confirm Password</label>
                        <div class="relative">
                            <input type="password" id="confirmpassword" name="confirmpassword"
                                placeholder="Confirm Password" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-eye toggle-pass absolute right-3 top-1/2 -translate-y-1/2 cursor-pointer text-gray-500 text-sm"
                                data-target="confirmpassword"></i>
                        </div>
                    </div>

                    <!-- Security Question -->
                    <div>
                        <label for="security_question" class="block text-sm font-medium mb-2">Security Question</label>
                        <div class="relative">
                            <select id="security_question" name="security_question" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm appearance-none focus:outline-none focus:ring-2 focus:ring-gray-400 text-gray-600">
                                <option value="">Select a security question</option>
                                <option value="What is the name of your first pet?">What is the name of your first pet?</option>
                                <option value="What is your mother's maiden name?">What is your mother's maiden name?</option>
                                <option value="What was the name of your elementary school?">What was the name of your elementary school?</option>
                                <option value="What city were you born in?">What city were you born in?</option>
                                <option value="Who do you love the most?">Who do you love the most?</option>
                                <option value="What is your favorite childhood memory?">What is your favorite childhood memory?</option>
                                <option value="What makes you happy?">What makes you happy?</option>
                            </select>
                            <i class="fa-solid fa-shield-halved absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-gray-500 text-sm"></i>
                        </div>
                    </div>

                    <!-- Security Answer -->
                    <div>
                        <label for="security_answer" class="block text-sm font-medium mb-2">Security Answer</label>
                        <div class="relative">
                            <input type="text" id="security_answer" name="security_answer"
                                placeholder="Enter your answer" required
                                class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-gray-400">
                            <i class="fa-solid fa-lock absolute right-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm"></i>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">
                            <i class="fa-solid fa-circle-info mr-1"></i>Your answer is case-insensitive and stored securely.
                        </p>
                    </div>

                    <!-- Register Button -->
                    <button type="submit" id="registerBtn"
                        class="w-full bg-green-600 hover:bg-green-700 px-4 py-3 text-white font-semibold rounded-md mt-6 transition-colors">
                        Register
                    </button>
                </form>

                <!-- Login Link -->
                <p class="mt-4 text-center text-sm text-gray-600">
                    Already have an account?
                    <a href="index.php" class="text-green-700 font-semibold no-underline hover:underline">Login here</a>
                </p>

                <!-- Footer -->
                <p class="mt-6 text-xs text-gray-500 text-center">
                    © 2025 USM ISO Documents Enrollment System. All rights reserved.
                </p>
            </div>
        </div>

    </div>

</body>
<script>
    <?php
    if (!empty($swal)) {
        echo $swal;
    }
    ?>

    document.querySelectorAll('.toggle-pass').forEach(icon => {
        icon.addEventListener('click', () => {
            const input = document.getElementById(icon.dataset.target);

            if (input.type === "password") {
                input.type = "text";
                icon.classList.remove("fa-eye");
                icon.classList.add("fa-eye-slash");
            } else {
                input.type = "password";
                icon.classList.remove("fa-eye-slash");
                icon.classList.add("fa-eye");
            }
        });
    });
</script>

</html>