<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Student Dashboard | FiMi (FitMind)';
$page_layout = 'student';
$active_nav = 'dashboard';

$student_id = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';
$initials = fimi_initials($student_name);

$total_attempts = 0;
$avg_score = 0.0;
$best_score = 0.0;
$active_modules = 0;
$subject_stats = [];
$recent_attempts = [];
$latest_attempt = null;
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $metrics = fimi_get_student_metrics($pdo, $student_id);
        $total_attempts = $metrics['total_attempts'];
        $avg_score = $metrics['avg_score'];
        $best_score = $metrics['best_score'];
        $active_modules = $metrics['active_modules'];
        $subject_stats = fimi_get_student_subject_stats($pdo, $student_id);
        $recent_attempts = fimi_get_student_attempts($pdo, $student_id, 5, 0);
        $latest_attempt = $recent_attempts[0] ?? null;
    } catch (Throwable $e) {
        error_log('[FiMi Student Dashboard Error] ' . $e->getMessage());
        $db_msg = 'Unable to load dashboard metrics right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$ring_circ = 238.76; // 2 * pi * 38
$ring_pct = $total_attempts > 0 ? max(0, min(100, $avg_score)) : 0;
$ring_offset = round($ring_circ * (1 - $ring_pct / 100), 2);
$ring_tone = ($total_attempts > 0 && $avg_score < 50.0) ? 'm3e-ring-fill--danger' : 'm3e-ring-fill--success';
$ring_label = $total_attempts > 0
    ? 'Cumulative average score ' . number_format($avg_score, 1) . ' percent, Grade ' . fimi_grade($avg_score)
    : 'No quiz attempts recorded yet';

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Student Portal &middot; <?php echo e($student_code); ?></span>
                <h1>Welcome back, <?php echo e($student_name); ?></h1>
                <p>Track your Cambridge Lower Secondary Business &amp; Commerce revision progress.</p>
            </div>
            <div class="portal-header-aside">
                <div class="m3e-ring-wrap" role="img" aria-label="<?php echo e($ring_label); ?>">
                    <svg class="m3e-ring-svg" viewBox="0 0 96 96" aria-hidden="true">
                        <circle class="m3e-ring-track" cx="48" cy="48" r="38" />
                        <circle class="m3e-ring-fill <?php echo $ring_tone; ?>" cx="48" cy="48" r="38"
                            stroke-dasharray="<?php echo $ring_circ; ?>"
                            stroke-dashoffset="<?php echo $ring_circ; ?>"
                            data-target-offset="<?php echo $ring_offset; ?>" />
                    </svg>
                    <div class="m3e-ring-center" aria-hidden="true">
                        <span class="m3e-ring-value"><?php echo $total_attempts > 0 ? e(number_format($avg_score, 0) . '%') : '—'; ?></span>
                        <span class="m3e-ring-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($avg_score)) : 'Start'; ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="kpi-grid-4" aria-label="Student performance metrics">
            <article class="kpi-box kpi-box--surface">
                <div class="kpi-copy">
                    <span class="kpi-label">Total Attempts Logged</span>
                    <div class="kpi-value"><?php echo $total_attempts; ?></div>
                    <span class="kpi-sub">Across all subjects</span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box <?php echo $total_attempts === 0 ? 'kpi-box--surface' : ($avg_score < 50.0 ? 'kpi-box--danger' : 'kpi-box--success'); ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">Cumulative Average</span>
                    <div class="kpi-value"><?php echo $total_attempts > 0 ? e(number_format($avg_score, 1) . '%') : '&mdash;'; ?></div>
                    <span class="kpi-sub">
                        <?php echo $total_attempts > 0
                            ? 'Grade ' . e(fimi_grade($avg_score)) . ' &middot; Best: ' . e(number_format($best_score, 1) . '%')
                            : 'Complete a quiz to unlock'; ?>
                    </span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="12" cy="12" r="9" />
                        <polyline points="9 12 11 14 15 10" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box kpi-box--primary">
                <div class="kpi-copy">
                    <span class="kpi-label">Latest Quiz Score</span>
                    <div class="kpi-value"><?php echo $latest_attempt ? e(number_format((float) $latest_attempt['score_percentage'], 1) . '%') : '&mdash;'; ?></div>
                    <span class="kpi-sub">
                        <?php echo $latest_attempt
                            ? e($latest_attempt['subject_name'] . ' (' . fimi_format_code('AT', (int) $latest_attempt['attempt_id']) . ')')
                            : 'Complete a quiz to begin'; ?>
                    </span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box kpi-box--tertiary">
                <div class="kpi-copy">
                    <span class="kpi-label">Revision Modules</span>
                    <div class="kpi-value"><?php echo $active_modules; ?></div>
                    <span class="kpi-sub">Teacher-vetted units ready</span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                        <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                    </svg>
                </span>
            </article>
        </section>

        <div class="stacked-panels">
            <!-- Subject-by-Subject Mastery Progress -->
            <?php if (!empty($subject_stats)): ?>
                <section class="panel-card" aria-labelledby="subjectMasteryHeading">
                    <div class="panel-card-header">
                        <h2 id="subjectMasteryHeading">My Subject Mastery</h2>
                        <span class="inventory-count-pill"><?php echo count($subject_stats); ?> active track(s)</span>
                    </div>

                    <div class="subject-health-grid">
                        <?php foreach ($subject_stats as $st): ?>
                            <?php
                            $s_id = (int) $st['subject_id'];
                            $s_attempts = (int) $st['attempt_count'];
                            $s_avg = (float) $st['avg_score'];
                            $s_best = (float) $st['best_score'];
                            $s_notes = (int) $st['active_notes'];
                            $s_qs = (int) $st['active_questions'];
                            $s_meta = $s_attempts > 0 ? fimi_status_meta($s_avg, false) : null;
                            $bar_pct = $s_attempts > 0 ? max(0, min(100, $s_avg)) : 0;
                            $bar_class = ($s_attempts > 0 && $s_avg < 50.0) ? 'subject-progress-fill--danger' : 'subject-progress-fill--success';
                            ?>
                            <article class="subject-health-card">
                                <div class="track-card-top">
                                    <span class="curriculum-track-id"><?php echo e($st['curriculum_level']); ?></span>
                                    <?php if ($s_meta): ?>
                                        <span class="badge-pill <?php echo e($s_meta['pill_class']); ?>">
                                            Avg <?php echo e(number_format($s_avg, 1) . '% (' . fimi_grade($s_avg) . ')'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-pill">Not Attempted Yet</span>
                                    <?php endif; ?>
                                </div>

                                <h3><?php echo e($st['subject_name']); ?></h3>

                                <div class="subject-progress-track" role="progressbar"
                                    aria-label="<?php echo e($st['subject_name'] . ' average score'); ?>"
                                    aria-valuenow="<?php echo round($bar_pct); ?>" aria-valuemin="0" aria-valuemax="100">
                                    <div class="subject-progress-fill <?php echo $bar_class; ?>" style="width: <?php echo round($bar_pct, 1); ?>%;"></div>
                                </div>

                                <div class="subject-health-stats">
                                    <span><strong><?php echo $s_notes; ?></strong> note(s)</span>
                                    <span><strong><?php echo $s_qs; ?></strong> quiz question(s)</span>
                                    <span><strong><?php echo $s_attempts; ?></strong> attempt(s)</span>
                                    <?php if ($s_attempts > 0): ?>
                                        <span>Best: <strong><?php echo e(number_format($s_best, 1)); ?>%</strong></span>
                                    <?php endif; ?>
                                </div>

                                <div class="subject-health-actions">
                                    <a href="view_notes.php?subject_id=<?php echo $s_id; ?>" class="btn btn-tonal btn-xs">Study Notes</a>
                                    <?php if ($s_qs > 0): ?>
                                        <a href="take_quiz.php?subject_id=<?php echo $s_id; ?>" class="btn btn-primary btn-xs">Start Quiz &rarr;</a>
                                    <?php else: ?>
                                        <span class="btn btn-outline btn-xs" aria-disabled="true" style="opacity:0.6; pointer-events:none;">Quiz Coming Soon</span>
                                    <?php endif; ?>
                                    <?php if ($s_attempts > 0): ?>
                                        <a href="progress_history.php?subject_id=<?php echo $s_id; ?>" class="btn btn-outline btn-xs">History</a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="panel-card" aria-label="Learner profile and quick learning actions">
                <div class="panel-card-header">
                    <h2>Learner Profile &amp; Quick Learning Actions</h2>
                    <span class="badge-pill badge-pill--success">Active</span>
                </div>

                <div class="profile-identity" style="margin-bottom:1.25rem;">
                    <span class="profile-avatar" aria-hidden="true"><?php echo e($initials); ?></span>
                    <div>
                        <h3 style="font-size:1.18rem; margin-bottom:0.14rem;"><?php echo e($student_name); ?></h3>
                        <p style="font-size:0.86rem; color:var(--text-muted);"><?php echo e($student_code); ?> &middot; Cambridge Lower Secondary</p>
                    </div>
                </div>

                <div class="quick-tile-grid">
                    <a href="view_notes.php" class="quick-tile">
                        <div><strong>Browse Revision Notes</strong><span>Modular Business &amp; Commerce units</span></div>
                        <span class="quick-tile-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="take_quiz.php" class="quick-tile">
                        <div><strong>Launch Quiz Arena</strong><span>Wavy live progress &amp; instant feedback</span></div>
                        <span class="quick-tile-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="progress_history.php" class="quick-tile">
                        <div><strong>Progress History Log</strong><span>Filter &amp; track every attempt</span></div>
                        <span class="quick-tile-arrow" aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="generate_pdf.php" class="quick-tile" data-loader-label="Generating PDF dossier…">
                        <div><strong>Export PDF Dossier</strong><span>Printable FPDF academic report</span></div>
                        <span class="quick-tile-arrow" aria-hidden="true">&darr;</span>
                    </a>
                </div>
            </section>

            <section class="panel-card" aria-labelledby="recentSnapshotHeading">
                <div class="panel-card-header">
                    <h2 id="recentSnapshotHeading">Recent Assessment Snapshot</h2>
                    <div class="m3e-btn-group m3e-btn-group--wrap">
                        <a href="progress_history.php" class="btn btn-tonal btn-pill">View All &rarr;</a>
                        <a href="generate_pdf.php" class="btn btn-primary btn-pill" data-loader-label="Generating PDF dossier…">Download PDF Report</a>
                    </div>
                </div>

                <?php if (!empty($recent_attempts)): ?>
                    <div class="table-scroll" role="region" aria-label="Recent assessment snapshot" tabindex="0">
                        <table class="data-table">
                            <caption class="sr-only">Five most recent quiz attempts with scores and dates</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Attempt ID</th>
                                    <th scope="col">Subject Track</th>
                                    <th scope="col">Result</th>
                                    <th scope="col">Score (%)</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_attempts as $row): ?>
                                    <?php
                                    $score = (float) $row['score_percentage'];
                                    $meta = fimi_status_meta($score, false);
                                    $sid = (int) $row['subject_id'];
                                    ?>
                                    <tr>
                                        <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></td>
                                        <td><?php echo e($row['subject_name']); ?></td>
                                        <td class="tabular-nums"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?> Correct</td>
                                        <td><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?></span></td>
                                        <td class="tabular-nums"><?php echo e(date('Y-m-d', strtotime($row['attempt_date']))); ?></td>
                                        <td class="col-actions">
                                            <?php if ($score < 50.0): ?>
                                                <a href="view_notes.php?subject_id=<?php echo $sid; ?>" class="table-action-btn table-action-btn--view">Revise Notes</a>
                                            <?php else: ?>
                                                <a href="take_quiz.php?subject_id=<?php echo $sid; ?>" class="table-action-btn table-action-btn--edit">Retake</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M9.5 9a2.5 2.5 0 1 1 3.8 2.1c-.8.5-1.3 1-1.3 1.9" />
                                <line x1="12" y1="16.8" x2="12.01" y2="16.8" />
                            </svg>
                        </div>
                        <h3>No quiz attempts recorded yet</h3>
                        <p>Start your first subject assessment to build your revision progress history.</p>
                        <a href="take_quiz.php" class="btn btn-primary btn-pill">Take First Quiz &rarr;</a>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>