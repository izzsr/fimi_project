<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == '443');

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_path   = in_array($current_dir, ['student', 'teacher', 'status', 'api'], true) ? '../' : './';

$page_title  = $page_title ?? 'FiMi (FitMind) | Cambridge Year 9 Business & Commerce';
$page_layout = $page_layout ?? 'public'; // 'public' | 'auth' | 'student' | 'teacher'
$active_nav  = $active_nav ?? '';

$is_logged_in = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$user_role    = $_SESSION['role'] ?? '';
$user_name    = $_SESSION['full_name'] ?? '';
$safe_base    = e($base_path);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($page_title); ?></title>
    <link rel="stylesheet" href="<?php echo $safe_base; ?>assets/css/style.css">
</head>

<body>
    <header class="site-header">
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
                            <span class="brand-sub">Student Portal</span>
                        </span>
                    </a>

                    <ul class="nav-links">
                        <li><a href="<?php echo $safe_base; ?>student/dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>">Dashboard</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/view_notes.php" class="<?php echo $active_nav === 'notes' ? 'active' : ''; ?>">Notes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/take_quiz.php" class="<?php echo $active_nav === 'quizzes' ? 'active' : ''; ?>">Quizzes</a></li>
                        <li><a href="<?php echo $safe_base; ?>student/progress_history.php" class="<?php echo $active_nav === 'results' ? 'active' : ''; ?>">Results</a></li>
                    </ul>

                    <div class="nav-actions">
                        <a href="<?php echo $safe_base; ?>logout.php" class="btn btn-outline btn-pill">Logout</a>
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
                            <span class="brand-sub">Teacher / Admin Workstation</span>
                        </span>
                    </a>

                    <div class="nav-actions">
                        <div class="teacher-user-meta">
                            <?php if ($user_name !== ''): ?>
                                <span><?php echo e($user_name); ?></span>
                            <?php endif; ?>
                            <a href="<?php echo $safe_base; ?>logout.php" class="btn btn-outline">Logout</a>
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
                        <?php if ($is_logged_in): ?>
                            <?php $dash = ($user_role === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php'; ?>
                            <a href="<?php echo $safe_base . $dash; ?>" class="btn btn-primary btn-pill">Dashboard</a>
                            <a href="<?php echo $safe_base; ?>logout.php" class="btn btn-outline btn-pill">Logout</a>
                        <?php else: ?>
                            <a href="<?php echo $safe_base; ?>login.php" class="btn btn-outline btn-pill">Login</a>
                            <a href="<?php echo $safe_base; ?>register.php" class="btn btn-primary btn-pill">Register</a>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </div>
    </header>