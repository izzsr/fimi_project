<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$page_title  = 'My Revision Progress Log | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'results';

$student_id   = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';

// Compute initials dynamically from student name
$parts    = preg_split('/\s+/', trim($student_name)) ?: [];
$initials = '';
foreach (array_slice($parts, 0, 2) as $part) {
    $initials .= strtoupper(mb_substr($part, 0, 1));
}
if ($initials === '') {
    $initials = 'ST';
}

$total_attempts = 0;
$avg_score      = 0.0;
$attempts       = [];
$db_msg         = '';

if ($pdo instanceof PDO) {
    try {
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

        $hist_stmt = $pdo->prepare(
            'SELECT qa.attempt_id, qa.total_question, qa.correct_count, qa.score_percentage, qa.attempt_date,
                    s.subject_name
             FROM quiz_attempt qa
             INNER JOIN subject s ON s.subject_id = qa.subject_id
             WHERE qa.user_id = :uid
             ORDER BY qa.attempt_date DESC, qa.attempt_id DESC'
        );
        $hist_stmt->execute([':uid' => $student_id]);
        $attempts = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('[FiMi Progress History Error] ' . $e->getMessage());
        $db_msg = 'Unable to load your attempt history right now.';
    }
} else {
    $db_msg = 'Database connection is unavailable.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Personal Revision Record &middot; <?php echo htmlspecialchars($student_code, ENT_QUOTES, 'UTF-8'); ?></span>
            <h1>My Revision Progress Log</h1>
            <p>Laporan Kemajuan Ulang Kaji</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($db_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Student Profile & KPI Summary Card (UI-05) -->
        <section class="profile-kpi-card" aria-label="Student progress summary">
            <div class="profile-header-grid">
                <div class="profile-identity">
                    <span class="avatar-circle" aria-hidden="true"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                    <div>
                        <span class="kpi-caption-top">Student Name</span>
                        <h2 class="profile-name"><?php echo htmlspecialchars($student_name, ENT_QUOTES, 'UTF-8'); ?></h2>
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
                    <div class="kpi-value"><?php echo htmlspecialchars(number_format($avg_score, 1), ENT_QUOTES, 'UTF-8'); ?>%</div>
                    <span class="kpi-sub">All <?php echo $total_attempts; ?> logged attempt(s)</span>
                </div>
            </div>
        </section>

        <!-- Historical Attempt Log Table -->
        <section class="inventory-card" aria-label="Historical attempt log">
            <div class="inventory-card-head">
                <h2>Historical Attempt Log</h2>
                <span class="inventory-count-pill"><?php echo count($attempts); ?> logged attempt(s)</span>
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
                                $pill  = ($score >= 85.0)
                                    ? 'badge-pill--success'
                                    : (($score >= 75.0) ? '' : (($score >= 50.0) ? 'badge-pill--warning' : 'badge-pill--danger'));
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo htmlspecialchars(fimi_format_code('AT', (int) $attempt['attempt_id']), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Subject Track"><?php echo htmlspecialchars($attempt['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Total Questions"><?php echo (int) $attempt['total_question']; ?></td>
                                    <td data-label="Correct Count"><?php echo (int) $attempt['correct_count']; ?></td>
                                    <td data-label="Score (%)">
                                        <span class="badge-pill <?php echo $pill; ?>">
                                            <?php echo htmlspecialchars(number_format($score, 1) . '%', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Date &amp; Timestamp"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($attempt['attempt_date'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>You have not completed any quizzes yet. <a href="take_quiz.php">Launch your first assessment</a> to log progress.</p>
                </div>
            <?php endif; ?>
        </section>

        <!-- Printable Official FPDF Report Trigger -->
        <section class="pdf-export-banner" aria-label="PDF progress dossier export">
            <a href="generate_pdf.php" class="btn btn-primary btn-lg">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="12" y1="18" x2="12" y2="12"></line>
                    <polyline points="9 15 12 18 15 15"></polyline>
                </svg>
                <span>Download Printable Official PDF Report (Laporan Kemajuan Ulang Kaji)</span>
            </a>
            <p class="pdf-export-note">
                Generates an auditable, timestamped PDF revision report from your database records via FPDF.
            </p>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>