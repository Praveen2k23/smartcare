<?php
// teacher/teacher_login.php
session_start();
require_once '../config/db.php';

// Redirect if already logged in
if (!empty($_SESSION['teacher_id'])) {
    $redirect = basename($_GET['redirect'] ?? '');
    $allowed  = ['teacher_dashboard.php','student_monitor.php','learning_activities.php','add-student.php'];
    $dest = in_array($redirect, $allowed, true) ? $redirect : 'teacher_dashboard.php';
    header('Location: ' . $dest);
    exit;
}

$action = $_GET['action'] ?? '';

// REGISTRATION 
if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name        = trim($_POST['full_name']        ?? '');
    $email            = trim($_POST['email']            ?? '');
    $password         = $_POST['password']              ?? '';
    $password_confirm = $_POST['password_confirm']      ?? '';

    if (!$full_name || !$email || !$password || !$password_confirm) {
        redirectBack('register', 'error', 'All fields are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        redirectBack('register', 'error', 'Invalid email address.');
    }
    if (strlen($password) < 6) {
        redirectBack('register', 'error', 'Password must be at least 6 characters.');
    }
    if ($password !== $password_confirm) {
        redirectBack('register', 'error', 'Passwords do not match.');
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id FROM teachers WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $stmt->close(); $db->close();
        redirectBack('register', 'error', 'An account with this email already exists.');
    }
    $stmt->close();

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $ins  = $db->prepare('INSERT INTO teachers (full_name, email, password) VALUES (?, ?, ?)');
    $ins->bind_param('sss', $full_name, $email, $hash);

    if ($ins->execute()) {
        $ins->close(); $db->close();
        redirectBack('login', 'success', 'Account created! You can now sign in.');
    }

    $ins->close(); $db->close();
    redirectBack('register', 'error', 'Registration failed. Please try again.');
}

// LOGIN
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';

    if (!$email || !$password) {
        redirectBack('login', 'error', 'Email and password are required.');
    }

    $db   = getDB();
    $stmt = $db->prepare('SELECT id, full_name, password FROM teachers WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->bind_result($id, $full_name, $hash);
    $stmt->fetch();
    $stmt->close(); $db->close();

    if (!$id || !password_verify($password, $hash)) {
        redirectBack('login', 'error', 'Invalid email or password.');
    }

    $_SESSION['teacher_id']    = $id;
    $_SESSION['teacher_email'] = $email;
    $_SESSION['teacher_name']  = $full_name;
    $redirect = basename($_GET['redirect'] ?? '');
    $allowed  = ['teacher_dashboard.php','student_monitor.php','learning_activities.php','add-student.php'];
    $dest = in_array($redirect, $allowed, true) ? $redirect : 'teacher_dashboard.php';
    header('Location: ' . $dest);
    exit;
}

function redirectBack(string $form, string $type, string $msg): never {
    $_SESSION['auth_msg']  = $msg;
    $_SESSION['auth_type'] = $type;
    $_SESSION['auth_form'] = $form;
    header('Location: teacher_login.php');
    exit;
}

