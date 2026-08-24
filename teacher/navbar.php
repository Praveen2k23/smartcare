<nav class="smart-nav" id="smartNav">

    <div class="smart-nav-inner">

        <a href="teacher_dashboard.php" class="smart-brand">
            <div class="smart-brand-icon">
                <i data-lucide="brain"></i>
            </div>

            <div class="smart-brand-copy">
                <div class="smart-brand-title">SMART CARE</div>
                <div class="smart-brand-subtitle">IoT Behavioral Monitoring</div>
            </div>
        </a>

        <div class="smart-desktop-nav">

            <a href="teacher_dashboard.php" class="smart-nav-link">
                <i data-lucide="house"></i>
                <span>Home</span>
            </a>

            <a href="about.php" class="smart-nav-link">
                <i data-lucide="info"></i>
                <span>About</span>
            </a>

            <a href="student_monitor.php" class="smart-nav-link">
                <i data-lucide="users"></i>
                <span>Monitor Students</span>
            </a>

            <a href="learning_activities.php" class="smart-nav-link">
                <i data-lucide="book-open-check"></i>
                <span>Learning Activities</span>
            </a>

            <a href="add-student.php" class="smart-nav-link">
                <i data-lucide="user-plus"></i>
                <span>Add Student</span>
            </a>

            <a href="device_setup.php" class="smart-nav-link">
                <i data-lucide="cpu"></i>
                <span>Device Setup</span>
            </a>

        </div>

        <div class="smart-nav-actions">

            <button
                class="smart-icon-btn"
                id="themeToggleBtn"
                type="button"
                title="Toggle Light/Dark Mode"
                aria-label="Toggle theme"
            >
                <i data-lucide="sun" class="theme-icon-sun"></i>
                <i data-lucide="moon" class="theme-icon-moon"></i>
            </button>

            <div class="smart-notification-wrap" id="notificationWrapper">

                <button
                    class="smart-icon-btn"
                    id="notificationBtn"
                    type="button"
                    title="Notifications"
                    aria-label="Notifications"
                >
                    <i data-lucide="bell"></i>
                    <span
                        class="smart-notification-badge"
                        id="navBadge"
                        style="display:none"
                    ></span>
                </button>

                <div class="smart-notification-panel" id="notificationPanel">

                    <div class="smart-notification-header">

                        <div class="smart-notification-heading">
                            <i data-lucide="bell"></i>
                            <span>Notifications</span>
                        </div>

                        <button
                            class="smart-notification-close"
                            id="notifCloseBtn"
                            type="button"
                            aria-label="Close notifications"
                        >
                            <i data-lucide="x"></i>
                        </button>

                    </div>

                    <div
                        class="smart-notification-body"
                        id="notifPanelBody"
                    >

                        <div class="smart-notification-empty">

                            <div class="smart-notification-empty-icon">
                                <i data-lucide="circle-check"></i>
                            </div>

                            <p>No alerts today</p>
                            <span>All students are doing great!</span>

                        </div>

                    </div>

                    <div class="smart-notification-footer">
                        <a href="student_monitor.php">
                            View all in Monitor
                            <i data-lucide="arrow-up-right"></i>
                        </a>
                    </div>

                </div>

            </div>

            <div class="smart-user">

                <div class="smart-avatar" id="navUserAvatar">T</div>

                <div class="smart-user-copy">
                    <div class="smart-user-name" id="navUserName">
                        Teacher
                    </div>

                    <div class="smart-user-role">
                        Teacher
                    </div>
                </div>

            </div>

            <a
                href="teacher_logout.php"
                class="smart-logout"
                onclick="return confirm('Are you sure you want to logout?')"
            >
                <i data-lucide="log-out"></i>
                <span>Logout</span>
            </a>

            <button
                type="button"
                class="smart-mobile-menu-btn"
                id="mobileMenuBtn"
                aria-label="Open menu"
                aria-expanded="false"
            >
                <i data-lucide="menu" class="mobile-menu-open"></i>
                <i data-lucide="x" class="mobile-menu-close"></i>
            </button>

        </div>

    </div>

</nav>

<div class="smart-mobile-overlay" id="mobileOverlay"></div>

