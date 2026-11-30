<?php

/**
 * FiMi (FitMind) - Session & RBAC Security Gate (BR-02 / NFR-01)
 * Starter boilerplate for Week 10 Pitch & full RBAC enforcement.
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/**
 * Resolve relative path back to root from /student, /teacher, or /status.
 */
function fimi_base_path(): string
{
    $current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    return in_array($current_dir, ['student', 'teacher', 'status'], true) ? '../' : './';
}

/**
 * Check if a user session is currently authenticated.
 */
function fimi_is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
}

/**
 * Return the current authenticated user's role ('Student' | 'Teacher' | '').
 */
function fimi_current_role(): string
{
    return $_SESSION['role'] ?? '';
}

/**
 * Enforce authentication and optional role restriction ('Student' or 'Teacher').
 * Call fimi_require_auth('Student') or fimi_require_auth('Teacher') on protected pages
 * once live database login enforcement is enabled.
 */
function fimi_require_auth(string $required_role = ''): void
{
    $base = fimi_base_path();

    if (!fimi_is_logged_in()) {
        header('Location: ' . $base . 'login.php?error=auth_required');
        exit;
    }

    if ($required_role !== '' && fimi_current_role() !== $required_role) {
        header('Location: ' . $base . 'login.php?error=unauthorized');
        exit;
    }
}
