<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/functions.php';

$current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_path = $base_path ?? (in_array($current_dir, ['student', 'teacher', 'admin', 'status', 'api'], true) ? '../' : './');
$page_layout = $page_layout ?? 'public';
$safe_base = e($base_path);
$is_logged_in = function_exists('fimi_is_logged_in') ? fimi_is_logged_in() : !empty($_SESSION['user_id']);
$user_role = $_SESSION['role'] ?? '';

$jquery_src = file_exists(__DIR__ . '/../js/jquery-4.0.0.min.js')
    ? $base_path . 'js/jquery-4.0.0.min.js'
    : $base_path . 'assets/js/jquery-4.0.0.min.js';

$validation_fs = file_exists(__DIR__ . '/../js/validation.js')
    ? __DIR__ . '/../js/validation.js'
    : __DIR__ . '/../assets/js/validation.js';
$validation_src = file_exists(__DIR__ . '/../js/validation.js')
    ? $base_path . 'js/validation.js'
    : $base_path . 'assets/js/validation.js';
$validation_ver = is_file($validation_fs) ? (string) filemtime($validation_fs) : '1';
?>

<?php if ($is_logged_in && in_array($page_layout, ['student', 'teacher', 'admin'], true)): ?>
    <div id="fimiFabWrap" class="m3e-fab-wrap">
        <div id="fimiFabMenu" class="m3e-fab-items" role="menu" aria-label="Quick Actions">
            <?php if ($user_role === 'Student'): ?>
                <a href="<?php echo $safe_base; ?>student/generate_pdf.php" class="m3e-fab-item" role="menuitem" data-loader-label="Generating PDF dossier…">Export PDF Report</a>
                <a href="<?php echo $safe_base; ?>student/progress_history.php" class="m3e-fab-item" role="menuitem">Progress History</a>
                <a href="<?php echo $safe_base; ?>student/view_notes.php" class="m3e-fab-item" role="menuitem">Revision Notes</a>
                <a href="<?php echo $safe_base; ?>student/take_quiz.php" class="m3e-fab-item" role="menuitem">Start Practice Quiz</a>
            <?php elseif ($user_role === 'Admin'): ?>
                <a href="<?php echo $safe_base; ?>status/db_status.php" class="m3e-fab-item" role="menuitem">DB Diagnostics</a>
                <a href="<?php echo $safe_base; ?>admin/manage_users.php" class="m3e-fab-item" role="menuitem">Manage Users &amp; Roles</a>
                <a href="<?php echo $safe_base; ?>admin/dashboard.php" class="m3e-fab-item" role="menuitem">Admin Overview</a>
            <?php elseif ($user_role === 'Teacher'): ?>
                <a href="<?php echo $safe_base; ?>teacher/dashboard.php" class="m3e-fab-item" role="menuitem">Teacher Overview</a>
                <a href="<?php echo $safe_base; ?>teacher/student_logs.php?status=flagged" class="m3e-fab-item" role="menuitem">Flagged (&lt;50%)</a>
                <a href="<?php echo $safe_base; ?>teacher/manage_questions.php?new=1" class="m3e-fab-item" role="menuitem">+ New Question</a>
                <a href="<?php echo $safe_base; ?>teacher/manage_notes.php?new=1" class="m3e-fab-item" role="menuitem">+ New Revision Note</a>
            <?php endif; ?>
        </div>
        <button type="button" id="fimiFabToggle" class="m3e-fab-main" aria-label="Open quick actions menu" aria-expanded="false" aria-controls="fimiFabMenu">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="12" y1="5" x2="12" y2="19" />
                <line x1="5" y1="12" x2="19" y2="12" />
            </svg>
        </button>
    </div>
<?php endif; ?>

<?php if ($page_layout === 'public'): ?>
    <footer class="site-footer">
        <div class="container">
            <p>Copyright &copy; <?php echo e(date('Y')); ?> FiMi System - Universiti Teknikal Malaysia Melaka (UTeM)</p>
            <p style="margin-top:0.25rem; font-size:0.8rem;">DITU3934 System Development Workshop | DITM 2123 Web Programming | 2026/2027</p>
        </div>
    </footer>
<?php elseif (in_array($page_layout, ['student', 'teacher', 'admin'], true)): ?>
    <footer class="site-footer">
        <div class="container portal-footer-row">
            <span class="portal-footer-brand">FiMi &middot; FitMind</span>
            <span>Cambridge Lower Secondary &middot; Business &amp; Commerce &middot; <?php echo e(date('d M Y')); ?></span>
        </div>
    </footer>
<?php endif; ?>

<!-- Global M3E Confirm Dialog (Archive / Destructive Actions) -->
<dialog id="fimiConfirmDialog" class="m3e-dialog" aria-labelledby="fimiConfirmTitle" aria-describedby="fimiConfirmMessage">
    <div class="m3e-dialog-card">
        <div class="m3e-dialog-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                <line x1="12" y1="9" x2="12" y2="13" />
                <line x1="12" y1="17" x2="12.01" y2="17" />
            </svg>
        </div>
        <h3 id="fimiConfirmTitle" class="m3e-dialog-title">Confirm Archive</h3>
        <p id="fimiConfirmMessage" class="m3e-dialog-message">Archive this record? You can restore it later from the Archived tab.</p>
        <div class="m3e-dialog-actions">
            <button type="button" id="fimiConfirmCancel" class="btn btn-tonal">Cancel</button>
            <button type="button" id="fimiConfirmAccept" class="btn btn-danger">Archive</button>
        </div>
    </div>
</dialog>

<!-- Global M3E Snackbar Toast -->
<div id="fimiSnackbar" class="m3e-snackbar" role="status" aria-live="polite" aria-atomic="true"></div>

<!-- Global M3E Morphing Loader Overlay -->
<div id="fimiLoader" class="m3e-loading-overlay is-hidden" role="status" aria-live="polite" aria-busy="true">
    <div class="m3e-loader-container" aria-hidden="true">
        <div class="m3e-loader-shape"></div>
    </div>
    <span id="fimiLoaderLabel" class="m3e-loader-label">Loading…</span>
</div>

<script src="<?php echo e($jquery_src); ?>"></script>
<script src="<?php echo e($validation_src . '?v=' . $validation_ver); ?>"></script>
</body>

</html>