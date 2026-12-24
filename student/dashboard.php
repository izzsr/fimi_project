<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$page_title  = 'Student Dashboard | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'dashboard';

$student_id   = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';

$total_attempts  = 0;
$avg_score       = 0.0;
$active_modules  = 0;
$recent_attempts = [];
$latest_attempt  = null;
$db_msg          = '';

if ($pdo instanceof PDO) {
    try {
        $metrics         = fimi_get_student_metrics($pdo, $student_id);
        $total_attempts  = $metrics['total_attempts'];
        $avg_score       = $metrics['avg_score'];
        $active_modules  = $metrics['active_modules'];
        $recent_attempts = fimi_get_student_attempts($pdo, $student_id, 5, 0);
        $latest_attempt  = $recent_attempts[0] ?? null;
    } catch (Throwable $e) {
        error_log('[FiMi Student Dashboard Error] ' . $e->getMessage());
        $db_msg = 'Unable to load dashboard metrics right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Student Portal &middot; <?php echo e($student_code); ?></span>
            <h1>Welcome back, <?php echo e($student_name); ?></h1>
            <p>Track your Cambridge Lower Secondary Year 9 Business &amp; Commerce revision progress.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="kpi-grid-4" aria-label="Student performance metrics">
            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Total Attempts Logged</span>
                <div class="kpi-value"><?php echo $total_attempts; ?></div>
                <span class="kpi-sub">Across all subjects</span>
            </article>

            <article class="kpi-box <?php echo ($total_attempts > 0 && $avg_score < 50.0) ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <span class="kpi-label">Cumulative Average</span>
                <div class="kpi-value"><?php echo e(number_format($avg_score, 1)); ?>%</div>
                <span class="kpi-sub">
                    <?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($avg_score)) : 'No attempts yet'; ?>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Latest Quiz Score</span>
                <div class="kpi-value">
                    <?php echo $latest_attempt ? e(number_format((float) $latest_attempt['score_percentage'], 1) . '%') : '&mdash;'; ?>
                </div>
                <span class="kpi-sub">
                    <?php echo $latest_attempt
                        ? e($latest_attempt['subject_name'] . ' (' . fimi_format_code('AT', (int) $latest_attempt['attempt_id']) . ')')
                        : 'Complete a quiz to begin'; ?>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Revision Modules</span>
                <div class="kpi-value"><?php echo $active_modules; ?></div>
                <span class="kpi-sub">Teacher-vetted units ready</span>
            </article>
        </section>

        <section class="card-grid-3" style="margin-bottom: 1.5rem;" aria-label="Student quick actions">
            <article class="feature-card">
                <div class="icon-tile" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                    </svg>
                </div>
                <h3>Browse Revision Notes</h3>
                <p style="margin-bottom: 1rem;">Review modular Business Studies and Commerce summaries.</p>
                <a href="view_notes.php" class="btn btn-outline btn-block">Open Notes Directory &rarr;</a>
            </article>

            <article class="feature-card">
                <div class="icon-tile" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="9 12 11 14 15 10"></polyline>
                    </svg>
                </div>
                <h3>Take Subject Quiz</h3>
                <p style="margin-bottom: 1rem;">Test your knowledge with instant rationale explanations.</p>
                <a href="take_quiz.php" class="btn btn-primary btn-block">Launch Assessment Arena &rarr;</a>
            </article>

            <article class="feature-card">
                <div class="icon-tile" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                </div>
                <h3>Progress &amp; PDF Dossier</h3>
                <p style="margin-bottom: 1rem;">Inspect attempt logs or export your official FPDF report.</p>
                <a href="progress_history.php" class="btn btn-outline btn-block">View Progress Log &rarr;</a>
            </article>
        </section>

        <section class="inventory-card">
            <div class="inventory-card-head">
                <h2>Recent Assessment Snapshot</h2>
                <a href="generate_pdf.php" class="btn btn-primary">Download PDF Report</a>
            </div>

            <?php if (!empty($recent_attempts)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Attempt ID</th>
                                <th>Subject Track</th>
                                <th>Result</th>
                                <th>Score (%)</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_attempts as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                $meta  = fimi_status_meta($score, false);
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></strong></td>
                                    <td data-label="Subject Track"><?php echo e($row['subject_name']); ?></td>
                                    <td data-label="Result"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?> Correct</td>
                                    <td data-label="Score (%)"><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '%'); ?></span></td>
                                    <td data-label="Date"><?php echo e(date('Y-m-d', strtotime($row['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No quiz attempts recorded yet. <a href="take_quiz.php">Take your first subject quiz</a> to start building your revision history.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>