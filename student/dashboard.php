<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Student');

$page_title  = 'Student Dashboard | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'dashboard';

$student_name = $_SESSION['full_name'] ?? 'Lingeshevaran A/L Vejanthern';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Student Portal &middot; ST0000001</span>
            <h1>Welcome back, <?php echo htmlspecialchars($student_name, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Track your Cambridge Lower Secondary Year 9 Business &amp; Commerce revision progress.</p>
        </section>

        <!-- 4-Card KPI Overview -->
        <section class="kpi-grid-4" aria-label="Student performance metrics">
            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Total Attempts Logged</span>
                <div class="kpi-value">14</div>
                <span class="kpi-sub">Across both subjects</span>
            </article>

            <article class="kpi-box kpi-box--success">
                <span class="kpi-label">Cumulative Average</span>
                <div class="kpi-value">84.5%</div>
                <span class="kpi-sub">Excellent standing</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Latest Quiz Score</span>
                <div class="kpi-value">90.0%</div>
                <span class="kpi-sub">Cambridge Business (#104)</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Revision Modules</span>
                <div class="kpi-value">2</div>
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
                        <tr>
                            <td data-label="Attempt ID"><strong>#104</strong></td>
                            <td data-label="Subject Track">Cambridge Business</td>
                            <td data-label="Result">9 / 10 Correct</td>
                            <td data-label="Score (%)"><span class="badge-pill badge-pill--success">90.0%</span></td>
                            <td data-label="Date">2026-10-24</td>
                        </tr>
                        <tr>
                            <td data-label="Attempt ID"><strong>#098</strong></td>
                            <td data-label="Subject Track">Cambridge Commerce</td>
                            <td data-label="Result">8 / 10 Correct</td>
                            <td data-label="Score (%)"><span class="badge-pill">80.0%</span></td>
                            <td data-label="Date">2026-10-22</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>