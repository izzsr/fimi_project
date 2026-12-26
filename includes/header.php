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
$base_path = in_array($current_dir, ['student', 'teacher', 'status', 'api'], true) ? '../' : './';

$page_title = $page_title ?? 'FiMi (FitMind) | Cambridge Year 9 Business & Commerce';
$page_layout = $page_layout ?? 'public'; // 'public' | 'auth' | 'student' | 'teacher'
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

$logout_form_html = '<form action="' . $safe_base . 'logout.php" method="POST" class="inline-form">'
    . '<input type="hidden" name="csrf_token" value="' . e($logout_csrf_token) . '">'
    . '<button type="submit" class="btn btn-outline btn-pill">Logout</button>'
    . '</form>';

$logo_fs_path = __DIR__ . '/../assets/images/logo.png';
$has_logo = is_file($logo_fs_path) && filesize($logo_fs_path) > 0;

$theme_toggle_html = '<button type="button" class="theme-toggle-btn" id="themeToggleBtn" aria-label="Switch color theme" title="Toggle light / dark theme">'
    . '<svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>'
    . '</svg>'
    . '<svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    . '<circle cx="12" cy="12" r="5"></circle>'
    . '<line x1="12" y1="1" x2="12" y2="3"></line>'
    . '<line x1="12" y1="21" x2="12" y2="23"></line>'
    . '<line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>'
    . '<line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>'
    . '<line x1="1" y1="12" x2="3" y2="12"></line>'
    . '<line x1="21" y1="12" x2="23" y2="12"></line>'
    . '<line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>'
    . '<line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>'
    . '</svg>'
    . '</button>';
?>
<!DOCTYPE html>
<html lang="en">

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
                var saved = localStorage.getItem('fimi-theme');
                var theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) {
                    meta.setAttribute('content', theme === 'dark' ? '#0d121d' : '#1a56db');
                }
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
    <link rel="stylesheet" href="<?php echo $safe_base; ?>assets/css/style.css">
</head>

<body>
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <header class="site-header" id="siteHeader">
        <div class="container">
            <?php if ($page_layout === 'auth'): ?>
                <nav class="navbar navbar-auth" aria-label="Authentication navigation">
                    <a href="<?php echo $safe_base; ?>index.php" class="brand-link">
                        <span class="brand-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                            </svg>
                        </span>
                        <span class="brand-text">
                            <span class="brand-name">FiMi</span>
                            <span class="brand-sub">FitMind</span>
                        </span>
                    </a>

                    <div class="nav-back-wrap">
                        <a href="<?php echo $safe_base; ?>index.php" class="nav-back-link">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="19" y1="12" x2="5" y2="12"></line>
                                <polyline points="12 19 5 12 12 5"></polyline>
                            </svg>
                            <span>Back to Home</span>
                        </a>
                    </div>

                    <div class="nav-actions">
                        <?php echo $theme_toggle_html; ?>
                    </div>
                </nav>

            <?php elseif ($page_layout === 'student'): ?>
                <nav class="navbar" aria-label="Student portal navigation">
                    <a href="<?php echo $safe_base; ?>student/dashboard.php" class="brand-link">
                        <span class="brand-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                            </svg>
                        </span>
                        <span class="brand-text">
                            <span class="brand-name">FiMi</span>
                            <span class="brand-divider" aria-hidden="true">|</span>
                            <span class="brand-sub">Student</span>
                        </span>
                    </a>

                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>student/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>">Dashboard</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/view_notes.php" class="<?php echo $active_nav === 'notes' ? 'active' : ''; ?>">Notes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/take_quiz.php" class="<?php echo $active_nav === 'quizzes' ? 'active' : ''; ?>">Quizzes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/progress_history.php" class="<?php echo $active_nav === 'results' ? 'active' : ''; ?>">Results</a></li>
                    </ul>

                    <div class="nav-actions">
                        <?php echo $theme_toggle_html; ?>
                        <?php echo $logout_form_html; ?>
                    </div>
                </nav>

            <?php elseif ($page_layout === 'teacher'): ?>
                <nav class="navbar" aria-label="Teacher workstation navigation">
                    <a href="<?php echo $safe_base; ?>teacher/dashboard.php" class="brand-link">
                        <span class="brand-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                            </svg>
                        </span>
                        <span class="brand-text">
                            <span class="brand-name">FiMi</span>
                            <span class="brand-divider" aria-hidden="true">|</span>
                            <span class="brand-sub">Teacher</span>
                        </span>
                    </a>

                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>teacher/dashboard.php" class="<?php echo $current_script === 'dashboard.php' ? 'active' : ''; ?>">Overview</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/manage_notes.php" class="<?php echo $current_script === 'manage_notes.php' ? 'active' : ''; ?>">Notes</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/manage_questions.php" class="<?php echo $current_script === 'manage_questions.php' ? 'active' : ''; ?>">Questions</a></li>
                        <li><a href="<?php echo $safe_base; ?>teacher/student_logs.php" class="<?php echo $current_script === 'student_logs.php' ? 'active' : ''; ?>">Logs</a></li>
                    </ul>

                    <div class="nav-actions">
                        <?php echo $theme_toggle_html; ?>
                        <div class="teacher-user-meta">
                            <?php if ($user_name !== ''): ?>
                                <span class="teacher-user-name"><?php echo e($user_name); ?></span>
                            <?php endif; ?>
                            <?php echo $logout_form_html; ?>
                        </div>
                    </div>
                </nav>

            <?php else: ?>
                <nav class="navbar" aria-label="Primary navigation">
                    <a href="<?php echo $safe_base; ?>index.php" class="brand-link">
                        <span class="brand-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                            </svg>
                        </span>
                        <span class="brand-text">
                            <span class="brand-name">FiMi</span>
                            <span class="brand-sub">FitMind</span>
                        </span>
                    </a>

                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>index.php" class="<?php echo $active_nav === 'home' ? 'active' : ''; ?>">Home</a></li>
                        <li><a href="<?php echo $safe_base; ?>about.php" class="<?php echo $active_nav === 'about' ? 'active' : ''; ?>">About Us</a></li>
                        <li><a href="<?php echo $safe_base; ?>index.php#curriculum" class="<?php echo $active_nav === 'curriculum' ? 'active' : ''; ?>">Curriculum</a></li>
                    </ul>

                    <div class="nav-actions">
                        <?php echo $theme_toggle_html; ?>
                        <?php if ($is_logged_in): ?>
                            <?php $dash = ($user_role === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php'; ?>
                            <a href="<?php echo $safe_base . $dash; ?>" class="btn btn-primary btn-pill">Dashboard</a>
                            <?php echo $logout_form_html; ?>
                        <?php else: ?>
                            <a href="<?php echo $safe_base; ?>login.php" class="btn btn-outline btn-pill">Login</a>
                            <a href="<?php echo $safe_base; ?>register.php" class="btn btn-primary btn-pill">Register</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </div>
    </header>
    <div id="main-content" tabindex="-1"></div>