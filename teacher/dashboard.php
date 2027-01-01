<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Teacher Workstation | FiMi (FitMind)';
$page_layout = 'teacher';

$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$active_students = 0;
$total_attempts = 0;
$cohort_avg = 0.0;
$flagged_attempts = 0;
$inactive_user_attempts = 0;
$subject_stats = [];
$support_students = [];
$recent_cohort = [];
$recent_inquiries = [];
$total_inquiries = 0;
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $active_students = (int) $pdo->query(
            "SELECT COUNT(*) FROM user WHERE role = 'Student' AND is_active = 1"
        )->fetchColumn();

        $agg_row = $pdo->query(
            "SELECT COUNT(*) AS total_attempts,
                    COALESCE(AVG(qa.score_percentage), 0) AS cohort_avg,
                    COALESCE(SUM(CASE WHEN qa.score_percentage < 50.00 THEN 1 ELSE 0 END), 0) AS flagged_count,
                    COALESCE(SUM(CASE WHEN u.is_active = 0 OR u.role <> 'Student' THEN 1 ELSE 0 END), 0) AS non_active_student_attempts
             FROM quiz_attempt qa
             INNER JOIN user u ON u.user_id = qa.user_id"
        )->fetch(PDO::FETCH_ASSOC);

        if ($agg_row) {
            $total_attempts = (int) $agg_row['total_attempts'];
            $cohort_avg = (float) $agg_row['cohort_avg'];
            $flagged_attempts = (int) $agg_row['flagged_count'];
            $inactive_user_attempts = (int) $agg_row['non_active_student_attempts'];
        }

        $subject_stats = fimi_get_subject_cohort_stats($pdo);
        $support_students = fimi_get_students_needing_support($pdo, 8);
        $recent_cohort = fimi_get_cohort_logs($pdo, 0, 'all', '', 5, 0);

        $total_inquiries = fimi_count_inquiries($pdo);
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
                <p>Manage Business &amp; Commerce revision units, MCQ banks, student progress, and parent inquiries.</p>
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

        <!-- Quick Teacher Actions -->
        <div class="teacher-action-bar" aria-label="Quick teacher actions">
            <div class="m3e-btn-group m3e-btn-group--wrap">
                <a href="manage_notes.php?new=1" class="btn btn-primary">+ New Revision Note</a>
                <a href="manage_questions.php?new=1" class="btn btn-tonal">+ New MCQ Question</a>
                <a href="student_logs.php?status=flagged" class="btn btn-outline">Flagged (&lt;50%)</a>
            </div>
            <a href="student_logs.php?export=csv" class="btn btn-outline btn-pill">Export Cohort CSV &darr;</a>
        </div>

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
                    <span class="kpi-sub">
                        <?php echo $inactive_user_attempts > 0
                            ? e('Includes ' . $inactive_user_attempts . ' from inactive/non-student accounts')
                            : 'Immutable audit records'; ?>
                    </span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box <?php echo ($total_attempts > 0 && $cohort_avg < 50.0) ? 'kpi-box--danger' : ($total_attempts > 0 ? 'kpi-box--success' : 'kpi-box--surface'); ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">Cohort Average Score</span>
                    <div class="kpi-value"><?php echo $total_attempts > 0 ? e(number_format($cohort_avg, 1) . '%') : '—'; ?></div>
                    <span class="kpi-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($cohort_avg)) : 'No attempts yet'; ?></span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="12" cy="12" r="9" />
                        <polyline points="9 12 11 14 15 10" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box <?php echo count($support_students) > 0 ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">Students Needing Support</span>
                    <div class="kpi-value"><?php echo count($support_students); ?></div>
                    <span class="kpi-sub">
                        <a href="student_logs.php?status=flagged" class="kpi-link-inline">
                            <?php echo $flagged_attempts; ?> historical attempt(s) &lt;50% &rarr;
                        </a>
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
            <!-- Subject-by-Subject Performance & Pool Health -->
            <?php if (!empty($subject_stats)): ?>
                <article class="panel-card" aria-labelledby="subjectHealthHeading">
                    <div class="panel-card-header">
                        <h2 id="subjectHealthHeading">Subject Performance &amp; Curriculum Health</h2>
                        <span class="inventory-count-pill"><?php echo count($subject_stats); ?> active track(s)</span>
                    </div>

                    <div class="subject-health-grid">
                        <?php foreach ($subject_stats as $st): ?>
                            <?php
                            $s_id = (int) $st['subject_id'];
                            $s_attempts = (int) $st['total_attempts'];
                            $s_avg = (float) $st['avg_score'];
                            $s_notes = (int) $st['active_notes'];
                            $s_qs = (int) $st['active_questions'];
                            $s_flags = (int) $st['flagged_attempts'];
                            $s_meta = $s_attempts > 0 ? fimi_status_meta($s_avg, true) : null;
                            ?>
                            <section class="subject-health-card">
                                <div class="track-card-top">
                                    <span class="curriculum-track-id"><?php echo e(fimi_format_code('SB', $s_id)); ?> &middot; <?php echo e($st['curriculum_level']); ?></span>
                                    <?php if ($s_qs === 0): ?>
                                        <span class="badge-pill badge-pill--danger">No Quiz Questions</span>
                                    <?php elseif ($s_meta): ?>
                                        <span class="badge-pill <?php echo e($s_meta['pill_class']); ?>">
                                            <?php echo e(number_format($s_avg, 1) . '% (' . fimi_grade($s_avg) . ')'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge-pill badge-pill--warning">No Attempts</span>
                                    <?php endif; ?>
                                </div>

                                <h3><?php echo e($st['subject_name']); ?></h3>

                                <div class="subject-health-stats">
                                    <span><strong><?php echo $s_notes; ?></strong> active note(s)</span>
                                    <span><strong><?php echo $s_qs; ?></strong> MCQ item(s)</span>
                                    <span><strong><?php echo $s_attempts; ?></strong> attempt(s)</span>
                                    <span class="<?php echo $s_flags > 0 ? 'text-danger font-semibold' : ''; ?>">
                                        <strong><?php echo $s_flags; ?></strong> flagged (&lt;50%)
                                    </span>
                                </div>

                                <?php if ($s_qs === 0): ?>
                                    <p class="form-hint text-danger font-semibold" style="margin-top:0.5rem;">
                                        Students cannot start a quiz in this subject until at least 1 active question is published.
                                    </p>
                                <?php endif; ?>

                                <div class="subject-health-actions">
                                    <a href="manage_notes.php?subject_id=<?php echo $s_id; ?>" class="btn btn-tonal btn-xs">Notes</a>
                                    <a href="manage_questions.php?subject_id=<?php echo $s_id; ?>" class="btn btn-tonal btn-xs">Questions</a>
                                    <a href="student_logs.php?subject_id=<?php echo $s_id; ?>" class="btn btn-outline btn-xs">Attempts &rarr;</a>
                                </div>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endif; ?>

            <!-- Students Whose Latest Attempt in a Subject is <50% -->
            <article class="panel-card" aria-labelledby="supportWatchlistHeading">
                <div class="panel-card-header">
                    <h2 id="supportWatchlistHeading">Students Currently Needing Support</h2>
                    <span class="inventory-count-pill"><?php echo count($support_students); ?> active flag(s)</span>
                </div>

                <?php if (!empty($support_students)): ?>
                    <p class="form-hint" style="margin-bottom:0.85rem;">
                        Shows active students whose <strong>most recent</strong> quiz attempt in a subject scored below 50%.
                        Students who improved on a retake are cleared from this watchlist automatically.
                    </p>
                    <div class="table-scroll" role="region" aria-label="Students currently needing support" tabindex="0">
                        <table class="data-table">
                            <caption class="sr-only">Active students whose latest attempt in a subject scored below 50 percent</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <th scope="col">Email</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Latest Score</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($support_students as $sup): ?>
                                    <?php $sup_score = (float) $sup['score_percentage']; ?>
                                    <tr>
                                        <td class="col-title"><?php echo e($sup['student_name']); ?></td>
                                        <td class="td-muted"><?php echo e($sup['student_email']); ?></td>
                                        <td><?php echo e($sup['subject_name']); ?></td>
                                        <td><span class="badge-pill badge-pill--danger"><?php echo e(number_format($sup_score, 1) . '% (' . fimi_grade($sup_score) . ')'); ?></span></td>
                                        <td class="tabular-nums"><?php echo e(date('Y-m-d', strtotime($sup['attempt_date']))); ?></td>
                                        <td class="col-actions">
                                            <a href="student_logs.php?q=<?php echo urlencode($sup['student_email']); ?>&amp;subject_id=<?php echo (int) $sup['subject_id']; ?>"
                                               class="table-action-btn table-action-btn--view">View History</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>Great news — no active students have a most recent score below 50%.</p>
                    </div>
                <?php endif; ?>
            </article>

            <!-- Recent Cohort Activity -->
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
                                        <td>
                                            <div class="col-title"><?php echo e($row['student_name']); ?></div>
                                            <div class="td-muted" style="font-size:0.78rem;"><?php echo e($row['student_email']); ?></div>
                                        </td>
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

            <!-- Support Inquiries -->
            <article class="panel-card panel-card--tinted" aria-labelledby="supportInquiriesHeading">
                <div class="panel-card-header">
                    <h2 id="supportInquiriesHeading">Support &amp; Parent Inquiries</h2>
                    <span class="inventory-count-pill">
                        Showing <?php echo count($recent_inquiries); ?> of <?php echo $total_inquiries; ?>
                    </span>
                </div>

                <?php if (!empty($recent_inquiries)): ?>
                    <div class="inquiry-feed">
                        <?php foreach ($recent_inquiries as $inq): ?>
                            <?php
                            $mail_subject = rawurlencode('Re: FiMi Inquiry from ' . $inq['sender_name']);
                            $mailto_href = 'mailto:' . rawurlencode($inq['sender_email']) . '?subject=' . $mail_subject;
                            ?>
                            <div class="inquiry-item">
                                <div class="inquiry-item-head">
                                    <strong><?php echo e($inq['sender_name']); ?></strong>
                                    <span class="inquiry-item-meta"><?php echo e(date('Y-m-d H:i', strtotime($inq['submitted_at']))); ?></span>
                                </div>
                                <p><?php echo e($inq['message']); ?></p>
                                <div class="inquiry-footer">
                                    <span class="inquiry-item-meta inquiry-email"><?php echo e($inq['sender_email']); ?></span>
                                    <a href="<?php echo e($mailto_href); ?>" class="btn btn-tonal btn-xs">Reply via Email</a>
                                </div>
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