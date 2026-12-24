<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

$page_title  = 'Teacher Workstation | FiMi (FitMind)';
$page_layout = 'teacher';

$teacher_id   = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$active_students  = 0;
$total_attempts   = 0;
$cohort_avg       = 0.0;
$flagged_attempts = 0;
$recent_cohort    = [];
$recent_inquiries = [];
$db_msg           = '';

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
            $total_attempts   = (int) $agg_row['total_attempts'];
            $cohort_avg       = (float) $agg_row['cohort_avg'];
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

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Teacher / Admin Workstation &middot; <?php echo e($teacher_code); ?></span>
            <h1>Cohort Oversight &amp; Curriculum Control</h1>
            <p>Manage Cambridge Year 9 Business &amp; Commerce revision units, MCQ banks, and student progress.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <section class="kpi-grid-4" aria-label="Cohort metrics">
            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Active Year 9 Students</span>
                <div class="kpi-value"><?php echo $active_students; ?></div>
                <span class="kpi-sub">Registered active accounts</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Total Quiz Attempts</span>
                <div class="kpi-value"><?php echo $total_attempts; ?></div>
                <span class="kpi-sub">Immutable audit records</span>
            </article>

            <article class="kpi-box <?php echo ($total_attempts > 0 && $cohort_avg < 50.0) ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <span class="kpi-label">Cohort Average Score</span>
                <div class="kpi-value"><?php echo e(number_format($cohort_avg, 1)); ?>%</div>
                <span class="kpi-sub"><?php echo $total_attempts > 0 ? 'Grade ' . e(fimi_grade($cohort_avg)) : 'No attempts yet'; ?></span>
            </article>

            <article class="kpi-box <?php echo $flagged_attempts > 0 ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <span class="kpi-label">Low-Performance Flags (&lt;50%)</span>
                <div class="kpi-value"><?php echo $flagged_attempts; ?></div>
                <span class="kpi-sub">
                    <a href="student_logs.php?status=flagged" style="color:inherit; text-decoration:underline;">Inspect flagged attempts &rarr;</a>
                </span>
            </article>
        </section>

        <section class="inventory-card">
            <div class="inventory-card-head">
                <h2>Recent Student Cohort Activity</h2>
                <a href="student_logs.php" class="action-edit">View All Cohort Logs &rarr;</a>
            </div>

            <?php if (!empty($recent_cohort)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Attempt ID</th>
                                <th>Student Name</th>
                                <th>Subject Track</th>
                                <th>Score (%)</th>
                                <th>Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_cohort as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                $meta  = fimi_status_meta($score, true);
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></strong></td>
                                    <td data-label="Student Name"><?php echo e($row['student_name']); ?></td>
                                    <td data-label="Subject Track"><?php echo e($row['subject_name']); ?></td>
                                    <td data-label="Score (%)"><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '%'); ?></span></td>
                                    <td data-label="Status"><span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span></td>
                                    <td data-label="Date"><?php echo e(date('Y-m-d', strtotime($row['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No student quiz attempts recorded yet.</p>
                </div>
            <?php endif; ?>
        </section>

        <section class="inventory-card" aria-label="Recent support inquiries">
            <div class="inventory-card-head">
                <h2>Recent Support &amp; Feedback Inquiries (FR-14)</h2>
                <span class="inventory-count-pill"><?php echo count($recent_inquiries); ?> recent</span>
            </div>

            <?php if (!empty($recent_inquiries)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Sender</th>
                                <th>Email</th>
                                <th>Message</th>
                                <th>Submitted At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_inquiries as $inq): ?>
                                <tr>
                                    <td data-label="Sender"><strong><?php echo e($inq['sender_name']); ?></strong></td>
                                    <td data-label="Email"><?php echo e($inq['sender_email']); ?></td>
                                    <td data-label="Message"><?php echo e($inq['message']); ?></td>
                                    <td data-label="Submitted At"><?php echo e(date('Y-m-d H:i', strtotime($inq['submitted_at']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No public or student support inquiries submitted yet.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>