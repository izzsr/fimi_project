<?php
require_once __DIR__ . '/../includes/auth_guard.php';
fimi_require_auth('Teacher');

$page_title  = 'Teacher Workstation | FiMi (FitMind)';
$page_layout = 'teacher';

$teacher_name = $_SESSION['full_name'] ?? 'Ranjenii Subramaniam';

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Teacher / Admin Workstation &middot; TC0000001</span>
            <h1>Cohort Oversight &amp; Curriculum Control</h1>
            <p>Manage Cambridge Year 9 Business &amp; Commerce revision units, MCQ banks, and student progress.</p>
        </section>

        <!-- Action Bar (Matches UI-06) -->
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <!-- Cohort KPI Summary -->
        <section class="kpi-grid-4" aria-label="Cohort metrics">
            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Active Year 9 Students</span>
                <div class="kpi-value">24</div>
                <span class="kpi-sub">Enrolled in Business &amp; Commerce</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Total Quiz Attempts</span>
                <div class="kpi-value">68</div>
                <span class="kpi-sub">Immutable audit records</span>
            </article>

            <article class="kpi-box kpi-box--success">
                <span class="kpi-label">Cohort Average Score</span>
                <div class="kpi-value">78.4%</div>
                <span class="kpi-sub">Across all assessments</span>
            </article>

            <article class="kpi-box kpi-box--danger">
                <span class="kpi-label">Low-Performance Flags (&lt;50%)</span>
                <div class="kpi-value">2</div>
                <span class="kpi-sub">Students needing support</span>
            </article>
        </section>

        <!-- Recent Cohort Attempts Preview -->
        <section class="inventory-card">
            <div class="inventory-card-head">
                <h2>Recent Student Cohort Activity</h2>
                <a href="student_logs.php" class="action-edit">View All Cohort Logs &rarr;</a>
            </div>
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
                        <tr>
                            <td data-label="Attempt ID"><strong>#104</strong></td>
                            <td data-label="Student Name">Lingeshevaran A/L Vejanthern</td>
                            <td data-label="Subject Track">Cambridge Business</td>
                            <td data-label="Score (%)"><span class="badge-pill badge-pill--success">90.0%</span></td>
                            <td data-label="Status"><span class="text-success font-semibold">EXCELLENT PASS</span></td>
                            <td data-label="Date">2026-10-24</td>
                        </tr>
                        <tr>
                            <td data-label="Attempt ID"><strong>#095</strong></td>
                            <td data-label="Student Name">Muhammad Mukhriz bin Hasanul Isyraf</td>
                            <td data-label="Subject Track">Cambridge Commerce</td>
                            <td data-label="Score (%)"><span class="badge-pill badge-pill--danger">40.0%</span></td>
                            <td data-label="Status"><span class="text-danger font-semibold">NEEDS SUPPORT (&lt;50%)</span></td>
                            <td data-label="Date">2026-10-21</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>