<aside class="smart-mobile-drawer" id="mobileDrawer">

    <div class="smart-mobile-drawer-head">

        <div class="smart-mobile-account">

            <div class="smart-avatar" id="mobileNavAvatar">T</div>

            <div>
                <div class="smart-mobile-account-name" id="mobileNavUserName">
                    Teacher
                </div>

                <div class="smart-mobile-account-role">
                    Teacher
                </div>
            </div>

        </div>

        <button
            type="button"
            class="smart-mobile-drawer-close"
            id="mobileDrawerClose"
            aria-label="Close menu"
        >
            <i data-lucide="x"></i>
        </button>

    </div>

    <div class="smart-mobile-links">

        <a href="teacher_dashboard.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="house"></i>
            </span>
            <span>Home</span>
        </a>

        <a href="about.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="info"></i>
            </span>
            <span>About</span>
        </a>

        <a href="student_monitor.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="users"></i>
            </span>
            <span>Monitor Students</span>
        </a>

        <a href="learning_activities.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="book-open-check"></i>
            </span>
            <span>Learning Activities</span>
        </a>

        <a href="add-student.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="user-plus"></i>
            </span>
            <span>Add Student</span>
        </a>

        <a href="device_setup.php" class="smart-mobile-link">
            <span class="smart-mobile-link-icon">
                <i data-lucide="cpu"></i>
            </span>
            <span>Device Setup</span>
        </a>

    </div>

    <div class="smart-mobile-drawer-bottom">

        <button
            type="button"
            class="smart-mobile-option"
            id="mobileThemeBtn"
        >
            <span>
                <span class="smart-mobile-option-icon">
                    <i data-lucide="sun" class="mobile-theme-sun"></i>
                    <i data-lucide="moon" class="mobile-theme-moon"></i>
                </span>

                <span id="mobileThemeLabel">
                    Dark mode
                </span>
            </span>

            <i data-lucide="chevron-right"></i>
        </button>

        <a
            href="teacher_logout.php"
            class="smart-mobile-logout"
            onclick="return confirm('Are you sure you want to logout?')"
        >
            <span>
                <span class="smart-mobile-option-icon">
                    <i data-lucide="log-out"></i>
                </span>

                <span>Logout</span>
            </span>

            <i data-lucide="arrow-up-right"></i>
        </a>

    </div>

</aside>

