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

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Personal Revision Record &middot; <?php echo e($student_code); ?></span>
            <h1>My Revision Progress Log</h1>
            <p>Revision Progress Report</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="profile-kpi-card" aria-label="Student progress summary">
            <div class="profile-header-grid">
                <div class="profile-identity">
                    <span class="avatar-circle" aria-hidden="true"><?php echo e($initials); ?></span>
                    <div>
                        <span class="kpi-caption-top">Student Name</span>
                        <h2 class="profile-name"><?php echo e($student_name); ?></h2>
                    </div>
                </div>
                <div class="profile-curriculum">
                    <span class="kpi-caption-top">Curriculum Level</span>
                    <strong>Year 9 Lower Secondary</strong>
                </div>
            </div>

            <div class="kpi-grid-2">
                <div class="kpi-box">
                    <span class="kpi-label">Total Attempts Logged</span>
                    <div class="kpi-value"><?php echo $total_attempts; ?></div>
                    <span class="kpi-sub">Across all subjects</span>
                </div>

                <div class="kpi-box <?php echo ($total_attempts > 0 && $avg_score < 50.0) ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                    <span class="kpi-label">Overall Cumulative Average Score</span>
                    <div class="kpi-value"><?php echo e(number_format($avg_score, 1)); ?>%</div>
                    <span class="kpi-sub">
                        <?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($avg_score)) . ' · All ' . $total_attempts . ' attempt(s)' : 'No attempts yet'; ?>
                    </span>
                </div>
            </div>
        </section>

        <section class="inventory-card" aria-label="Historical attempt log">
            <div class="inventory-card-head">
                <h2>Historical Attempt Log</h2>
                <span class="inventory-count-pill">Page <?php echo $pagination['page']; ?> of <?php echo $pagination['pages']; ?> (<?php echo $total_attempts; ?> total)</span>
            </div>

            <?php if (!empty($attempts)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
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
                                    <td data-label="Attempt ID"><strong><?php echo e(fimi_format_code('AT', (int) $attempt['attempt_id'])); ?></strong></td>
                                    <td data-label="Subject Track"><?php echo e($attempt['subject_name']); ?></td>
                                    <td data-label="Total Questions"><?php echo (int) $attempt['total_question']; ?></td>
                                    <td data-label="Correct Count"><?php echo (int) $attempt['correct_count']; ?></td>
                                    <td data-label="Score (%)">
                                        <span class="badge-pill <?php echo e($meta['pill_class']); ?>">
                                            <?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Date &amp; Timestamp"><?php echo e(date('Y-m-d H:i', strtotime($attempt['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Progress history pages">
                        <?php for ($p = 1; $p <= $pagination['pages']; $p++): ?>
                            <a href="progress_history.php?page=<?php echo $p; ?>"
                                class="pagination-link <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>">
                                <?php echo $p; ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>You have not completed any quizzes yet. <a href="take_quiz.php">Launch your first assessment</a> to log progress.</p>
                </div>
            <?php endif; ?>
        </section>

        <section class="pdf-export-banner" aria-label="PDF progress dossier export">
            <a href="generate_pdf.php" class="btn btn-primary btn-lg">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="12" y1="18" x2="12" y2="12"></line>
                    <polyline points="9 15 12 18 15 15"></polyline>
                </svg>
                <span>Download Printable Official PDF Report (Revision Progress Report)</span>
            </a>
            <p class="pdf-export-note">
                Generates an auditable, timestamped PDF revision report from your database records via FPDF.
            </p>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>