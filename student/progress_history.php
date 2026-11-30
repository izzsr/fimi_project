<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Student');

$page_title  = 'My Revision Progress Log | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'results';

$student_name = $_SESSION['full_name'] ?? 'Lingeshevaran A/L Vejanthern';

$sample_attempts = [
    [
        'id'            => '#104',
        'subject'       => 'Cambridge Business',
        'total'         => 10,
        'correct'       => 9,
        'score'         => '90.0%',
        'badge_class'   => 'badge-pill--success',
        'attempt_date'  => '2026-10-24',
    ],
    [
        'id'            => '#098',
        'subject'       => 'Cambridge Commerce',
        'total'         => 10,
        'correct'       => 8,
        'score'         => '80.0%',
        'badge_class'   => '',
        'attempt_date'  => '2026-10-22',
    ],
    [
        'id'            => '#082',
        'subject'       => 'Cambridge Business',
        'total'         => 10,
        'correct'       => 7,
        'score'         => '70.0%',
        'badge_class'   => 'badge-pill--warning',
        'attempt_date'  => '2026-10-18',
    ],
];

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Personal Revision Record</span>
            <h1>My Revision Progress Log</h1>
            <p>Laporan Kemajuan Ulang Kaji</p>
        </section>

        <!-- Student Profile & KPI Summary Card (UI-05) -->
        <section class="profile-kpi-card" aria-label="Student progress summary">
            <div class="profile-header-grid">
                <div class="profile-identity">
                    <span class="avatar-circle" aria-hidden="true">LV</span>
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
                    <div class="kpi-value">14</div>
                    <span class="kpi-sub">Across both subjects</span>
                </div>

                <div class="kpi-box kpi-box--success">
                    <span class="kpi-label">Overall Cumulative Average Score</span>
                    <div class="kpi-value">84.5%</div>
                    <span class="kpi-sub">All 14 logged attempts</span>
                </div>
            </div>
        </section>

        <!-- Historical Attempt Log Table -->
        <section class="inventory-card" aria-label="Historical attempt log">
            <div class="inventory-card-head">
                <h2>Historical Attempt Log</h2>
                <span class="inventory-count-pill">3 recent attempts of 14</span>
            </div>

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
                        <?php foreach ($sample_attempts as $attempt): ?>
                            <tr>
                                <td data-label="Attempt ID">
                                    <a href="quiz_process.php" class="action-edit"><?php echo htmlspecialchars($attempt['id'], ENT_QUOTES, 'UTF-8'); ?></a>
                                </td>
                                <td data-label="Subject Track"><?php echo htmlspecialchars($attempt['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Total Questions"><?php echo (int) $attempt['total']; ?></td>
                                <td data-label="Correct Count"><?php echo (int) $attempt['correct']; ?></td>
                                <td data-label="Score (%)">
                                    <span class="badge-pill <?php echo htmlspecialchars($attempt['badge_class'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($attempt['score'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-label="Date &amp; Timestamp"><?php echo htmlspecialchars($attempt['attempt_date'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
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
                Generates an auditable, timestamped PDF revision report formatted via FPDF.
            </p>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>