<?php
session_start();

if (!empty($_SESSION['admin_id'])) {
    header('Location: admin/admin_dashboard.php');
    exit;
}

if (!empty($_SESSION['teacher_id'])) {
    header('Location: teacher/teacher_dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMART CARE — Behavioral Monitoring System</title>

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
                        darkSurface: '#181b18',
                        darkLine: '#2c302c',
                        sage: '#647565',
                        sageDark: '#536254'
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
            const savedTheme = localStorage.getItem('smartcare_theme');

            if (
                savedTheme === 'dark' ||
                (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches)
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

    <style>
        html {
            color-scheme: light;
        }

        html.dark {
            color-scheme: dark;
        }

        body {
            font-family: 'Inter', sans-serif;
        }

        .display-font {
            font-family: 'Manrope', sans-serif;
        }

        .grid-pattern {
            background-image:
                linear-gradient(rgba(110, 117, 110, 0.08) 1px, transparent 1px),
                linear-gradient(90deg, rgba(110, 117, 110, 0.08) 1px, transparent 1px);
            background-size: 28px 28px;
        }

        .dark .grid-pattern {
            background-image:
                linear-gradient(rgba(255, 255, 255, 0.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
        }
    </style>
</head>

<body class="min-h-screen overflow-x-hidden bg-paper text-ink antialiased transition-colors duration-200 dark:bg-darkBg dark:text-white">

    <header class="border-b border-line bg-white dark:border-darkLine dark:bg-darkBg">
        <div class="mx-auto flex h-[72px] max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">

            <a href="index.php" class="flex min-w-0 items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ink text-white dark:bg-white dark:text-ink">
                    <i data-lucide="brain" class="h-5 w-5"></i>
                </div>

                <div class="min-w-0">
                    <div class="display-font truncate text-[15px] font-extrabold tracking-[-0.03em] sm:text-[16px]">
                        SMART CARE
                    </div>

                    <div class="mt-0.5 truncate text-[9px] font-semibold uppercase tracking-[0.14em] text-muted dark:text-gray-500 sm:text-[10px]">
                        Behavioral Monitoring
                    </div>
                </div>
            </a>

            <div class="flex items-center gap-2 sm:gap-3">

                <a
                    href="teacher/teacher_login.php"
                    class="hidden rounded-lg px-3 py-2 text-[13px] font-semibold text-muted transition hover:bg-black/[0.04] hover:text-ink sm:inline-flex dark:text-gray-400 dark:hover:bg-white/[0.05] dark:hover:text-white"
                >
                    Teacher Login
                </a>

                <a
                    href="admin/admin_login.php"
                    class="inline-flex items-center gap-2 rounded-lg bg-ink px-3.5 py-2.5 text-[12px] font-semibold text-white transition hover:bg-sageDark sm:px-4 sm:text-[13px] dark:bg-white dark:text-ink dark:hover:bg-gray-200"
                >
                    <i data-lucide="lock" class="h-3.5 w-3.5"></i>
                    <span class="hidden sm:inline">Admin Login</span>
                    <span class="sm:hidden">Admin</span>
                </a>

                <button
                    id="themeToggle"
                    type="button"
                    aria-label="Toggle theme"
                    class="flex h-10 w-10 items-center justify-center rounded-lg border border-line bg-white text-muted transition hover:border-gray-400 hover:text-ink dark:border-darkLine dark:bg-darkSurface dark:text-gray-400 dark:hover:border-gray-500 dark:hover:text-white"
                >
                    <i data-lucide="sun" id="sunIcon" class="h-4 w-4"></i>
                    <i data-lucide="moon" id="moonIcon" class="hidden h-4 w-4"></i>
                </button>

            </div>
        </div>
    </header>

    <main>

        <section class="border-b border-line bg-paper dark:border-darkLine dark:bg-darkBg">
            <div class="mx-auto grid max-w-7xl grid-cols-1 lg:grid-cols-[1.08fr_.92fr]">

                <div class="flex min-w-0 flex-col justify-center px-4 py-14 sm:px-6 sm:py-16 lg:border-r lg:border-line lg:px-10 lg:py-20 dark:lg:border-darkLine xl:px-14">

                    <div class="max-w-2xl">

                        <div class="mb-6 flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.18em] text-sage dark:text-[#91a493] sm:text-[11px]">
                            <span class="h-1.5 w-1.5 rounded-full bg-sage dark:bg-[#91a493]"></span>
                            SMART CARE
                        </div>

                        <h1 class="display-font text-[40px] font-extrabold leading-[1.04] tracking-[-0.05em] text-ink dark:text-white sm:text-[52px] lg:text-[62px] xl:text-[68px]">
                            Better classroom
                            <span class="text-sage dark:text-[#91a493]">understanding.</span>
                        </h1>

                        <p class="mt-6 max-w-xl text-[15px] leading-7 text-muted dark:text-gray-400 sm:text-[16px]">
                            A behavioral monitoring system designed to help teachers understand classroom behavior, manage connected devices, and respond to students more effectively.
                        </p>

                        <div class="mt-9">

                            <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted dark:text-gray-500">
                                    System access
                                </p>

                                <p class="text-[11px] text-muted dark:text-gray-500">
                                    Choose your portal
                                </p>
                            </div>

                            <div class="space-y-3">

                                <a
                                    href="admin/admin_login.php"
                                    class="group flex w-full items-center justify-between gap-4 rounded-2xl border border-line bg-white p-4 transition duration-200 hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-sm dark:border-darkLine dark:bg-darkSurface dark:hover:border-gray-600 sm:p-5"
                                >
                                    <div class="flex min-w-0 items-center gap-4">

                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-ink text-white dark:bg-white dark:text-ink">
                                            <i data-lucide="shield-check" class="h-5 w-5"></i>
                                        </div>

                                        <div class="min-w-0">
                                            <h2 class="text-[14px] font-bold text-ink dark:text-white sm:text-[15px]">
                                                Administrator
                                            </h2>

                                            <p class="mt-1 text-[11px] leading-5 text-muted dark:text-gray-500 sm:text-[12px]">
                                                Manage teachers, students, devices and system settings.
                                            </p>
                                        </div>

                                    </div>

                                    <i data-lucide="arrow-up-right" class="h-5 w-5 shrink-0 text-muted transition duration-200 group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-ink dark:text-gray-500 dark:group-hover:text-white"></i>
                                </a>

                                <a
                                    href="teacher/teacher_login.php"
                                    class="group flex w-full items-center justify-between gap-4 rounded-2xl border border-line bg-white p-4 transition duration-200 hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-sm dark:border-darkLine dark:bg-darkSurface dark:hover:border-gray-600 sm:p-5"
                                >
                                    <div class="flex min-w-0 items-center gap-4">

                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#ecefea] text-ink dark:bg-[#252a25] dark:text-white">
                                            <i data-lucide="presentation" class="h-5 w-5"></i>
                                        </div>

                                        <div class="min-w-0">
                                            <h2 class="text-[14px] font-bold text-ink dark:text-white sm:text-[15px]">
                                                Teacher
                                            </h2>

                                            <p class="mt-1 text-[11px] leading-5 text-muted dark:text-gray-500 sm:text-[12px]">
                                                View student data, manage devices and learning activities.
                                            </p>
                                        </div>

                                    </div>

                                    <i data-lucide="arrow-up-right" class="h-5 w-5 shrink-0 text-muted transition duration-200 group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-ink dark:text-gray-500 dark:group-hover:text-white"></i>
                                </a>

                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative overflow-hidden bg-[#eef0eb] px-4 py-12 sm:px-6 sm:py-16 lg:min-h-[680px] lg:px-10 lg:py-20 xl:px-14 dark:bg-[#151815]">

                    <div class="grid-pattern absolute inset-0"></div>

                    <div class="relative flex h-full items-center justify-center">

                        <div class="w-full max-w-lg rounded-3xl border border-[#d5d8d2] bg-white p-5 shadow-[0_10px_40px_rgba(0,0,0,0.04)] sm:p-7 lg:p-8 dark:border-darkLine dark:bg-darkSurface dark:shadow-none">

                            <div class="flex items-start justify-between gap-4 border-b border-line pb-6 dark:border-darkLine">

                                <div class="min-w-0">
                                    <p class="text-[10px] font-bold uppercase tracking-[0.17em] text-sage dark:text-[#91a493]">
                                        About the system
                                    </p>

                                    <h2 class="display-font mt-3 text-[23px] font-bold leading-tight tracking-[-0.04em] text-ink dark:text-white sm:text-[27px]">
                                        Built around the classroom.
                                    </h2>
                                </div>

                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line text-sage dark:border-darkLine dark:text-[#91a493]">
                                    <i data-lucide="activity" class="h-5 w-5"></i>
                                </div>

                            </div>

                            <div class="divide-y divide-line dark:divide-darkLine">

                                <div class="flex gap-4 py-5">
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f0f1ed] text-muted dark:bg-[#222622] dark:text-gray-400">
                                        <i data-lucide="radio" class="h-4 w-4"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                            Connected sensors
                                        </h3>

                                        <p class="mt-1.5 text-[12px] leading-5 text-muted dark:text-gray-500">
                                            Collect classroom movement and device data through the connected hardware system.
                                        </p>
                                    </div>
                                </div>

                                <div class="flex gap-4 py-5">
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f0f1ed] text-muted dark:bg-[#222622] dark:text-gray-400">
                                        <i data-lucide="bar-chart-3" class="h-4 w-4"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                            Behavioral data
                                        </h3>

                                        <p class="mt-1.5 text-[12px] leading-5 text-muted dark:text-gray-500">
                                            Give teachers a clearer view of patterns that can support day-to-day classroom decisions.
                                        </p>
                                    </div>
                                </div>

                                <div class="flex gap-4 py-5">
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f0f1ed] text-muted dark:bg-[#222622] dark:text-gray-400">
                                        <i data-lucide="bell-ring" class="h-4 w-4"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                            Timely alerts
                                        </h3>

                                        <p class="mt-1.5 text-[12px] leading-5 text-muted dark:text-gray-500">
                                            Important events can be surfaced so teachers can act without constantly checking the system.
                                        </p>
                                    </div>
                                </div>

                                <div class="flex gap-4 py-5">
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f0f1ed] text-muted dark:bg-[#222622] dark:text-gray-400">
                                        <i data-lucide="lock-keyhole" class="h-4 w-4"></i>
                                    </div>

                                    <div class="min-w-0">
                                        <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                            Controlled access
                                        </h3>

                                        <p class="mt-1.5 text-[12px] leading-5 text-muted dark:text-gray-500">
                                            Dedicated administrator and teacher access keeps system responsibilities clearly defined.
                                        </p>
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <section class="border-b border-line bg-white dark:border-darkLine dark:bg-darkBg">

            <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-10 lg:py-16">

                <div class="grid grid-cols-1 gap-10 lg:grid-cols-[0.75fr_1.25fr] lg:gap-16">

                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.17em] text-sage dark:text-[#91a493]">
                            System capabilities
                        </p>

                        <h2 class="display-font mt-3 max-w-md text-[27px] font-bold leading-tight tracking-[-0.04em] text-ink dark:text-white sm:text-[31px]">
                            Focused on useful classroom information.
                        </h2>
                    </div>

                    <div class="grid grid-cols-1 border-t border-line sm:grid-cols-2 dark:border-darkLine">

                        <div class="border-b border-line py-6 sm:border-r sm:pr-7 dark:border-darkLine">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f0f1ed] text-sage dark:bg-[#222622] dark:text-[#91a493]">
                                    <i data-lucide="cpu" class="h-4 w-4"></i>
                                </div>

                                <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                    MPU6050 sensors
                                </h3>
                            </div>

                            <p class="mt-3 text-[12px] leading-6 text-muted dark:text-gray-500">
                                Motion sensing hardware for collecting relevant movement data.
                            </p>
                        </div>

                        <div class="border-b border-line py-6 sm:pl-7 dark:border-darkLine">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f0f1ed] text-sage dark:bg-[#222622] dark:text-[#91a493]">
                                    <i data-lucide="wifi" class="h-4 w-4"></i>
                                </div>

                                <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                    ESP32 connectivity
                                </h3>
                            </div>

                            <p class="mt-3 text-[12px] leading-6 text-muted dark:text-gray-500">
                                Connected hardware communicating with the central system.
                            </p>
                        </div>

                        <div class="border-b border-line py-6 sm:border-b-0 sm:border-r sm:pr-7 dark:border-darkLine">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f0f1ed] text-sage dark:bg-[#222622] dark:text-[#91a493]">
                                    <i data-lucide="chart-no-axes-combined" class="h-4 w-4"></i>
                                </div>

                                <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                    Real-time information
                                </h3>
                            </div>

                            <p class="mt-3 text-[12px] leading-6 text-muted dark:text-gray-500">
                                Review current classroom information without unnecessary interface clutter.
                            </p>
                        </div>

                        <div class="py-6 sm:pl-7">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f0f1ed] text-sage dark:bg-[#222622] dark:text-[#91a493]">
                                    <i data-lucide="shield" class="h-4 w-4"></i>
                                </div>

                                <h3 class="text-[13px] font-semibold text-ink dark:text-white">
                                    Secure access
                                </h3>
                            </div>

                            <p class="mt-3 text-[12px] leading-6 text-muted dark:text-gray-500">
                                Dedicated administrator and teacher entry points for controlled access.
                            </p>
                        </div>

                    </div>
                </div>
            </div>
        </section>

    </main>

    <footer class="bg-paper dark:bg-darkBg">
        <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-7 sm:px-6 md:flex-row md:items-center md:justify-between lg:px-10">

            <div>
                <p class="text-[13px] font-bold text-ink dark:text-white">
                    SMART CARE
                </p>

                <p class="mt-1 text-[11px] text-muted dark:text-gray-500">
                    IoT Behavioral Monitoring System
                </p>
            </div>

            <p class="text-[11px] leading-5 text-muted dark:text-gray-500 md:text-right">
                &copy; <?= date('Y') ?> SMART CARE SLTC Research University.
                All rights reserved.
            </p>

        </div>
    </footer>
<script>
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');
    const sunIcon = document.getElementById('sunIcon');
    const moonIcon = document.getElementById('moonIcon');

    const savedTheme = localStorage.getItem('smartcare_theme');

    if (savedTheme === 'dark') {
        root.classList.add('dark');
    } else {
        root.classList.remove('dark');
        localStorage.setItem('smartcare_theme', 'light');
    }

    function updateThemeIcon() {
        const isDark = root.classList.contains('dark');

        sunIcon.classList.toggle('hidden', isDark);
        moonIcon.classList.toggle('hidden', !isDark);
    }

    toggle.addEventListener('click', () => {
        const isDark = root.classList.toggle('dark');

        localStorage.setItem(
            'smartcare_theme',
            isDark ? 'dark' : 'light'
        );

        updateThemeIcon();
    });

    updateThemeIcon();

    lucide.createIcons();
</script>

</body>
</html>