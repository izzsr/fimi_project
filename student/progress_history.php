<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$page_title  = 'My Revision Progress Log | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'results';

$student_id   = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';
$initials     = fimi_initials($student_name);

$total_attempts = 0;
$avg_score      = 0.0;
$attempts       = [];
$page_num       = max(1, (int) ($_GET['page'] ?? 1));
$per_page       = 10;
$pagination     = fimi_paginate(0, $per_page, 1);
$db_msg         = '';

if ($pdo instanceof PDO) {
    try {
        $metrics        = fimi_get_student_metrics($pdo, $student_id);
        $total_attempts = $metrics['total_attempts'];
        $avg_score      = $metrics['avg_score'];
        $pagination     = fimi_paginate($total_attempts, $per_page, $page_num);
        $attempts       = fimi_get_student_attempts($pdo, $student_id, $pagination['per_page'], $pagination['offset']);
    } catch (Throwable $e) {
        error_log('[FiMi Progress History Error] ' . $e->getMessage());
        $db_msg = 'Unable to load your attempt history right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$ring_circ   = 238.76;
$ring_offset = round($ring_circ * (1 - max(0, min(100, $total_attempts > 0 ? $avg_score : 0)) / 100), 2);
$ring_tone   = ($total_attempts > 0 && $avg_score < 50.0) ? 'm3e-ring-fill--danger' : 'm3e-ring-fill--success';

require_once __DIR__ . '/../includes/header.php';
?>
<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Personal Revision Record &middot; <?php echo e($student_code); ?></span>
                <h1>My Revision Progress Log</h1>
                <p>Complete auditable log of your Cambridge Year 9 Business &amp; Commerce quiz attempts.</p>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="profile-hero" aria-label="Student progress summary">
            <div class="profile-identity">
                <span class="profile-avatar" aria-hidden="true"><?php echo e($initials); ?></span>
                <div>
                    <span class="eyebrow" style="margin-bottom:0.15rem;">Student Profile</span>
                    <h2><?php echo e($student_name); ?></h2>
                    <p>Year 9 Lower Secondary &middot; <?php echo $total_attempts; ?> attempt(s) logged</p>
                </div>
            </div>

            <div class="m3e-ring-wrap" aria-label="Cumulative average <?php echo e(number_format($avg_score, 1)); ?> percent">
                <svg class="m3e-ring-svg" viewBox="0 0 96 96" aria-hidden="true">
                    <circle class="m3e-ring-track" cx="48" cy="48" r="38" />
                    <circle class="m3e-ring-fill <?php echo $ring_tone; ?>" cx="48" cy="48" r="38"
                        stroke-dasharray="<?php echo $ring_circ; ?>"
                        stroke-dashoffset="<?php echo $ring_circ; ?>"
                        data-target-offset="<?php echo $ring_offset; ?>" />
                </svg>
                <div class="m3e-ring-center">
                    <span class="m3e-ring-value"><?php echo e(number_format($avg_score, 0)); ?>%</span>
                    <span class="m3e-ring-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($avg_score)) : 'New'; ?></span>
                </div>
            </div>
        </section>

        <section class="panel-card" aria-label="Historical attempt log">
            <div class="panel-card-header">
                <h2>Historical Attempt Log</h2>
                <span class="inventory-count-pill">Page <?php echo $pagination['page']; ?> of <?php echo $pagination['pages']; ?> (<?php echo $total_attempts; ?> total)</span>
            </div>

            <?php if (!empty($attempts)): ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Attempt ID</th>
                                <th>Subject Track</th>
                                <th>Total Questions</th>
                                <th>Correct Count</th>
                                <th>Score (%)</th>
                                <th>Date &amp; Timestamp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attempts as $attempt): ?>
                                <?php
                                $score = (float) $attempt['score_percentage'];
                                $meta  = fimi_status_meta($score, false);
                                ?>
                                <tr>
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $attempt['attempt_id'])); ?></td>
                                    <td><?php echo e($attempt['subject_name']); ?></td>
                                    <td class="tabular-nums"><?php echo (int) $attempt['total_question']; ?></td>
                                    <td class="tabular-nums"><?php echo (int) $attempt['correct_count']; ?></td>
                                    <td>
                                        <span class="badge-pill <?php echo e($meta['pill_class']); ?>">
                                            <?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?>
                                        </span>
                                    </td>
                                    <td class="tabular-nums"><?php echo e(date('Y-m-d H:i', strtotime($attempt['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Progress history pages">
                        <span class="pagination-info">Showing page <?php echo $pagination['page']; ?> of <?php echo $pagination['pages']; ?></span>
                        <div class="pagination-links">
                            <?php for ($p = 1; $p <= $pagination['pages']; $p++): ?>
                                <a href="progress_history.php?page=<?php echo $p; ?>"
                                    class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"><?php echo $p; ?></a>
                            <?php endfor; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                        </svg>
                    </div>
                    <h3>No completed quizzes yet</h3>
                    <p>Launch your first assessment to log progress and unlock PDF dossier exports.</p>
                    <a href="take_quiz.php" class="btn btn-primary btn-pill">Start Quiz &rarr;</a>
                </div>
            <?php endif; ?>
        </section>

        <section class="export-banner" aria-label="PDF progress dossier export">
            <div>
                <h3>Official Revision Progress Report</h3>
                <p>Generates an auditable, timestamped PDF report directly from your verified database records via FPDF.</p>
            </div>
            <a href="generate_pdf.php" class="btn btn-primary btn-lg" data-loader-label="Generating PDF dossier…">Download PDF Report &darr;</a>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>