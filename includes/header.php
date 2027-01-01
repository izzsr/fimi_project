<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == '443');

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$current_script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_path = in_array($current_dir, ['student', 'teacher', 'admin', 'status', 'api'], true) ? '../' : './';

$page_title = $page_title ?? 'FiMi (FitMind) | Cambridge Business & Commerce';
$page_layout = $page_layout ?? 'public'; // 'public' | 'auth' | 'student' | 'teacher' | 'admin'
$active_nav = $active_nav ?? '';

$is_logged_in = function_exists('fimi_is_logged_in')
    ? fimi_is_logged_in()
    : (!empty($_SESSION['user_id']) && !empty($_SESSION['role']));
$user_role = $_SESSION['role'] ?? '';
$user_name = $_SESSION['full_name'] ?? '';
$safe_base = e($base_path);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$logout_csrf_token = function_exists('fimi_csrf_token') ? fimi_csrf_token() : $_SESSION['csrf_token'];

$user_initials = fimi_initials($user_name !== '' ? $user_name : ($user_role !== '' ? $user_role : 'U'));
$is_portal_nav = $is_logged_in && (
    ($page_layout === 'student' && $user_role === 'Student') ||
    ($page_layout === 'teacher' && $user_role === 'Teacher') ||
    ($page_layout === 'admin' && $user_role === 'Admin')
);

$logo_fs_path = __DIR__ . '/../assets/images/logo.png';
$has_logo = is_file($logo_fs_path) && filesize($logo_fs_path) > 0;
$home_href = $safe_base . ($is_logged_in ? fimi_dashboard_path($user_role) : 'index.php');
$brand_sub_label = match ($page_layout) {
    'student' => 'Student',
    'teacher' => 'Teacher',
    'admin' => 'Admin',
    default => 'FitMind',
};
?>
<!DOCTYPE html>
<html lang="en" data-theme="light" data-accent="blue">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1a56db">
    <title><?php echo e($page_title); ?></title>
    <?php if ($has_logo): ?>
        <link rel="icon" type="image/png" href="<?php echo $safe_base; ?>assets/images/logo.png">
        <link rel="apple-touch-icon" href="<?php echo $safe_base; ?>assets/images/logo.png">
    <?php endif; ?>
    <script>
        (function() {
            try {
                var t = localStorage.getItem('fimi-theme');
                var theme = (t === 'dark' || t === 'light') ?
                    t :
                    (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
                var a = localStorage.getItem('fimi-accent');
                if (a && ['blue', 'emerald', 'violet', 'amber'].indexOf(a) !== -1) {
                    document.documentElement.setAttribute('data-accent', a);
                }
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) meta.setAttribute('content', theme === 'dark' ? '#0c111c' : '#1a56db');
            } catch (e) {}
        }());
    </script>
    <link rel="stylesheet" href="<?php echo $safe_base; ?>assets/css/style.css">
</head>

