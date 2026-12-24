<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/functions.php';

$current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_path   = $base_path ?? (in_array($current_dir, ['student', 'teacher', 'status', 'api'], true) ? '../' : './');
$page_layout = $page_layout ?? 'public';

$jquery_src = file_exists(__DIR__ . '/../js/jquery-4.0.0.min.js')
    ? $base_path . 'js/jquery-4.0.0.min.js'
    : $base_path . 'assets/js/jquery-4.0.0.min.js';

$validation_src = file_exists(__DIR__ . '/../js/validation.js')
    ? $base_path . 'js/validation.js'
    : $base_path . 'assets/js/validation.js';
?>

<?php if ($page_layout === 'public'): ?>
    <footer class="site-footer-dark">
        <div class="container">
            <p>Copyright &copy; <?php echo e(date('Y')); ?> FiMi System - Universiti Teknikal Malaysia Melaka (UTeM)</p>
        </div>
    </footer>
<?php elseif ($page_layout === 'student' || $page_layout === 'teacher'): ?>
    <footer class="site-footer-portal">
        <div class="container portal-footer-inner">
            <span>FiMi &middot; FitMind</span>
            <span>Cambridge Lower Secondary &middot; Year 9 Business &amp; Commerce &middot; <?php echo e(date('d M Y')); ?></span>
        </div>
    </footer>
<?php endif; ?>

<script src="<?php echo e($jquery_src); ?>"></script>
<script src="<?php echo e($validation_src); ?>"></script>
</body>

</html>