<style>
    .smart-nav {
        position: sticky;
        top: 0;
        z-index: 1000;
        width: 100%;
        border-bottom: 1px solid #dedfd9;
        background: rgba(255,255,255,.96);
    }

    html.dark .smart-nav {
        border-color: #2d322d;
        background: rgba(17,19,17,.97);
    }

    .smart-nav-inner {
        width: 100%;
        max-width: 1320px;
        min-height: 72px;
        margin: 0 auto;
        padding: 10px 22px;
        display: flex;
        align-items: center;
        gap: 20px;
    }

    .smart-brand {
        display: flex;
        align-items: center;
        gap: 11px;
        flex-shrink: 0;
        text-decoration: none;
    }

    .smart-brand-icon {
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 11px;
        border: 1px solid #171918;
        background: #171918;
        color: #fff;
    }

    html.dark .smart-brand-icon {
        border-color: #fff;
        background: #fff;
        color: #171918;
    }

    .smart-brand-icon svg {
        width: 19px;
        height: 19px;
    }

    .smart-brand-copy {
        line-height: 1;
    }

    .smart-brand-title {
        color: #171918;
        font-family: 'Manrope', sans-serif;
        font-size: 16px;
        font-weight: 800;
        letter-spacing: -.035em;
    }

    html.dark .smart-brand-title {
        color: #fff;
    }

    .smart-brand-subtitle {
        margin-top: 4px;
        color: #818781;
        font-size: 8px;
        font-weight: 700;
        letter-spacing: .14em;
        text-transform: uppercase;
    }

    .smart-desktop-nav {
        display: flex;
        align-items: center;
        gap: 2px;
        min-width: 0;
        flex: 1;
    }

    .smart-nav-link {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 11px;
        border-radius: 9px;
        color: #70756f;
        text-decoration: none;
        white-space: nowrap;
        font-size: 11px;
        font-weight: 600;
        transition:
            color .18s ease,
            background .18s ease;
    }

    .smart-nav-link svg {
        width: 14px;
        height: 14px;
    }

    .smart-nav-link:hover {
        color: #171918;
        background: #f2f3ef;
    }

    .smart-nav-link.active {
        color: #171918;
        background: #ecefea;
    }

    html.dark .smart-nav-link {
        color: #7f877f;
    }

    html.dark .smart-nav-link:hover,
    html.dark .smart-nav-link.active {
        color: #fff;
        background: #222722;
    }

    .smart-nav-actions {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-shrink: 0;
    }

    .smart-icon-btn {
        position: relative;
        width: 38px;
        height: 38px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dedfd9;
        border-radius: 10px;
        background: #fff;
        color: #70756f;
        cursor: pointer;
        transition:
            border-color .18s ease,
            background .18s ease,
            color .18s ease;
    }

    .smart-icon-btn:hover {
        border-color: #bec3bc;
        background: #f8f8f6;
        color: #171918;
    }

    .smart-icon-btn svg {
        width: 16px;
        height: 16px;
    }

    html.dark .smart-icon-btn {
        border-color: #2d322d;
        background: #191c19;
        color: #7f877f;
    }

    html.dark .smart-icon-btn:hover {
        border-color: #484e48;
        background: #202420;
        color: #fff;
    }

    .theme-icon-moon {
        display: none;
    }

    html.dark .theme-icon-sun {
        display: none;
    }

    html.dark .theme-icon-moon {
        display: block;
    }

    .smart-notification-wrap {
        position: relative;
    }

    .smart-notification-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        min-width: 17px;
        height: 17px;
        padding: 0 4px;
        display: none;
        align-items: center;
        justify-content: center;
        border: 2px solid #fff;
        border-radius: 999px;
        background: #171918;
        color: #fff;
        font-size: 8px;
        font-weight: 700;
        line-height: 1;
    }

    html.dark .smart-notification-badge {
        border-color: #111311;
    }

    .smart-notification-panel {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: 350px;
        display: none;
        overflow: hidden;
        border: 1px solid #dedfd9;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 18px 45px rgba(0,0,0,.09);
    }

    .smart-notification-panel.open {
        display: block;
    }

    html.dark .smart-notification-panel {
        border-color: #2d322d;
        background: #191c19;
        box-shadow: 0 18px 45px rgba(0,0,0,.3);
    }

    .smart-notification-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 13px 14px;
        border-bottom: 1px solid #dedfd9;
    }

    html.dark .smart-notification-header {
        border-color: #2d322d;
    }

    .smart-notification-heading {
        display: flex;
        align-items: center;
        gap: 7px;
        color: #171918;
        font-size: 11px;
        font-weight: 700;
    }

    html.dark .smart-notification-heading {
        color: #fff;
    }

    .smart-notification-heading svg {
        width: 14px;
        height: 14px;
    }

    .smart-notification-close {
        width: 28px;
        height: 28px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dedfd9;
        border-radius: 8px;
        background: transparent;
        color: #70756f;
        cursor: pointer;
    }

    html.dark .smart-notification-close {
        border-color: #2d322d;
        color: #7f877f;
    }

    .smart-notification-close svg {
        width: 14px;
        height: 14px;
    }

    .smart-notification-body {
        max-height: 320px;
        overflow-y: auto;
    }

    .smart-notification-empty {
        padding: 32px 20px;
        text-align: center;
        color: #70756f;
    }

    .smart-notification-empty-icon {
        width: 40px;
        height: 40px;
        margin: 0 auto 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 11px;
        background: #f2f3ef;
        color: #647565;
    }

    html.dark .smart-notification-empty-icon {
        background: #111311;
        color: #91a493;
    }

    .smart-notification-empty-icon svg {
        width: 19px;
        height: 19px;
    }

    .smart-notification-empty p {
        margin: 0;
        color: #171918;
        font-size: 12px;
        font-weight: 700;
    }

    html.dark .smart-notification-empty p {
        color: #fff;
    }

    .smart-notification-empty span {
        display: block;
        margin-top: 4px;
        color: #929992;
        font-size: 10px;
    }

    .smart-notification-footer {
        padding: 12px 14px;
        border-top: 1px solid #dedfd9;
    }

    html.dark .smart-notification-footer {
        border-color: #2d322d;
    }

    .smart-notification-footer a {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        color: #647565;
        font-size: 11px;
        font-weight: 600;
        text-decoration: none;
    }

    html.dark .smart-notification-footer a {
        color: #91a493;
    }

    .smart-notification-footer svg {
        width: 13px;
        height: 13px;
    }

    .smart-user {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .smart-avatar {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 9px;
        background: #171918;
        color: #fff;
        font-size: 10px;
        font-weight: 700;
    }

    html.dark .smart-avatar {
        background: #fff;
        color: #171918;
    }

    .smart-user-copy {
        min-width: 0;
    }

    .smart-user-name {
        max-width: 92px;
        overflow: hidden;
        color: #171918;
        font-size: 10px;
        font-weight: 700;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .smart-user-role {
        margin-top: 2px;
        color: #9ba09b;
        font-size: 9px;
    }

    html.dark .smart-user-name {
        color: #fff;
    }

    .smart-logout {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 9px;
        border-radius: 8px;
        color: #70756f;
        text-decoration: none;
        font-size: 10px;
        font-weight: 600;
        transition:
            background .18s ease,
            color .18s ease;
    }

    .smart-logout svg {
        width: 15px;
        height: 15px;
    }

    .smart-logout:hover {
        background: #f2f3ef;
        color: #171918;
    }

    html.dark .smart-logout {
        color: #7f877f;
    }

    html.dark .smart-logout:hover {
        background: #222722;
        color: #fff;
    }

    .smart-mobile-menu-btn {
        display: none;
        width: 38px;
        height: 38px;
        align-items: center;
        justify-content: center;
        border: 1px solid #dedfd9;
        border-radius: 10px;
        background: #fff;
        color: #171918;
        cursor: pointer;
    }

    html.dark .smart-mobile-menu-btn {
        border-color: #2d322d;
        background: #191c19;
        color: #fff;
    }

    .smart-mobile-menu-btn svg {
        width: 17px;
        height: 17px;
    }

    .mobile-menu-close {
        display: none;
    }

    .smart-mobile-overlay {
        position: fixed;
        inset: 0;
        z-index: 1100;
        display: none;
        background: rgba(17,19,17,.28);
    }

    .smart-mobile-overlay.open {
        display: block;
    }

    .smart-mobile-drawer {
        position: fixed;
        top: 0;
        right: 0;
        bottom: 0;
        z-index: 1200;
        width: min(88vw, 360px);
        display: flex;
        flex-direction: column;
        border-left: 1px solid #dedfd9;
        background: #fff;
        transform: translateX(100%);
        transition: transform .24s ease;
        box-shadow: -18px 0 40px rgba(0,0,0,.08);
    }

    .smart-mobile-drawer.open {
        transform: translateX(0);
    }

    html.dark .smart-mobile-drawer {
        border-color: #2d322d;
        background: #191c19;
        box-shadow: -18px 0 40px rgba(0,0,0,.3);
    }

    .smart-mobile-drawer-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 20px 18px;
        border-bottom: 1px solid #dedfd9;
    }

    html.dark .smart-mobile-drawer-head {
        border-color: #2d322d;
    }

    .smart-mobile-account {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .smart-mobile-account-name {
        color: #171918;
        font-size: 12px;
        font-weight: 700;
    }

    .smart-mobile-account-role {
        margin-top: 2px;
        color: #9ba09b;
        font-size: 9px;
    }

    html.dark .smart-mobile-account-name {
        color: #fff;
    }

    .smart-mobile-drawer-close {
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dedfd9;
        border-radius: 9px;
        background: #fff;
        color: #70756f;
    }

    html.dark .smart-mobile-drawer-close {
        border-color: #2d322d;
        background: #111311;
        color: #7f877f;
    }

    .smart-mobile-drawer-close svg {
        width: 16px;
        height: 16px;
    }

    .smart-mobile-links {
        flex: 1;
        overflow-y: auto;
        padding: 12px;
    }

    .smart-mobile-link {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 4px;
        padding: 12px;
        border-radius: 11px;
        color: #70756f;
        text-decoration: none;
        font-size: 12px;
        font-weight: 600;
    }

    .smart-mobile-link:hover,
    .smart-mobile-link.active {
        background: #f1f2ee;
        color: #171918;
    }

    html.dark .smart-mobile-link {
        color: #7f877f;
    }

    html.dark .smart-mobile-link:hover,
    html.dark .smart-mobile-link.active {
        background: #222722;
        color: #fff;
    }

    .smart-mobile-link-icon {
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 9px;
        background: #f3f4f0;
        color: #647565;
    }

    html.dark .smart-mobile-link-icon {
        background: #111311;
        color: #91a493;
    }

    .smart-mobile-link-icon svg {
        width: 16px;
        height: 16px;
    }

    .smart-mobile-drawer-bottom {
        padding: 12px;
        border-top: 1px solid #dedfd9;
    }

    html.dark .smart-mobile-drawer-bottom {
        border-color: #2d322d;
    }

    .smart-mobile-option,
    .smart-mobile-logout {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px;
        border: 0;
        border-radius: 11px;
        background: transparent;
        color: #70756f;
        text-decoration: none;
        cursor: pointer;
        font: inherit;
        font-size: 12px;
        font-weight: 600;
    }

    .smart-mobile-option > span,
    .smart-mobile-logout > span {
        display: flex;
        align-items: center;
        gap: 11px;
    }

    .smart-mobile-option:hover,
    .smart-mobile-logout:hover {
        background: #f1f2ee;
        color: #171918;
    }

    html.dark .smart-mobile-option,
    html.dark .smart-mobile-logout {
        color: #7f877f;
    }

    html.dark .smart-mobile-option:hover,
    html.dark .smart-mobile-logout:hover {
        background: #222722;
        color: #fff;
    }

    .smart-mobile-option-icon {
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 9px;
        background: #f3f4f0;
        color: #647565;
    }

    html.dark .smart-mobile-option-icon {
        background: #111311;
        color: #91a493;
    }

    .smart-mobile-option-icon svg,
    .smart-mobile-option > svg,
    .smart-mobile-logout > svg {
        width: 16px;
        height: 16px;
    }

    .mobile-theme-moon {
        display: none;
    }

    html.dark .mobile-theme-sun {
        display: none;
    }

    html.dark .mobile-theme-moon {
        display: block;
    }

    @media (max-width: 1100px) {
        .smart-desktop-nav {
            display: none;
        }

        .smart-mobile-menu-btn {
            display: flex;
        }

        .smart-user-copy {
            display: none;
        }
    }

    @media (max-width: 640px) {
        .smart-nav-inner {
            min-height: 64px;
            padding: 8px 12px;
            gap: 8px;
        }

        .smart-brand-icon {
            width: 37px;
            height: 37px;
        }

        .smart-brand-title {
            font-size: 14px;
        }

        .smart-brand-subtitle {
            font-size: 7px;
        }

        .smart-nav-actions {
            margin-left: auto;
        }

        .smart-user {
            display: none;
        }

        .smart-logout {
            display: none;
        }

        .smart-notification-panel {
            position: fixed;
            top: 70px;
            right: 12px;
            left: 12px;
            width: auto;
        }
    }
</style>

<script>
(function(){
    var page = window.location.pathname.split('/').pop() || 'teacher_dashboard.php';

    document.querySelectorAll('.smart-nav-link, .smart-mobile-link').forEach(function(link){
        if (link.getAttribute('href') === page) {
            link.classList.add('active');
        }
    });

    var html = document.documentElement;
    var toggleBtn = document.getElementById('themeToggleBtn');
    var mobileThemeBtn = document.getElementById('mobileThemeBtn');
    var mobileThemeLabel = document.getElementById('mobileThemeLabel');

    var saved = localStorage.getItem('sc_theme');
    var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    var currentTheme = saved || (prefersDark ? 'dark' : 'light');

    function applyTheme(theme) {
        currentTheme = theme;

        html.setAttribute('data-theme', theme);
        html.classList.toggle('dark', theme === 'dark');

        localStorage.setItem('sc_theme', theme);
        localStorage.setItem('smartcare_theme', theme);

        if (toggleBtn) {
            toggleBtn.title =
                theme === 'dark'
                    ? 'Switch to Light Mode'
                    : 'Switch to Dark Mode';
        }

        if (mobileThemeLabel) {
            mobileThemeLabel.textContent =
                theme === 'dark'
                    ? 'Light mode'
                    : 'Dark mode';
        }

        if (typeof window.updateChartTheme === 'function') {
            window.updateChartTheme(theme);
        }
    }

    applyTheme(currentTheme);

    toggleBtn && toggleBtn.addEventListener('click', function(){
        applyTheme(currentTheme === 'dark' ? 'light' : 'dark');
    });

    mobileThemeBtn && mobileThemeBtn.addEventListener('click', function(){
        applyTheme(currentTheme === 'dark' ? 'light' : 'dark');
    });

    var notifBtn = document.getElementById('notificationBtn');
    var notifPanel = document.getElementById('notificationPanel');
    var notifClose = document.getElementById('notifCloseBtn');
    var notifWrap = document.getElementById('notificationWrapper');
    var badge = document.getElementById('navBadge');
    var panelBody = document.getElementById('notifPanelBody');

    var SEVERITY_ICON = {
        critical: 'octagon-alert',
        aggressive: 'octagon-alert',
        warning: 'triangle-alert',
        agitation: 'triangle-alert',
        info: 'info'
    };

    function paintBadge(count) {
        if (!badge) return;

        count = count || 0;

        badge.textContent =
            count > 0
                ? (count > 99 ? '99+' : count)
                : '';

        badge.style.display =
            count > 0
                ? 'flex'
                : 'none';
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function(c){
            return {
                '&':'&amp;',
                '<':'&lt;',
                '>':'&gt;',
                '"':'&quot;',
                "'":'&#39;'
            }[c];
        });
    }

    function paintPanel(alerts) {
        if (!panelBody) return;

        if (!alerts || !alerts.length) {

            panelBody.innerHTML =
                '<div class="smart-notification-empty">' +
                    '<div class="smart-notification-empty-icon">' +
                        '<i data-lucide="circle-check"></i>' +
                    '</div>' +
                    '<p>No alerts today</p>' +
                    '<span>All students are doing great!</span>' +
                '</div>';

        } else {

            panelBody.innerHTML = alerts.map(function(a){

                var icon =
                    SEVERITY_ICON[
                        (a.type || a.severity || '').toLowerCase()
                    ] || 'bell';

                return (
                    '<div class="notif-item' +
                        (a.is_read ? '' : ' unread') +
                    '">' +

                        '<div class="notif-item-icon">' +
                            '<i data-lucide="' + icon + '"></i>' +
                        '</div>' +

                        '<div class="notif-item-body">' +
                            '<strong>' +
                                escapeHtml(a.student_name) +
                            '</strong>' +

                            '<p>' +
                                escapeHtml(a.message) +
                            '</p>' +

                            '<span>' +
                                escapeHtml(a.time_ago) +
                            '</span>' +
                        '</div>' +

                    '</div>'
                );

            }).join('');
        }

        if (window.lucide) {
            lucide.createIcons();
        }
    }

    function refreshBadge() {

        if (window.notifPanelOpen) {
            return;
        }

        fetch(
            '../api/get_device_data.php?scope=alerts',
            {
                credentials: 'same-origin'
            }
        )
        .then(function(response){
            return response.json();
        })
        .then(function(json){

            if (json.status === 'ok') {
                paintBadge(json.unread);
                paintPanel(json.data);
            }

        })
        .catch(function(error){
            console.error(
                'SMART CARE | badge refresh failed:',
                error
            );
        });
    }

    window.refreshTeacherBadge = refreshBadge;

    refreshBadge();

    setInterval(refreshBadge, 15000);

    notifBtn && notifBtn.addEventListener('click', function(event){

        event.stopPropagation();

        notifPanel.classList.toggle('open');

        var isOpen =
            notifPanel.classList.contains('open');

        window.notifPanelOpen = isOpen;

        if (isOpen) {

            paintBadge(0);

            fetch(
                '../api/mark_alerts_read.php',
                {
                    method: 'POST',
                    credentials: 'same-origin'
                }
            )
            .then(function(response){

                if (!response.ok) {
                    throw new Error(
                        'mark_alerts_read failed: HTTP ' +
                        response.status
                    );
                }

                return response.json();
            })
            .then(function(data){

                if (data.status !== 'ok') {
                    console.error(
                        'SMART CARE | mark_alerts_read error:',
                        data.message
                    );

                    return;
                }

                paintBadge(
                    data.remaining_unread || 0
                );

                if (
                    typeof fetchDashboardStats === 'function'
                ) {
                    fetchDashboardStats();
                }

            })
            .catch(function(error){

                console.error(
                    'SMART CARE | mark_alerts_read request failed:',
                    error
                );

            });

        }

    });

    notifClose && notifClose.addEventListener('click', function(event){

        event.stopPropagation();

        notifPanel.classList.remove('open');

        window.notifPanelOpen = false;

        refreshBadge();

    });

    document.addEventListener('click', function(event){

        if (
            notifWrap &&
            !notifWrap.contains(event.target) &&
            notifPanel.classList.contains('open')
        ) {

            notifPanel.classList.remove('open');

            window.notifPanelOpen = false;

            refreshBadge();

        }

    });

    var mobileMenuBtn = document.getElementById('mobileMenuBtn');
    var mobileDrawer = document.getElementById('mobileDrawer');
    var mobileOverlay = document.getElementById('mobileOverlay');
    var mobileDrawerClose = document.getElementById('mobileDrawerClose');

    function openMobileMenu() {

        mobileDrawer.classList.add('open');
        mobileOverlay.classList.add('open');

        mobileMenuBtn.setAttribute(
            'aria-expanded',
            'true'
        );

        mobileMenuBtn
            .querySelector('.mobile-menu-open')
            .style.display = 'none';

        mobileMenuBtn
            .querySelector('.mobile-menu-close')
            .style.display = 'block';

        document.body.style.overflow = 'hidden';
    }

    function closeMobileMenu() {

        mobileDrawer.classList.remove('open');
        mobileOverlay.classList.remove('open');

        mobileMenuBtn.setAttribute(
            'aria-expanded',
            'false'
        );

        mobileMenuBtn
            .querySelector('.mobile-menu-open')
            .style.display = 'block';

        mobileMenuBtn
            .querySelector('.mobile-menu-close')
            .style.display = 'none';

        document.body.style.overflow = '';
    }

    mobileMenuBtn &&
    mobileMenuBtn.addEventListener(
        'click',
        function(){
            mobileDrawer.classList.contains('open')
                ? closeMobileMenu()
                : openMobileMenu();
        }
    );

    mobileDrawerClose &&
    mobileDrawerClose.addEventListener(
        'click',
        closeMobileMenu
    );

    mobileOverlay &&
    mobileOverlay.addEventListener(
        'click',
        closeMobileMenu
    );

    document
        .querySelectorAll('.smart-mobile-link')
        .forEach(function(link){

            link.addEventListener(
                'click',
                closeMobileMenu
            );

        });

    window.addEventListener('resize', function(){

        if (window.innerWidth > 1100) {
            closeMobileMenu();
        }

    });

    var teacherNameElement =
        document.getElementById('navUserName');

    var mobileTeacherName =
        document.getElementById('mobileNavUserName');

    var teacherAvatar =
        document.getElementById('navUserAvatar');

    var mobileTeacherAvatar =
        document.getElementById('mobileNavAvatar');

    if (teacherNameElement && teacherNameElement.textContent.trim()) {

        var teacherName =
            teacherNameElement.textContent.trim();

        if (mobileTeacherName) {
            mobileTeacherName.textContent = teacherName;
        }

        var initial =
            teacherName.charAt(0).toUpperCase();

        if (teacherAvatar) {
            teacherAvatar.textContent = initial;
        }

        if (mobileTeacherAvatar) {
            mobileTeacherAvatar.textContent = initial;
        }

    }

})();
</script>