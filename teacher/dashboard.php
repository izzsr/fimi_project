<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

$page_title = 'Teacher Workstation | FiMi (FitMind)';
$page_layout = 'teacher';

$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$active_students = 0;
$total_attempts = 0;
$cohort_avg = 0.0;
$flagged_attempts = 0;
$recent_cohort = [];
$recent_inquiries = [];
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $active_students = (int) $pdo->query("SELECT COUNT(*) FROM user WHERE role = 'Student' AND is_active = 1")->fetchColumn();

        $agg_row = $pdo->query(
            'SELECT COUNT(*) AS total_attempts,
                    COALESCE(AVG(score_percentage), 0) AS cohort_avg,
                    COALESCE(SUM(CASE WHEN score_percentage < 50.00 THEN 1 ELSE 0 END), 0) AS flagged_count
             FROM quiz_attempt'
        )->fetch(PDO::FETCH_ASSOC);

        if ($agg_row) {
            $total_attempts = (int) $agg_row['total_attempts'];
            $cohort_avg = (float) $agg_row['cohort_avg'];
            $flagged_attempts = (int) $agg_row['flagged_count'];
        }

        $recent_cohort = fimi_get_cohort_logs($pdo, 0, 'all', '', 5, 0);

        $inq_stmt = $pdo->query(
            'SELECT inquiry_id, sender_name, sender_email, message, submitted_at
             FROM inquiry
             ORDER BY submitted_at DESC, inquiry_id DESC
             LIMIT 5'
        );
        $recent_inquiries = $inq_stmt ? $inq_stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        error_log('[FiMi Teacher Dashboard Error] ' . $e->getMessage());
        $db_msg = 'Unable to load cohort dashboard metrics right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$ring_circ = 238.76; // 2 * pi * 38
$ring_pct = $total_attempts > 0 ? max(0, min(100, $cohort_avg)) : 0;
$ring_offset = round($ring_circ * (1 - $ring_pct / 100), 2);
$ring_tone = ($total_attempts > 0 && $cohort_avg < 50.0) ? 'm3e-ring-fill--danger' : 'm3e-ring-fill--success';
$ring_label = $total_attempts > 0
    ? 'Cohort average ' . number_format($cohort_avg, 1) . ' percent, Grade ' . fimi_grade($cohort_avg)
    : 'No student quiz attempts recorded yet';

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Cohort Oversight &amp; Curriculum Control</h1>
                <p>Manage Business &amp; Commerce revision units, MCQ banks, and student progress.</p>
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
                        <span class="m3e-ring-value"><?php echo $total_attempts > 0 ? e(number_format($cohort_avg, 0) . '%') : '—'; ?></span>
                        <span class="m3e-ring-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($cohort_avg)) : 'Cohort'; ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="kpi-grid-4" aria-label="Cohort metrics">
            <article class="kpi-box kpi-box--primary">
                <div class="kpi-copy">
                    <span class="kpi-label">Active Students</span>
                    <div class="kpi-value"><?php echo $active_students; ?></div>
                    <span class="kpi-sub">Registered active accounts</span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                        <circle cx="9" cy="7" r="4" />
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                        <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <div class="kpi-copy">
                    <span class="kpi-label">Total Quiz Attempts</span>
                    <div class="kpi-value"><?php echo $total_attempts; ?></div>
                    <span class="kpi-sub">Immutable audit records</span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box <?php echo ($total_attempts > 0 && $cohort_avg < 50.0) ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">Cohort Average Score</span>
                    <div class="kpi-value"><?php echo e(number_format($cohort_avg, 1)); ?>%</div>
                    <span class="kpi-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($cohort_avg)) : 'No attempts yet'; ?></span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="12" cy="12" r="9" />
                        <polyline points="9 12 11 14 15 10" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box <?php echo $flagged_attempts > 0 ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">Low-Performance Flags (&lt;50%)</span>
                    <div class="kpi-value"><?php echo $flagged_attempts; ?></div>
                    <span class="kpi-sub">
                        <a href="student_logs.php?status=flagged" class="kpi-link-inline">Inspect flagged attempts &rarr;</a>
                    </span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                        <line x1="12" y1="9" x2="12" y2="13" />
                        <line x1="12" y1="17" x2="12.01" y2="17" />
                    </svg>
                </span>
            </article>
        </section>

        <div class="stacked-panels">
            <article class="panel-card" aria-labelledby="recentCohortHeading">
                <div class="panel-card-header">
                    <h2 id="recentCohortHeading">Recent Student Cohort Activity</h2>
                    <a href="student_logs.php" class="btn btn-tonal btn-pill">View All Logs &rarr;</a>
                </div>

                <?php if (!empty($recent_cohort)): ?>
                    <div class="table-scroll" role="region" aria-label="Recent student cohort activity" tabindex="0">
                        <table class="data-table">
                            <caption class="sr-only">Five most recent student quiz attempts across tracks</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Attempt</th>
                                    <th scope="col">Student</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Score</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_cohort as $row): ?>
                                    <?php
                                    $score = (float) $row['score_percentage'];
                                    $meta = fimi_status_meta($score, true);
                                    ?>
                                    <tr>
                                        <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></td>
                                        <td><?php echo e($row['student_name']); ?></td>
                                        <td><?php echo e($row['subject_name']); ?></td>
                                        <td><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '%'); ?></span></td>
                                        <td><span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span></td>
                                        <td class="tabular-nums"><?php echo e(date('Y-m-d', strtotime($row['attempt_date']))); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No student quiz attempts recorded yet.</p>
                    </div>
                <?php endif; ?>
            </article>

            <article class="panel-card panel-card--tinted" aria-labelledby="supportInquiriesHeading">
                <div class="panel-card-header">
                    <h2 id="supportInquiriesHeading">Support Inquiries (FR-14)</h2>
                    <span class="inventory-count-pill"><?php echo count($recent_inquiries); ?> recent</span>
                </div>

                <?php if (!empty($recent_inquiries)): ?>
                    <div class="inquiry-feed">
                        <?php foreach ($recent_inquiries as $inq): ?>
                            <div class="inquiry-item">
                                <div class="inquiry-item-head">
                                    <strong><?php echo e($inq['sender_name']); ?></strong>
                                    <span class="inquiry-item-meta"><?php echo e(date('Y-m-d H:i', strtotime($inq['submitted_at']))); ?></span>
                                </div>
                                <div class="inquiry-item-meta" style="margin-bottom:0.35rem;"><?php echo e($inq['sender_email']); ?></div>
                                <p><?php echo e($inq['message']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No public or student support inquiries submitted yet.</p>
                    </div>
                <?php endif; ?>
            </article>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>