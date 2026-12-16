<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$page_title  = 'Student Dashboard | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'dashboard';

$student_id   = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';

$total_attempts  = 0;
$avg_score       = 0.0;
$latest_attempt  = null;
$active_modules  = 0;
$recent_attempts = [];
$db_msg          = '';

if ($pdo instanceof PDO) {
    try {
        // 1. Aggregate student KPIs
        $kpi_stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total_attempts,
                    COALESCE(AVG(score_percentage), 0) AS avg_score
             FROM quiz_attempt
             WHERE user_id = :uid'
        );
        $kpi_stmt->execute([':uid' => $student_id]);
        $kpi_row = $kpi_stmt->fetch(PDO::FETCH_ASSOC);

        if ($kpi_row) {
            $total_attempts = (int) $kpi_row['total_attempts'];
            $avg_score      = (float) $kpi_row['avg_score'];
        }

        // 2. Active revision notes count
        $mod_stmt = $pdo->query(
            'SELECT COUNT(*)
             FROM revision_note rn
             INNER JOIN subject s ON s.subject_id = rn.subject_id
             WHERE rn.is_active = 1 AND s.is_active = 1'
        );
        $active_modules = $mod_stmt ? (int) $mod_stmt->fetchColumn() : 0;

        // 3. Recent 5 quiz attempts
        $rec_stmt = $pdo->prepare(
            'SELECT qa.attempt_id, qa.total_question, qa.correct_count, qa.score_percentage, qa.attempt_date,
                    s.subject_name
             FROM quiz_attempt qa
             INNER JOIN subject s ON s.subject_id = qa.subject_id
             WHERE qa.user_id = :uid
             ORDER BY qa.attempt_date DESC, qa.attempt_id DESC
             LIMIT 5'
        );
        $rec_stmt->execute([':uid' => $student_id]);
        $recent_attempts = $rec_stmt->fetchAll(PDO::FETCH_ASSOC);
        $latest_attempt  = $recent_attempts[0] ?? null;
    } catch (Throwable $e) {
        error_log('[FiMi Student Dashboard Error] ' . $e->getMessage());
        $db_msg = 'Unable to load dashboard metrics right now.';
    }
} else {
    $db_msg = 'Database connection is unavailable.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Student Portal &middot; <?php echo htmlspecialchars($student_code, ENT_QUOTES, 'UTF-8'); ?></span>
            <h1>Welcome back, <?php echo htmlspecialchars($student_name, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Track your Cambridge Lower Secondary Year 9 Business &amp; Commerce revision progress.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($db_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- 4-Card Live KPI Overview -->
        <section class="kpi-grid-4" aria-label="Student performance metrics">
            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Total Attempts Logged</span>
                <div class="kpi-value"><?php echo $total_attempts; ?></div>
                <span class="kpi-sub">Across all subjects</span>
            </article>

            <article class="kpi-box <?php echo ($total_attempts > 0 && $avg_score < 50.0) ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                <span class="kpi-label">Cumulative Average</span>
                <div class="kpi-value"><?php echo htmlspecialchars(number_format($avg_score, 1), ENT_QUOTES, 'UTF-8'); ?>%</div>
                <span class="kpi-sub">
                    <?php
                    if ($total_attempts === 0) {
                        echo 'No attempts yet';
                    } elseif ($avg_score >= 75.0) {
                        echo 'Excellent standing';
                    } elseif ($avg_score >= 50.0) {
                        echo 'Satisfactory progress';
                    } else {
                        echo 'Needs targeted revision';
                    }
                    ?>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Latest Quiz Score</span>
                <div class="kpi-value">
                    <?php echo $latest_attempt
                        ? htmlspecialchars(number_format((float) $latest_attempt['score_percentage'], 1) . '%', ENT_QUOTES, 'UTF-8')
                        : '&mdash;'; ?>
                </div>
                <span class="kpi-sub">
                    <?php echo $latest_attempt
                        ? htmlspecialchars($latest_attempt['subject_name'] . ' (' . fimi_format_code('AT', (int) $latest_attempt['attempt_id']) . ')', ENT_QUOTES, 'UTF-8')
                        : 'Complete a quiz to begin'; ?>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Revision Modules</span>
                <div class="kpi-value"><?php echo $active_modules; ?></div>
                <span class="kpi-sub">Teacher-vetted units ready</span>
            </article>
        </section>

        <!-- Quick Actions -->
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

        <!-- Recent Activity Snapshot -->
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
                                $pill  = ($score >= 85.0)
                                    ? 'badge-pill--success'
                                    : (($score >= 75.0) ? '' : (($score >= 50.0) ? 'badge-pill--warning' : 'badge-pill--danger'));
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo htmlspecialchars(fimi_format_code('AT', (int) $row['attempt_id']), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Subject Track"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Result"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?> Correct</td>
                                    <td data-label="Score (%)"><span class="badge-pill <?php echo $pill; ?>"><?php echo htmlspecialchars(number_format($score, 1) . '%', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td data-label="Date"><?php echo htmlspecialchars(date('Y-m-d', strtotime($row['attempt_date'])), ENT_QUOTES, 'UTF-8'); ?></td>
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