$authMsg  = $_SESSION['auth_msg']  ?? '';
$authType = $_SESSION['auth_type'] ?? 'error';
$authForm = $_SESSION['auth_form'] ?? 'login';
unset($_SESSION['auth_msg'], $_SESSION['auth_type'], $_SESSION['auth_form']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SMART CARE — Teacher Access</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        ink: '#171918',
                        muted: '#70756f',
                        paper: '#f6f6f3',
                        surface: '#ffffff',
                        line: '#dedfd9',
                        darkBg: '#111311',
                        darkSurface: '#191c19',
                        darkLine: '#2d322d',
                        sage: '#647565',
                        sageDark: '#526152'
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Manrope', 'sans-serif']
                    }
                }
            }
        };
    </script>

    <script>
        (() => {
            const saved = localStorage.getItem('smartcare_theme');

            if (
                saved === 'dark' ||
                (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)
            ) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap"
        rel="stylesheet"
    >

    <script src="https://unpkg.com/lucide@latest"></script>
</head>

<body class="min-h-screen bg-paper font-sans text-ink antialiased transition-colors duration-200 dark:bg-darkBg dark:text-white">

    <header class="border-b border-line bg-white dark:border-darkLine dark:bg-darkBg">
        <div class="mx-auto flex h-[70px] max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">

            <a href="../index.php" class="flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg border border-ink bg-white text-ink dark:border-white dark:bg-white dark:text-ink">
                    <i data-lucide="brain" class="h-[18px] w-[18px]"></i>
                </div>

                <div>
                    <div class="font-display text-[15px] font-extrabold tracking-[-0.03em]">
                        SMART CARE
                    </div>

                    <div class="mt-0.5 text-[9px] font-semibold uppercase tracking-[0.15em] text-muted dark:text-gray-500">
                        Behavioral Monitoring
                    </div>
                </div>
            </a>

            <div class="flex items-center gap-2">

                <a
                    href="../index.php"
                    class="hidden rounded-lg px-3 py-2 text-[12px] font-semibold text-muted transition hover:bg-black/[0.04] hover:text-ink sm:inline-flex dark:text-gray-400 dark:hover:bg-white/[0.05] dark:hover:text-white"
                >
                    Home
                </a>

                <div class="hidden items-center gap-2 rounded-lg bg-ink px-3 py-2 text-[12px] font-semibold text-white sm:flex dark:bg-white dark:text-ink">
                    <i data-lucide="presentation" class="h-3.5 w-3.5"></i>
                    Teacher Login
                </div>

                <a
                    href="../admin/admin_login.php"
                    class="hidden rounded-lg px-3 py-2 text-[12px] font-semibold text-muted transition hover:bg-black/[0.04] hover:text-ink md:inline-flex dark:text-gray-400 dark:hover:bg-white/[0.05] dark:hover:text-white"
                >
                    Admin Login
                </a>

                <div class="mx-1 hidden h-5 w-px bg-line md:block dark:bg-darkLine"></div>

                <button
                    id="themeToggle"
                    type="button"
                    aria-label="Toggle theme"
                    class="flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-white text-muted transition hover:border-gray-400 hover:text-ink dark:border-darkLine dark:bg-darkSurface dark:text-gray-400 dark:hover:border-gray-500 dark:hover:text-white"
                >
                    <i data-lucide="sun" id="sunIcon" class="h-4 w-4"></i>
                    <i data-lucide="moon" id="moonIcon" class="hidden h-4 w-4"></i>
                </button>

            </div>
        </div>
    </header>

    <main class="min-h-[calc(100vh-70px)]">

        <div class="mx-auto grid min-h-[calc(100vh-70px)] max-w-6xl grid-cols-1 lg:grid-cols-[0.9fr_1.1fr]">

            <section class="border-b border-line px-5 py-12 sm:px-8 sm:py-16 lg:border-b-0 lg:border-r lg:px-12 lg:py-20 dark:border-darkLine">

                <div class="max-w-md">

                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.18em] text-sage dark:text-[#91a493]">
                        <span class="h-1.5 w-1.5 rounded-full bg-sage dark:bg-[#91a493]"></span>
                        Teacher access
                    </div>

                    <h1 class="mt-6 font-display text-[40px] font-extrabold leading-[1.04] tracking-[-0.055em] text-ink dark:text-white sm:text-[48px]">
                        Understand your
                        <span class="text-sage dark:text-[#91a493]">classroom better.</span>
                    </h1>

                    <p class="mt-6 max-w-sm text-[14px] leading-7 text-muted dark:text-gray-400">
                        Access student information, behavioral data, connected devices, and learning activities from your teacher portal.
                    </p>

                    <div class="mt-10 space-y-5 border-t border-line pt-7 dark:border-darkLine">

                        <div class="flex gap-3">
                            <div class="mt-0.5 text-sage dark:text-[#91a493]">
                                <i data-lucide="users" class="h-4 w-4"></i>
                            </div>

                            <div>
                                <p class="text-[13px] font-semibold text-ink dark:text-white">
                                    Student information
                                </p>

                                <p class="mt-1 text-[12px] leading-5 text-muted dark:text-gray-500">
                                    View and manage the students assigned to your classroom.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-3">
                            <div class="mt-0.5 text-sage dark:text-[#91a493]">
                                <i data-lucide="activity" class="h-4 w-4"></i>
                            </div>

                            <div>
                                <p class="text-[13px] font-semibold text-ink dark:text-white">
                                    Behavioral monitoring
                                </p>

                                <p class="mt-1 text-[12px] leading-5 text-muted dark:text-gray-500">
                                    Review behavioral information to better understand classroom activity.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-3">
                            <div class="mt-0.5 text-sage dark:text-[#91a493]">
                                <i data-lucide="book-open" class="h-4 w-4"></i>
                            </div>

                            <div>
                                <p class="text-[13px] font-semibold text-ink dark:text-white">
                                    Learning activities
                                </p>

                                <p class="mt-1 text-[12px] leading-5 text-muted dark:text-gray-500">
                                    Assign and manage learning activities for your students.
                                </p>
                            </div>
                        </div>

                    </div>

                </div>

            </section>

            <section class="flex items-start justify-center px-4 py-10 sm:px-8 sm:py-14 lg:items-center lg:px-14">

                <div class="w-full max-w-[500px]">

                    <div class="mb-6 flex items-center justify-between">

                        <div>
                            <p
                                id="formEyebrow"
                                class="text-[10px] font-bold uppercase tracking-[0.16em] text-sage dark:text-[#91a493]"
                            >
                                Teacher
                            </p>

                            <h2
                                id="formTitle"
                                class="mt-2 font-display text-[28px] font-bold tracking-[-0.04em] text-ink dark:text-white sm:text-[31px]"
                            >
                                Sign in
                            </h2>
                        </div>

                        <div class="flex h-10 w-10 items-center justify-center rounded-xl border border-line text-muted dark:border-darkLine dark:text-gray-500">
                            <i id="formIcon" data-lucide="presentation" class="h-[18px] w-[18px]"></i>
                        </div>

                    </div>

                    <div class="rounded-2xl border border-line bg-white p-5 sm:p-7 dark:border-darkLine dark:bg-darkSurface">

                        <?php if (!empty($authMsg) && $authForm === 'login'): ?>
                            <div class="mb-5 rounded-xl border border-line bg-paper px-4 py-3 text-[12px] leading-5 text-muted dark:border-darkLine dark:bg-darkBg dark:text-gray-400">
                                <?= htmlspecialchars($authMsg) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($authMsg) && $authForm === 'register'): ?>
                            <div class="mb-5 rounded-xl border border-line bg-paper px-4 py-3 text-[12px] leading-5 text-muted dark:border-darkLine dark:bg-darkBg dark:text-gray-400">
                                <?= htmlspecialchars($authMsg) ?>
                            </div>
                        <?php endif; ?>

                        <form
                            id="loginPanel"
                            method="POST"
                            action="teacher_login.php?action=login"
                            class="<?= ($authForm ?? 'login') === 'register' ? 'hidden' : '' ?>"
                        >

                            <div class="space-y-5">

                                <div>
                                    <label
                                        for="loginEmail"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Email address
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="mail"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="loginEmail"
                                            type="email"
                                            name="email"
                                            placeholder="you@example.com"
                                            autocomplete="email"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-12 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                    </div>
                                </div>

                                <div>

                                    <label
                                        for="loginPassword"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Password
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="lock"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="loginPassword"
                                            type="password"
                                            name="password"
                                            placeholder="Enter your password"
                                            autocomplete="current-password"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-12 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                        <button
                                            type="button"
                                            class="password-toggle absolute right-3 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-muted transition hover:bg-black/[0.04] hover:text-ink dark:text-gray-500 dark:hover:bg-white/[0.05] dark:hover:text-white"
                                            data-target="loginPassword"
                                            aria-label="Show password"
                                        >
                                            <i data-lucide="eye" class="eye-show h-4 w-4"></i>
                                            <i data-lucide="eye-off" class="eye-hide hidden h-4 w-4"></i>
                                        </button>

                                    </div>

                                    <p class="mt-2 text-[11px] leading-5 text-muted dark:text-gray-600">
                                        Password reset: contact your administrator.
                                    </p>

                                </div>

                            </div>

                            <button
                                type="submit"
                                class="mt-7 flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-ink text-[13px] font-semibold text-white transition hover:bg-sageDark dark:bg-white dark:text-ink dark:hover:bg-gray-200"
                            >
                                <i data-lucide="log-in" class="h-4 w-4"></i>
                                Sign In
                            </button>

                            <div class="mt-6 flex flex-col items-center justify-between gap-3 border-t border-line pt-5 text-center sm:flex-row sm:text-left dark:border-darkLine">

                                <span class="text-[12px] text-muted dark:text-gray-500">
                                    Don't have an account?
                                </span>

                                <button
                                    type="button"
                                    id="toSignup"
                                    class="text-[12px] font-semibold text-sage transition hover:underline dark:text-[#91a493]"
                                >
                                    Create account
                                </button>

                            </div>

                        </form>

                        <form
                            id="registerPanel"
                            method="POST"
                            action="teacher_login.php?action=register"
                            class="<?= ($authForm ?? 'login') === 'register' ? '' : 'hidden' ?>"
                        >

                            <div class="space-y-5">

                                <div>
                                    <label
                                        for="registerName"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Full name
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="user"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="registerName"
                                            type="text"
                                            name="full_name"
                                            placeholder="Your full name"
                                            autocomplete="name"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-4 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                    </div>
                                </div>

                                <div>
                                    <label
                                        for="registerEmail"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Email address
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="mail"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="registerEmail"
                                            type="email"
                                            name="email"
                                            placeholder="you@example.com"
                                            autocomplete="email"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-4 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                    </div>
                                </div>

                                <div>

                                    <label
                                        for="registerPassword"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Password
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="lock"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="registerPassword"
                                            type="password"
                                            name="password"
                                            placeholder="Minimum 6 characters"
                                            autocomplete="new-password"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-12 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                        <button
                                            type="button"
                                            class="password-toggle absolute right-3 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-muted transition hover:bg-black/[0.04] hover:text-ink dark:text-gray-500 dark:hover:bg-white/[0.05] dark:hover:text-white"
                                            data-target="registerPassword"
                                            aria-label="Show password"
                                        >
                                            <i data-lucide="eye" class="eye-show h-4 w-4"></i>
                                            <i data-lucide="eye-off" class="eye-hide hidden h-4 w-4"></i>
                                        </button>

                                    </div>

                                </div>

                                <div>

                                    <label
                                        for="registerPasswordConfirm"
                                        class="mb-2 block text-[11px] font-semibold uppercase tracking-[0.1em] text-muted dark:text-gray-500"
                                    >
                                        Confirm password
                                    </label>

                                    <div class="relative">

                                        <i
                                            data-lucide="lock"
                                            class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted dark:text-gray-500"
                                        ></i>

                                        <input
                                            id="registerPasswordConfirm"
                                            type="password"
                                            name="password_confirm"
                                            placeholder="Repeat your password"
                                            autocomplete="new-password"
                                            required
                                            class="h-12 w-full rounded-xl border border-line bg-paper pl-11 pr-12 text-[13px] text-ink outline-none transition placeholder:text-gray-400 focus:border-sage focus:ring-2 focus:ring-sage/10 dark:border-darkLine dark:bg-darkBg dark:text-white dark:placeholder:text-gray-600 dark:focus:border-[#91a493] dark:focus:ring-[#91a493]/10"
                                        >

                                        <button
                                            type="button"
                                            class="password-toggle absolute right-3 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-muted transition hover:bg-black/[0.04] hover:text-ink dark:text-gray-500 dark:hover:bg-white/[0.05] dark:hover:text-white"
                                            data-target="registerPasswordConfirm"
                                            aria-label="Show password"
                                        >
                                            <i data-lucide="eye" class="eye-show h-4 w-4"></i>
                                            <i data-lucide="eye-off" class="eye-hide hidden h-4 w-4"></i>
                                        </button>

                                    </div>

                                </div>

                            </div>

                            <button
                                type="submit"
                                class="mt-7 flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-ink text-[13px] font-semibold text-white transition hover:bg-sageDark dark:bg-white dark:text-ink dark:hover:bg-gray-200"
                            >
                                <i data-lucide="user-plus" class="h-4 w-4"></i>
                                Create Account
                            </button>

                            <div class="mt-6 flex flex-col items-center justify-between gap-3 border-t border-line pt-5 text-center sm:flex-row sm:text-left dark:border-darkLine">

                                <span class="text-[12px] text-muted dark:text-gray-500">
                                    Already have an account?
                                </span>

                                <button
                                    type="button"
                                    id="toLogin"
                                    class="text-[12px] font-semibold text-sage transition hover:underline dark:text-[#91a493]"
                                >
                                    Back to sign in
                                </button>

                            </div>

                        </form>

                    </div>

                    <div class="mt-5 flex flex-col items-center justify-between gap-2 text-[10px] text-muted dark:text-gray-600 sm:flex-row">
                        <span>SMART CARE SLTC Research University</span>
                        <span>Authorized teacher access</span>
                    </div>

                </div>

            </section>

        </div>

    </main>

    <script>
        const root = document.documentElement;

        const themeToggle = document.getElementById('themeToggle');
        const sunIcon = document.getElementById('sunIcon');
        const moonIcon = document.getElementById('moonIcon');

        const loginPanel = document.getElementById('loginPanel');
        const registerPanel = document.getElementById('registerPanel');

        const toSignup = document.getElementById('toSignup');
        const toLogin = document.getElementById('toLogin');

        const formEyebrow = document.getElementById('formEyebrow');
        const formTitle = document.getElementById('formTitle');
        const formIcon = document.getElementById('formIcon');

        function updateThemeIcon() {
            const dark = root.classList.contains('dark');

            sunIcon.classList.toggle('hidden', dark);
            moonIcon.classList.toggle('hidden', !dark);
        }

        themeToggle.addEventListener('click', () => {
            const dark = root.classList.toggle('dark');

            localStorage.setItem(
                'smartcare_theme',
                dark ? 'dark' : 'light'
            );

            updateThemeIcon();
        });

        function openRegister() {
            loginPanel.classList.add('hidden');
            registerPanel.classList.remove('hidden');

            formEyebrow.textContent = 'New teacher';
            formTitle.textContent = 'Create account';
            formIcon.setAttribute('data-lucide', 'user-plus');

            lucide.createIcons();
        }

        function openLogin() {
            registerPanel.classList.add('hidden');
            loginPanel.classList.remove('hidden');

            formEyebrow.textContent = 'Teacher';
            formTitle.textContent = 'Sign in';
            formIcon.setAttribute('data-lucide', 'presentation');

            lucide.createIcons();
        }

        toSignup.addEventListener('click', openRegister);
        toLogin.addEventListener('click', openLogin);

        document.querySelectorAll('.password-toggle').forEach(button => {

            button.addEventListener('click', () => {

                const input = document.getElementById(
                    button.getAttribute('data-target')
                );

                if (!input) return;

                const isHidden = input.type === 'password';

                input.type = isHidden ? 'text' : 'password';

                const showIcon = button.querySelector('.eye-show');
                const hideIcon = button.querySelector('.eye-hide');

                showIcon.classList.toggle('hidden', isHidden);
                hideIcon.classList.toggle('hidden', !isHidden);

                button.setAttribute(
                    'aria-label',
                    isHidden ? 'Hide password' : 'Show password'
                );
            });

        });

        <?php if (($authForm ?? 'login') === 'register'): ?>
        openRegister();
        <?php endif; ?>

        updateThemeIcon();
        lucide.createIcons();
    </script>

</body>
</html>