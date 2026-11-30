<?php
$current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_path   = $base_path ?? (in_array($current_dir, ['student', 'teacher', 'status'], true) ? '../' : './');
$page_layout = $page_layout ?? 'public';

// Support either /js/ or /assets/js/ depending on where team stores scripts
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
            <p>Copyright &copy; 2026 FiMi System - Universiti Teknikal Malaysia Melaka (UTeM)</p>
        </div>
    </footer>
<?php elseif ($page_layout === 'student' || $page_layout === 'teacher'): ?>
    <footer class="site-footer-portal">
        <div class="container portal-footer-inner">
            <span>FiMi &middot; FitMind</span>
            <span>Cambridge Lower Secondary &middot; Year 9 Business &amp; Commerce</span>
        </div>
    </footer>
<?php endif; ?>

<script src="<?php echo htmlspecialchars($jquery_src, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars($validation_src, ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>
</html>