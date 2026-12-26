<?php

/**
 * FiMi (FitMind) - Secure Session Destruction & Audit Logging (FR-03)
 * Enforces POST + CSRF verification to prevent cross-site forced logout.
 */
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/config/database.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
    if (fimi_is_logged_in()) {
        $dest = (fimi_current_role() === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php';
        header('Location: ' . $dest);
    } else {
        header('Location: login.php');
    }
    exit;
}

$uid = fimi_current_user_id();
$db_handle = $pdo ?? ($conn ?? null);

if ($uid > 0) {
    fimi_audit_log($db_handle, $uid, 'LOGOUT', 'user:' . $uid);
}

fimi_clear_session();

header('Location: login.php?logged_out=1');
exit;