<body class="<?php echo $is_portal_nav ? 'has-bottom-nav' : ''; ?>">

    <!-- Hidden M3E Expressive Shape Library (objectBoundingBox SVG clipPaths) -->
    <svg class="m3e-svg-defs" aria-hidden="true" focusable="false">
        <defs>
            <clipPath id="m3e-shape-clover4" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0 C0.69,0 0.77,0.14 0.76,0.24 C0.86,0.23 1,0.31 1,0.5 C1,0.69 0.86,0.77 0.76,0.76 C0.77,0.86 0.69,1 0.5,1 C0.31,1 0.23,0.86 0.24,0.76 C0.14,0.77 0,0.69 0,0.5 C0,0.31 0.14,0.23 0.24,0.24 C0.23,0.14 0.31,0 0.5,0 Z" />
            </clipPath>
            <clipPath id="m3e-shape-cookie9" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0.02 C0.57,0.02 0.61,0.08 0.68,0.10 C0.75,0.12 0.81,0.10 0.86,0.16 C0.91,0.22 0.88,0.29 0.91,0.36 C0.94,0.43 0.99,0.47 0.98,0.55 C0.97,0.62 0.91,0.66 0.89,0.73 C0.86,0.80 0.87,0.87 0.81,0.91 C0.75,0.95 0.68,0.92 0.61,0.95 C0.54,0.98 0.46,0.98 0.39,0.95 C0.32,0.92 0.25,0.95 0.19,0.91 C0.13,0.87 0.14,0.80 0.11,0.73 C0.09,0.66 0.03,0.62 0.02,0.55 C0.01,0.47 0.06,0.43 0.09,0.36 C0.12,0.29 0.09,0.22 0.14,0.16 C0.19,0.10 0.25,0.12 0.32,0.10 C0.39,0.08 0.43,0.02 0.5,0.02 Z" />
            </clipPath>
            <clipPath id="m3e-shape-sunny" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0 L0.61,0.12 L0.77,0.06 L0.79,0.22 L0.95,0.25 L0.88,0.40 L1,0.50 L0.88,0.60 L0.95,0.75 L0.79,0.78 L0.77,0.94 L0.61,0.88 L0.50,1 L0.39,0.88 L0.23,0.94 L0.21,0.78 L0.05,0.75 L0.12,0.60 L0,0.50 L0.12,0.40 L0.05,0.25 L0.21,0.22 L0.23,0.06 L0.39,0.12 Z" />
            </clipPath>
            <clipPath id="m3e-shape-softburst" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0 C0.58,0.12 0.64,0.05 0.75,0.08 C0.81,0.18 0.90,0.19 0.92,0.29 C0.94,0.40 1,0.42 1,0.5 C1,0.58 0.94,0.60 0.92,0.71 C0.90,0.81 0.81,0.82 0.75,0.92 C0.64,0.95 0.58,0.88 0.5,1 C0.42,0.88 0.36,0.95 0.25,0.92 C0.19,0.82 0.10,0.81 0.08,0.71 C0.06,0.60 0,0.58 0,0.5 C0,0.42 0.06,0.40 0.08,0.29 C0.10,0.19 0.19,0.18 0.25,0.08 C0.36,0.05 0.42,0.12 0.5,0 Z" />
            </clipPath>
            <clipPath id="m3e-shape-flower" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0.02 C0.66,0.02 0.70,0.18 0.68,0.28 C0.78,0.22 0.94,0.22 0.98,0.38 C1.02,0.54 0.86,0.60 0.76,0.62 C0.85,0.70 0.88,0.86 0.75,0.95 C0.62,1.03 0.52,0.90 0.50,0.80 C0.48,0.90 0.38,1.03 0.25,0.95 C0.12,0.86 0.15,0.70 0.24,0.62 C0.14,0.60 -0.02,0.54 0.02,0.38 C0.06,0.22 0.22,0.22 0.32,0.28 C0.30,0.18 0.34,0.02 0.5,0.02 Z" />
            </clipPath>
            <clipPath id="m3e-shape-arch" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0 C0.82,0 1,0.22 1,0.54 L1,0.86 C1,0.94 0.94,1 0.86,1 L0.14,1 C0.06,1 0,0.94 0,0.86 L0,0.54 C0,0.22 0.18,0 0.5,0 Z" />
            </clipPath>
            <clipPath id="m3e-shape-gem" clipPathUnits="objectBoundingBox">
                <path d="M0.5,0.02 C0.56,0.02 0.62,0.05 0.66,0.10 L0.93,0.40 C0.99,0.46 0.99,0.54 0.93,0.60 L0.66,0.90 C0.62,0.95 0.56,0.98 0.50,0.98 C0.44,0.98 0.38,0.95 0.34,0.90 L0.07,0.60 C0.01,0.54 0.01,0.46 0.07,0.40 L0.34,0.10 C0.38,0.05 0.44,0.02 0.50,0.02 Z" />
            </clipPath>
        </defs>
    </svg>

    <a class="skip-link" href="#main-content">Skip to main content</a>

    <header class="site-header" id="siteHeader">
        <div class="container">
            <nav class="navbar" aria-label="Primary navigation">
                <a href="<?php echo $home_href; ?>" class="brand-link">
                    <span class="brand-icon" aria-hidden="true">
                        <?php if ($has_logo): ?>
                            <img src="<?php echo $safe_base; ?>assets/images/logo.png" alt="">
                        <?php else: ?>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                            </svg>
                        <?php endif; ?>
                    </span>
                    <span class="brand-text">
                        <span class="brand-name">FiMi</span>
                        <span class="brand-sub"><?php echo e($brand_sub_label); ?></span>
                    </span>
                </a>

                <?php if ($page_layout === 'auth'): ?>
                    <div class="nav-back-wrap">
                        <a href="<?php echo $safe_base; ?>index.php" class="nav-back-link">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="19" y1="12" x2="5" y2="12" />
                                <polyline points="12 19 5 12 12 5" />
                            </svg>
                            <span>Back to Home</span>
                        </a>
                    </div>
                <?php elseif ($page_layout === 'student'): ?>
                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>student/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>" <?php echo $active_nav === 'dashboard' ? 'aria-current="page"' : ''; ?>>Dashboard</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/view_notes.php" class="<?php echo $active_nav === 'notes' ? 'active' : ''; ?>" <?php echo $active_nav === 'notes' ? 'aria-current="page"' : ''; ?>>Notes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/take_quiz.php" class="<?php echo $active_nav === 'quizzes' ? 'active' : ''; ?>" <?php echo $active_nav === 'quizzes' ? 'aria-current="page"' : ''; ?>>Quizzes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/progress_history.php" class="<?php echo $active_nav === 'results' ? 'active' : ''; ?>" <?php echo $active_nav === 'results' ? 'aria-current="page"' : ''; ?>>Results</a></li>
                    </ul>
                <?php elseif ($page_layout === 'teacher'): ?>
                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>teacher/dashboard.php" class="<?php echo $current_script === 'dashboard.php' ? 'active' : ''; ?>" <?php echo $current_script === 'dashboard.php' ? 'aria-current="page"' : ''; ?>>Overview</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/manage_notes.php" class="<?php echo $current_script === 'manage_notes.php' ? 'active' : ''; ?>" <?php echo $current_script === 'manage_notes.php' ? 'aria-current="page"' : ''; ?>>Notes</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/manage_questions.php" class="<?php echo $current_script === 'manage_questions.php' ? 'active' : ''; ?>" <?php echo $current_script === 'manage_questions.php' ? 'aria-current="page"' : ''; ?>>Questions</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/student_logs.php" class="<?php echo $current_script === 'student_logs.php' ? 'active' : ''; ?>" <?php echo $current_script === 'student_logs.php' ? 'aria-current="page"' : ''; ?>>Logs</a></li>
                    </ul>
                <?php elseif ($page_layout === 'admin'): ?>
                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>admin/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>" <?php echo $active_nav === 'dashboard' ? 'aria-current="page"' : ''; ?>>Overview</a></li>
                        <li><a href="<?php echo $safe_base; ?>admin/manage_users.php" class="<?php echo $active_nav === 'users' ? 'active' : ''; ?>" <?php echo $active_nav === 'users' ? 'aria-current="page"' : ''; ?>>Users &amp; Roles</a></li>
                        <li><a href="<?php echo $safe_base; ?>status/db_status.php" class="<?php echo $active_nav === 'diagnostics' ? 'active' : ''; ?>" <?php echo $active_nav === 'diagnostics' ? 'aria-current="page"' : ''; ?>>DB Diagnostics</a></li>
                    </ul>
                <?php else: ?>
                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>index.php" class="<?php echo $active_nav === 'home' ? 'active' : ''; ?>" <?php echo $active_nav === 'home' ? 'aria-current="page"' : ''; ?>>Home</a></li>
                        <li><a href="<?php echo $safe_base; ?>about.php" class="<?php echo $active_nav === 'about' ? 'active' : ''; ?>" <?php echo $active_nav === 'about' ? 'aria-current="page"' : ''; ?>>About Us</a></li>
                        <li><a href="<?php echo $safe_base; ?>index.php#curriculum" class="<?php echo $active_nav === 'curriculum' ? 'active' : ''; ?>">Curriculum</a></li>
                    </ul>
                <?php endif; ?>

                <div class="nav-actions">
                    <div class="palette-menu-wrap">
                        <button type="button" id="paletteMenuBtn" class="m3e-icon-btn" aria-label="Change expressive color palette" aria-haspopup="true" aria-expanded="false" aria-controls="palettePopover" title="M3E color seed">
                            <span class="palette-dot" aria-hidden="true"></span>
                        </button>
                        <div id="palettePopover" class="palette-popover is-hidden" role="menu" aria-label="Dynamic Color Seed">
                            <div class="palette-popover-title">M3E Color Seed</div>
                            <div class="palette-swatch-grid">
                                <button type="button" class="palette-swatch-btn is-selected" data-accent-choice="blue" role="menuitemradio" aria-checked="true"><span class="swatch-chip swatch-chip--blue" aria-hidden="true"></span> Blue</button>
                                <button type="button" class="palette-swatch-btn" data-accent-choice="emerald" role="menuitemradio" aria-checked="false"><span class="swatch-chip swatch-chip--emerald" aria-hidden="true"></span> Emerald</button>
                                <button type="button" class="palette-swatch-btn" data-accent-choice="violet" role="menuitemradio" aria-checked="false"><span class="swatch-chip swatch-chip--violet" aria-hidden="true"></span> Violet</button>
                                <button type="button" class="palette-swatch-btn" data-accent-choice="amber" role="menuitemradio" aria-checked="false"><span class="swatch-chip swatch-chip--amber" aria-hidden="true"></span> Amber</button>
                            </div>
                        </div>
                    </div>

                    <button type="button" id="themeToggle" class="m3e-icon-btn" aria-label="Switch color theme" aria-pressed="false" title="Toggle light / dark theme">
                        <svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                        </svg>
                        <svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="5" />
                            <line x1="12" y1="1" x2="12" y2="3" />
                            <line x1="12" y1="21" x2="12" y2="23" />
                            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64" />
                            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78" />
                            <line x1="1" y1="12" x2="3" y2="12" />
                            <line x1="21" y1="12" x2="23" y2="12" />
                            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36" />
                            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22" />
                        </svg>
                    </button>

                    <?php if ($page_layout === 'auth'): ?>
                    <?php elseif ($is_portal_nav): ?>
                        <span class="user-pill-chip" title="<?php echo e($user_name . ' (' . $user_role . ')'); ?>">
                            <span class="user-pill-avatar" aria-hidden="true"><?php echo e($user_initials); ?></span>
                            <span><?php echo e($user_role); ?></span>
                        </span>
                        <form action="<?php echo $safe_base; ?>logout.php" method="POST" class="inline-form">
                            <input type="hidden" name="csrf_token" value="<?php echo e($logout_csrf_token); ?>">
                            <button type="submit" class="btn btn-outline btn-pill">Logout</button>
                        </form>
                    <?php elseif ($is_logged_in): ?>
                        <a href="<?php echo $home_href; ?>" class="btn btn-primary btn-pill">Dashboard</a>
                        <form action="<?php echo $safe_base; ?>logout.php" method="POST" class="inline-form">
                            <input type="hidden" name="csrf_token" value="<?php echo e($logout_csrf_token); ?>">
                            <button type="submit" class="btn btn-outline btn-pill">Logout</button>
                        </form>
                    <?php else: ?>
                        <a href="<?php echo $safe_base; ?>login.php" class="btn btn-outline btn-pill">Login</a>
                        <a href="<?php echo $safe_base; ?>register.php" class="btn btn-primary btn-pill">Register</a>
                    <?php endif; ?>
                </div>
            </nav>
        </div>
    </header>

    <?php if ($is_portal_nav): ?>
        <nav class="m3e-bottom-nav" aria-label="Quick Mobile Navigation">
            <?php if ($user_role === 'Student'): ?>
                <a href="<?php echo $safe_base; ?>student/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>" <?php echo $active_nav === 'dashboard' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="14" width="7" height="7" rx="2" />
                        <rect x="3" y="14" width="7" height="7" rx="2" />
                    </svg><span>Home</span></a>
                <a href="<?php echo $safe_base; ?>student/view_notes.php" class="<?php echo $active_nav === 'notes' ? 'active' : ''; ?>" <?php echo $active_nav === 'notes' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                        <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                    </svg><span>Notes</span></a>
                <a href="<?php echo $safe_base; ?>student/take_quiz.php" class="<?php echo $active_nav === 'quizzes' ? 'active' : ''; ?>" <?php echo $active_nav === 'quizzes' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M9.5 9a2.5 2.5 0 1 1 3.8 2.1c-.8.5-1.3 1-1.3 1.9" />
                        <line x1="12" y1="16.8" x2="12.01" y2="16.8" />
                    </svg><span>Quizzes</span></a>
                <a href="<?php echo $safe_base; ?>student/progress_history.php" class="<?php echo $active_nav === 'results' ? 'active' : ''; ?>" <?php echo $active_nav === 'results' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                    </svg><span>Results</span></a>
            <?php elseif ($user_role === 'Admin'): ?>
                <a href="<?php echo $safe_base; ?>admin/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>" <?php echo $active_nav === 'dashboard' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="14" width="7" height="7" rx="2" />
                        <rect x="3" y="14" width="7" height="7" rx="2" />
                    </svg><span>Home</span></a>
                <a href="<?php echo $safe_base; ?>admin/manage_users.php" class="<?php echo $active_nav === 'users' ? 'active' : ''; ?>" <?php echo $active_nav === 'users' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                        <circle cx="9" cy="7" r="4" />
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                        <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                    </svg><span>Users</span></a>
                <a href="<?php echo $safe_base; ?>status/db_status.php" class="<?php echo $active_nav === 'diagnostics' ? 'active' : ''; ?>" <?php echo $active_nav === 'diagnostics' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <ellipse cx="12" cy="5" rx="9" ry="3" />
                        <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                        <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                    </svg><span>DB</span></a>
            <?php else: ?>
                <a href="<?php echo $safe_base; ?>teacher/dashboard.php" class="<?php echo $current_script === 'dashboard.php' ? 'active' : ''; ?>" <?php echo $current_script === 'dashboard.php' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="3" width="7" height="7" rx="2" />
                        <rect x="14" y="14" width="7" height="7" rx="2" />
                        <rect x="3" y="14" width="7" height="7" rx="2" />
                    </svg><span>Home</span></a>
                <a href="<?php echo $safe_base; ?>teacher/manage_notes.php" class="<?php echo $current_script === 'manage_notes.php' ? 'active' : ''; ?>" <?php echo $current_script === 'manage_notes.php' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                        <polyline points="14 2 14 8 20 8" />
                    </svg><span>Notes</span></a>
                <a href="<?php echo $safe_base; ?>teacher/manage_questions.php" class="<?php echo $current_script === 'manage_questions.php' ? 'active' : ''; ?>" <?php echo $current_script === 'manage_questions.php' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M12 20h9" />
                        <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z" />
                    </svg><span>Questions</span></a>
                <a href="<?php echo $safe_base; ?>teacher/student_logs.php" class="<?php echo $current_script === 'student_logs.php' ? 'active' : ''; ?>" <?php echo $current_script === 'student_logs.php' ? 'aria-current="page"' : ''; ?>><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                        <circle cx="9" cy="7" r="4" />
                    </svg><span>Logs</span></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <div id="fimiLoader" class="m3e-loading-overlay is-hidden" role="status" aria-live="polite">
        <div class="m3e-loader-container">
            <div class="m3e-loader-shape" aria-hidden="true"></div>
        </div>
        <span id="fimiLoaderLabel" class="m3e-loader-label">Working&hellip;</span>
    </div>

    <div id="fimiSnackbar" class="m3e-snackbar" role="status" aria-live="polite"></div>

    <dialog id="fimiConfirmDialog" class="m3e-dialog" aria-labelledby="fimiConfirmTitle" aria-describedby="fimiConfirmMessage">
        <div class="m3e-dialog-card">
            <div class="m3e-dialog-icon" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="3 6 5 6 21 6" />
                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                    <path d="M10 11v6" />
                    <path d="M14 11v6" />
                </svg>
            </div>
            <h3 id="fimiConfirmTitle">Confirm Soft-Archive</h3>
            <p id="fimiConfirmMessage">This record will be archived and hidden from active students.</p>
            <div class="m3e-dialog-actions">
                <button type="button" id="fimiConfirmCancel" class="btn btn-tonal btn-pill">Cancel</button>
                <button type="button" id="fimiConfirmAccept" class="btn btn-danger btn-pill">Archive Record</button>
            </div>
        </div>
    </dialog>