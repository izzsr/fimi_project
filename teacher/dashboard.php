<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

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

        $rec_stmt = $pdo->query(
            'SELECT qa.attempt_id, qa.score_percentage, qa.attempt_date,
                    u.full_name AS student_name, s.subject_name
             FROM quiz_attempt qa
             INNER JOIN user u ON u.user_id = qa.user_id
             INNER JOIN subject s ON s.subject_id = qa.subject_id
             ORDER BY qa.attempt_date DESC, qa.attempt_id DESC
             LIMIT 5'
        );
        $recent_cohort = $rec_stmt ? $rec_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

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
    $db_msg = 'Database connection is unavailable.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Teacher / Admin Workstation &middot; <?php echo htmlspecialchars($teacher_code, ENT_QUOTES, 'UTF-8'); ?></span>
            <h1>Cohort Oversight &amp; Curriculum Control</h1>
            <p>Manage Cambridge Year 9 Business &amp; Commerce revision units, MCQ banks, and student progress.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($db_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Action Bar -->
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <!-- Live Cohort KPI Summary -->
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
                <div class="kpi-value"><?php echo htmlspecialchars(number_format($cohort_avg, 1), ENT_QUOTES, 'UTF-8'); ?>%</div>
                <span class="kpi-sub">Across all assessments</span>
            </article>

            <article class="kpi-box <?php echo $flagged_attempts > 0 ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <span class="kpi-label">Low-Performance Flags (&lt;50%)</span>
                <div class="kpi-value"><?php echo $flagged_attempts; ?></div>
                <span class="kpi-sub">
                    <a href="student_logs.php?status=flagged" style="color:inherit; text-decoration:underline;">Inspect flagged attempts &rarr;</a>
                </span>
            </article>
        </section>

        <!-- Recent Cohort Attempts Preview -->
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
                                if ($score < 50.0) {
                                    $pill       = 'badge-pill--danger';
                                    $status_txt = 'NEEDS SUPPORT (<50%)';
                                    $txt_cls    = 'text-danger';
                                } elseif ($score >= 85.0) {
                                    $pill       = 'badge-pill--success';
                                    $status_txt = 'EXCELLENT PASS';
                                    $txt_cls    = 'text-success';
                                } elseif ($score >= 75.0) {
                                    $pill       = '';
                                    $status_txt = 'PASS';
                                    $txt_cls    = 'text-success';
                                } else {
                                    $pill       = 'badge-pill--warning';
                                    $status_txt = 'MODERATE PASS';
                                    $txt_cls    = 'text-muted';
                                }
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo htmlspecialchars(fimi_format_code('AT', (int) $row['attempt_id']), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Student Name"><?php echo htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Subject Track"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Score (%)"><span class="badge-pill <?php echo $pill; ?>"><?php echo htmlspecialchars(number_format($score, 1) . '%', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td data-label="Status"><span class="<?php echo $txt_cls; ?> font-semibold"><?php echo $status_txt; ?></span></td>
                                    <td data-label="Date"><?php echo htmlspecialchars(date('Y-m-d', strtotime($row['attempt_date'])), ENT_QUOTES, 'UTF-8'); ?></td>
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

        <!-- Recent Support Inquiries (FR-14) -->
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
                                    <td data-label="Sender"><strong><?php echo htmlspecialchars($inq['sender_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Email"><?php echo htmlspecialchars($inq['sender_email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Message"><?php echo htmlspecialchars($inq['message'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Submitted At"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($inq['submitted_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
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