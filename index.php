<?php
session_start();
include 'db_connect.php';

$swal = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("
        SELECT u.users_id, u.Password, r.role_name
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        WHERE u.Email = ? AND u.status = 'Active'
    ");

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $users = $result->fetch_assoc();

        if (password_verify($password, $users['Password'])) {

            $_SESSION['users_id'] = $users['users_id'];
            $_SESSION['role']     = $users['role_name'];

            switch ($users['role_name']) {
                case 'Admin':
                    $redirect = 'admin/dashboard.php';
                    break;
                case 'Originator':
                    $redirect = 'originator/dashboard.php';
                    break;
                case 'DCMR':
                case 'CMR':
                    $redirect = 'reviewer/dashboard.php';
                    break;
                default:
                    $redirect = 'index.php';
            }

            $swal = "
            Swal.fire({
                icon: 'success',
                title: 'Login Successful',
                text: 'Redirecting to dashboard...',
                showConfirmButton: false,
                timer: 1500
            });
            setTimeout(() => { window.location.href = '$redirect'; }, 1500);
            ";
        } else {
            $swal = "
            Swal.fire({
                icon: 'error',
                title: 'Invalid Password',
                text: 'The password you entered is incorrect.'
            });
            ";
        }
    } else {
        $swal = "
        Swal.fire({
            icon: 'error',
            title: 'Login Failed',
            text: 'Email not found or account inactive.'
        });
        ";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ISO Documents Enrollment System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="icon" type="image/png" href="USM_Logo.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body class="bg-white">

    <div class="flex flex-col md:flex-row h-screen border-[3px] border-black/20">

        <!-- Left Section -->
        <div class="w-full md:w-1/2 flex flex-col justify-center items-center gap-4 p-5 mt-5 md:mt-0">
            <img src="USM_Logo.png" alt="USM Logo" class="w-64 max-w-[70%]">
            <h2 class="text-lg md:text-2xl font-bold text-center">ISO DOCUMENTS</h2>
            <h2 class="text-lg md:text-2xl font-bold text-center">ENROLLMENT SYSTEM</h2>
        </div>

        <!-- Right Section -->
        <div class="w-full md:w-1/2 flex justify-center items-center p-5">
            <div class="w-[90%] md:w-[85%] lg:w-[70%] p-6 md:p-10 border-[3px] border-black/[0.27] rounded-[35px] text-center my-5 md:my-0">
                <h1 class="mb-6 text-3xl font-bold">Login</h1>

                <form method="POST">
                    <label for="email" class="block text-left mt-2.5 mb-1">USM Email</label>
                    <div class="relative mb-4">
                        <input type="email" id="email" name="email" placeholder="Enter your USM email" required
                            class="w-full px-3 pr-10 py-3 border-2 border-gray-600 rounded-md text-base">
                        <i class="fa-solid fa-envelope absolute right-3 top-1/2 -translate-y-1/2 text-gray-700"></i>
                    </div>

                    <label for="password" class="block text-left mt-2.5 mb-1">Password</label>
                    <div class="relative mb-4">
                        <input type="password" id="password" name="password" placeholder="Enter your password" required
                            class="w-full px-3 pr-10 py-3 border-2 border-gray-600 rounded-md text-base">
                        <i class="fa-solid fa-eye toggle-pass absolute right-3 top-1/2 -translate-y-1/2 cursor-pointer text-gray-700"></i>
                    </div>

                    <!-- Forgot Password -->
                    <div class="text-right -mt-2 mb-2">
                        <button type="button" id="forgotPasswordBtn"
                            class="text-sm text-black-700 font-semibold hover:underline hover:text-red-500 focus:outline-none">
                            Forgot Password?
                        </button>
                    </div>

                    <button type="submit"
                        class="w-full bg-green-600 hover:bg-green-700 px-3 py-3.5 text-base text-white font-bold border-none rounded-md mt-4 cursor-pointer transition-colors">
                        Log in
                    </button>
                </form>

                <p class="mt-4">
                    Don't have an account?
                    <a href="signup.php" class="text-green-700 font-bold no-underline hover:underline">Register here</a>
                </p>

                <p class="mt-6 text-xs text-gray-700">© 2025 USM ISO Documents Enrollment System. All rights reserved.</p>
            </div>
        </div>

    </div>


    <!-- ══════════════════════════════════════════════════════
         FORGOT PASSWORD MODAL  (3 steps inside one modal)
    ══════════════════════════════════════════════════════ -->
    <div id="forgotModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 px-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-8 relative">

            <!-- Close -->
            <button id="closeForgotModal"
                class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 text-xl focus:outline-none">
                <i class="fa-solid fa-xmark"></i>
            </button>

            <!-- Header -->
            <div class="text-center mb-6">
                <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <i id="modalIcon" class="fa-solid fa-shield-halved text-green-600 text-2xl"></i>
                </div>
                <h2 id="modalTitle" class="text-2xl font-bold text-gray-800">Forgot Password</h2>
                <p id="modalSubtitle" class="text-sm text-gray-500 mt-1">Verify your identity to reset your password.</p>
            </div>

            <!-- Step indicators -->
            <div class="flex items-center justify-center gap-2 mb-6">
                <div class="step-dot w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold border-2 transition-all
                            border-green-600 bg-green-600 text-white" data-step="1">1</div>
                <div class="h-0.5 w-8 bg-gray-200 step-line" id="line1-2"></div>
                <div class="step-dot w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold border-2 transition-all
                            border-gray-300 bg-white text-gray-400" data-step="2">2</div>
                <div class="h-0.5 w-8 bg-gray-200 step-line" id="line2-3"></div>
                <div class="step-dot w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold border-2 transition-all
                            border-gray-300 bg-white text-gray-400" data-step="3">3</div>
            </div>

            <!-- ── STEP 1: Email ── -->
            <div id="fpStep1">
                <label class="block text-sm font-medium text-gray-700 mb-1">USM Email</label>
                <div class="relative mb-4">
                    <input type="email" id="fpEmail" placeholder="Enter your registered USM email"
                        class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    <i class="fa-solid fa-envelope absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                </div>
                <button id="checkEmailBtn"
                    class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-2.5 rounded-md text-sm transition-colors">
                    <i class="fa-solid fa-arrow-right mr-1"></i> Continue
                </button>
            </div>

            <!-- ── STEP 2: Pick security question ── -->
            <div id="fpStep2" class="hidden">
                <p class="text-sm text-gray-600 mb-3">
                    Select the <span class="font-semibold text-green-700">same security question</span> you chose when you registered.
                </p>
                <div class="relative mb-4">
                    <select id="fpQuestion"
                        class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm appearance-none focus:outline-none focus:ring-2 focus:ring-green-400 text-gray-600">
                        <option value="">Select your security question</option>
                        <option value="What is the name of your first pet?">What is the name of your first pet?</option>
                        <option value="What is your mother's maiden name?">What is your mother's maiden name?</option>
                        <option value="What was the name of your elementary school?">What was the name of your elementary school?</option>
                        <option value="What city were you born in?">What city were you born in?</option>
                        <option value="Who do you love the most?">Who do you love the most?</option>
                        <option value="What is your favorite childhood memory?">What is your favorite childhood memory?</option>
                        <option value="What makes you happy?">What makes you happy?</option>
                    </select>
                    <i class="fa-solid fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400 text-sm"></i>
                </div>

                <!-- Answer field — shown only after question is verified correct -->
                <div id="answerSection" class="hidden">
                    <div class="bg-green-50 border border-green-200 rounded-md px-4 py-2.5 mb-3 flex items-center gap-2">
                        <i class="fa-solid fa-circle-check text-green-600"></i>
                        <p class="text-sm text-green-700 font-medium">Question matched! Now enter your answer.</p>
                    </div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Your Answer</label>
                    <div class="relative mb-1">
                        <input type="text" id="fpAnswer" placeholder="Enter your answer"
                            class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                        <i class="fa-solid fa-lock absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-xs text-gray-400 mb-4">
                        <i class="fa-solid fa-circle-info mr-1"></i>Answer is not case-sensitive.
                    </p>
                </div>

                <div class="flex gap-3">
                    <button id="backToStep1Btn"
                        class="w-1/3 border border-gray-300 text-gray-600 hover:bg-gray-50 font-semibold py-2.5 rounded-md text-sm transition-colors">
                        <i class="fa-solid fa-arrow-left mr-1"></i> Back
                    </button>
                    <button id="verifyQuestionBtn"
                        class="w-2/3 bg-green-600 hover:bg-green-700 text-white font-semibold py-2.5 rounded-md text-sm transition-colors">
                        <i class="fa-solid fa-magnifying-glass mr-1"></i> Check Question
                    </button>
                    <button id="verifyAnswerBtn"
                        class="w-2/3 bg-green-600 hover:bg-green-700 text-white font-semibold py-2.5 rounded-md text-sm transition-colors hidden">
                        <i class="fa-solid fa-check mr-1"></i> Verify Answer
                    </button>
                </div>
            </div>

            <!-- ── STEP 3: New password ── -->
            <div id="fpStep3" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                <div class="relative mb-4">
                    <input type="password" id="newPassword" placeholder="Enter new password"
                        class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    <i class="fa-solid fa-eye toggle-new-pass absolute right-3 top-1/2 -translate-y-1/2 cursor-pointer text-gray-400 text-sm"
                        data-target="newPassword"></i>
                </div>

                <label class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password</label>
                <div class="relative mb-3">
                    <input type="password" id="confirmNewPassword" placeholder="Confirm new password"
                        class="w-full px-4 pr-10 py-2.5 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    <i class="fa-solid fa-eye toggle-new-pass absolute right-3 top-1/2 -translate-y-1/2 cursor-pointer text-gray-400 text-sm"
                        data-target="confirmNewPassword"></i>
                </div>

                <!-- Strength bar -->
                <div class="h-1.5 rounded-full bg-gray-200 mb-1 overflow-hidden">
                    <div id="strengthFill" class="h-full rounded-full transition-all duration-300 w-0"></div>
                </div>
                <p id="strengthText" class="text-xs text-gray-400 mb-4"></p>

                <button id="savePasswordBtn"
                    class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-2.5 rounded-md text-sm transition-colors">
                    <i class="fa-solid fa-floppy-disk mr-1"></i> Save New Password
                </button>
            </div>

            <!-- Shared error message -->
            <p id="fpError" class="text-red-500 text-xs text-center mt-3 hidden"></p>
        </div>
    </div>

</body>

<script>
    <?php if (!empty($swal)) echo $swal; ?>

    /* ── Login password toggle ── */
    document.querySelector('.toggle-pass').addEventListener('click', function() {
        const input = document.getElementById('password');
        input.type = input.type === 'password' ? 'text' : 'password';
        this.classList.toggle('fa-eye');
        this.classList.toggle('fa-eye-slash');
    });

    /* ══════════════════════════════════════════════
       FORGOT PASSWORD FLOW
    ══════════════════════════════════════════════ */
    const forgotModal = document.getElementById('forgotModal');
    const fpError = document.getElementById('fpError');
    let verifiedEmail = '';
    let questionVerified = false;

    /* Step panels */
    const steps = {
        1: {
            panel: 'fpStep1',
            dot: 1
        },
        2: {
            panel: 'fpStep2',
            dot: 2
        },
        3: {
            panel: 'fpStep3',
            dot: 3
        },
    };

    const stepTitles = {
        1: {
            icon: 'fa-shield-halved',
            title: 'Forgot Password',
            sub: 'Verify your identity to reset your password.'
        },
        2: {
            icon: 'fa-circle-question',
            title: 'Security Question',
            sub: 'Pick the question you chose during registration.'
        },
        3: {
            icon: 'fa-key',
            title: 'Reset Password',
            sub: 'Create a strong new password for your account.'
        },
    };

    function goToStep(n) {
        [1, 2, 3].forEach(i => {
            document.getElementById(steps[i].panel).classList.add('hidden');

            const dot = document.querySelector(`.step-dot[data-step="${i}"]`);
            if (i < n) {
                dot.className = dot.className.replace(/border-\S+|bg-\S+|text-\S+/g, '');
                dot.classList.add('border-green-600', 'bg-green-600', 'text-white');
                dot.innerHTML = '<i class="fa-solid fa-check text-xs"></i>';
            } else if (i === n) {
                dot.className = dot.className.replace(/border-\S+|bg-\S+|text-\S+/g, '');
                dot.classList.add('border-green-600', 'bg-green-600', 'text-white');
                dot.textContent = i;
            } else {
                dot.className = dot.className.replace(/border-\S+|bg-\S+|text-\S+/g, '');
                dot.classList.add('border-gray-300', 'bg-white', 'text-gray-400');
                dot.textContent = i;
            }
        });

        /* connector lines */
        document.getElementById('line1-2').classList.toggle('bg-green-500', n > 1);
        document.getElementById('line1-2').classList.toggle('bg-gray-200', n <= 1);
        document.getElementById('line2-3').classList.toggle('bg-green-500', n > 2);
        document.getElementById('line2-3').classList.toggle('bg-gray-200', n <= 2);

        document.getElementById(steps[n].panel).classList.remove('hidden');

        document.getElementById('modalIcon').className = `fa-solid ${stepTitles[n].icon} text-green-600 text-2xl`;
        document.getElementById('modalTitle').textContent = stepTitles[n].title;
        document.getElementById('modalSubtitle').textContent = stepTitles[n].sub;

        clearError();
    }

    /* helpers */
    function showError(msg) {
        fpError.textContent = msg;
        fpError.classList.remove('hidden');
    }

    function clearError() {
        fpError.textContent = '';
        fpError.classList.add('hidden');
    }

    function setLoading(btn, loading, original) {
        btn.disabled = loading;
        btn.classList.toggle('opacity-60', loading);
        btn.classList.toggle('cursor-not-allowed', loading);
        if (loading) btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1"></i> Please wait...';
        else btn.innerHTML = original;
    }

    /* Open modal */
    document.getElementById('forgotPasswordBtn').addEventListener('click', () => {
        verifiedEmail = '';
        questionVerified = false;
        document.getElementById('fpEmail').value = '';
        document.getElementById('fpQuestion').value = '';
        document.getElementById('fpAnswer').value = '';
        document.getElementById('answerSection').classList.add('hidden');
        document.getElementById('verifyQuestionBtn').classList.remove('hidden');
        document.getElementById('verifyAnswerBtn').classList.add('hidden');
        document.getElementById('fpQuestion').disabled = false;
        goToStep(1);
        forgotModal.classList.remove('hidden');
        forgotModal.classList.add('flex');
    });

    /* Close modal */
    document.getElementById('closeForgotModal').addEventListener('click', closeModal);
    forgotModal.addEventListener('click', e => {
        if (e.target === forgotModal) closeModal();
    });

    function closeModal() {
        forgotModal.classList.add('hidden');
        forgotModal.classList.remove('flex');
    }

    /* ── STEP 1: Check email ── */
    document.getElementById('checkEmailBtn').addEventListener('click', async () => {
        const email = document.getElementById('fpEmail').value.trim();
        clearError();
        if (!email) {
            showError('Please enter your email.');
            return;
        }

        const btn = document.getElementById('checkEmailBtn');
        const orig = '<i class="fa-solid fa-arrow-right mr-1"></i> Continue';
        setLoading(btn, true, orig);

        try {
            const fd = new FormData();
            fd.append('action', 'check_email');
            fd.append('email', email);
            const res = await fetch('forgot_password.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.success) {
                verifiedEmail = email;
                goToStep(2);
            } else {
                showError(data.message);
            }
        } catch {
            showError('Something went wrong. Please try again.');
        } finally {
            setLoading(btn, false, orig);
        }
    });

    /* Back to step 1 */
    document.getElementById('backToStep1Btn').addEventListener('click', () => {
        questionVerified = false;
        document.getElementById('answerSection').classList.add('hidden');
        document.getElementById('verifyQuestionBtn').classList.remove('hidden');
        document.getElementById('verifyAnswerBtn').classList.add('hidden');
        document.getElementById('fpQuestion').disabled = false;
        document.getElementById('fpQuestion').value = '';
        document.getElementById('fpAnswer').value = '';
        goToStep(1);
    });

    /* ── STEP 2a: Verify the selected question ── */
    document.getElementById('verifyQuestionBtn').addEventListener('click', async () => {
        const question = document.getElementById('fpQuestion').value;
        clearError();
        if (!question) {
            showError('Please select a security question.');
            return;
        }

        const btn = document.getElementById('verifyQuestionBtn');
        const orig = '<i class="fa-solid fa-magnifying-glass mr-1"></i> Check Question';
        setLoading(btn, true, orig);

        try {
            const fd = new FormData();
            fd.append('action', 'verify_question');
            fd.append('email', verifiedEmail);
            fd.append('question', question);
            const res = await fetch('forgot_password.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.success) {
                questionVerified = true;
                /* Lock the dropdown and reveal the answer field */
                document.getElementById('fpQuestion').disabled = true;
                document.getElementById('answerSection').classList.remove('hidden');
                document.getElementById('verifyQuestionBtn').classList.add('hidden');
                document.getElementById('verifyAnswerBtn').classList.remove('hidden');
            } else {
                showError(data.message);
            }
        } catch {
            showError('Something went wrong. Please try again.');
        } finally {
            setLoading(btn, false, orig);
        }
    });

    /* ── STEP 2b: Verify the answer ── */
    document.getElementById('verifyAnswerBtn').addEventListener('click', async () => {
        const answer = document.getElementById('fpAnswer').value.trim();
        clearError();
        if (!answer) {
            showError('Please enter your answer.');
            return;
        }

        const btn = document.getElementById('verifyAnswerBtn');
        const orig = '<i class="fa-solid fa-check mr-1"></i> Verify Answer';
        setLoading(btn, true, orig);

        try {
            const fd = new FormData();
            fd.append('action', 'verify_answer');
            fd.append('email', verifiedEmail);
            fd.append('answer', answer);
            const res = await fetch('forgot_password.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.success) {
                document.getElementById('newPassword').value = '';
                document.getElementById('confirmNewPassword').value = '';
                document.getElementById('strengthFill').style.width = '0';
                document.getElementById('strengthText').textContent = '';
                goToStep(3);
            } else {
                showError(data.message);
            }
        } catch {
            showError('Something went wrong. Please try again.');
        } finally {
            setLoading(btn, false, orig);
        }
    });

    /* ── Password strength meter ── */
    document.getElementById('newPassword').addEventListener('input', function() {
        const val = this.value;
        const fill = document.getElementById('strengthFill');
        const text = document.getElementById('strengthText');
        let strength = 0;

        if (val.length >= 8) strength++;
        if (/[A-Z]/.test(val)) strength++;
        if (/[0-9]/.test(val)) strength++;
        if (/[^A-Za-z0-9]/.test(val)) strength++;

        const levels = [{
                w: '0',
                color: '',
                label: ''
            },
            {
                w: '25%',
                color: 'bg-red-500',
                label: 'Weak'
            },
            {
                w: '50%',
                color: 'bg-yellow-400',
                label: 'Fair'
            },
            {
                w: '75%',
                color: 'bg-blue-500',
                label: 'Good'
            },
            {
                w: '100%',
                color: 'bg-green-500',
                label: 'Strong'
            },
        ];

        fill.className = `h-full rounded-full transition-all duration-300 ${levels[strength].color}`;
        fill.style.width = levels[strength].w;
        text.textContent = levels[strength].label;
        text.className = `text-xs mb-4 ${strength < 2 ? 'text-red-400' : strength < 4 ? 'text-yellow-500' : 'text-green-600'}`;
    });

    /* ── Reset modal eye toggles ── */
    document.querySelectorAll('.toggle-new-pass').forEach(icon => {
        icon.addEventListener('click', () => {
            const input = document.getElementById(icon.dataset.target);
            input.type = input.type === 'password' ? 'text' : 'password';
            icon.classList.toggle('fa-eye');
            icon.classList.toggle('fa-eye-slash');
        });
    });

    /* ── STEP 3: Save password ── */
    document.getElementById('savePasswordBtn').addEventListener('click', async () => {
        const password = document.getElementById('newPassword').value;
        const confirm = document.getElementById('confirmNewPassword').value;
        clearError();

        if (!password || !confirm) {
            showError('Please fill in both password fields.');
            return;
        }
        if (password !== confirm) {
            showError('Passwords do not match.');
            return;
        }
        // if (password.length < 8) {
        //     showError('Password must be at least 8 characters.');
        //     return;
        // }

        const btn = document.getElementById('savePasswordBtn');
        const orig = '<i class="fa-solid fa-floppy-disk mr-1"></i> Save New Password';
        setLoading(btn, true, orig);

        try {
            const fd = new FormData();
            fd.append('action', 'reset_password');
            fd.append('email', verifiedEmail);
            fd.append('password', password);
            fd.append('confirm', confirm);
            const res = await fetch('forgot_password.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.success) {
                closeModal();
                Swal.fire({
                    icon: 'success',
                    title: 'Password Reset!',
                    text: 'Your password has been updated. You can now log in.',
                    showConfirmButton: false,
                    timer: 2500,
                    timerProgressBar: true
                });
            } else {
                showError(data.message);
            }
        } catch {
            showError('Something went wrong. Please try again.');
        } finally {
            setLoading(btn, false, orig);
        }
    });
</script>

</html>