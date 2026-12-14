<?php
require_once __DIR__ . '/../includes/auth_guard.php';
fimi_require_auth('Teacher');

$page_title  = 'Student Cohort Log | Teacher Workstation';
$page_layout = 'teacher';

$filter_status  = $_GET['status'] ?? 'all';
$filter_subject = $_GET['subject'] ?? 'all';

$cohort_logs = [
    [
        'attempt_id' => '#104',
        'student_id' => 'ST0000001',
        'name'       => 'Lingeshevaran A/L Vejanthern',
        'subject'    => 'Cambridge Business',
        'score_num'  => 90.0,
        'date'       => '2026-10-24',
    ],
    [
        'attempt_id' => '#098',
        'student_id' => 'ST0000001',
        'name'       => 'Lingeshevaran A/L Vejanthern',
        'subject'    => 'Cambridge Commerce',
        'score_num'  => 80.0,
        'date'       => '2026-10-22',
    ],
    [
        'attempt_id' => '#095',
        'student_id' => 'ST0000002',
        'name'       => 'Muhammad Mukhriz bin Hasanul Isyraf',
        'subject'    => 'Cambridge Commerce',
        'score_num'  => 40.0,
        'date'       => '2026-10-21',
    ],
    [
        'attempt_id' => '#091',
        'student_id' => 'ST0000003',
        'name'       => 'Fariz Zafran bin Mohd Fadzil',
        'subject'    => 'Cambridge Business',
        'score_num'  => 45.0,
        'date'       => '2026-10-20',
    ],
    [
        'attempt_id' => '#082',
        'student_id' => 'ST0000001',
        'name'       => 'Lingeshevaran A/L Vejanthern',
        'subject'    => 'Cambridge Business',
        'score_num'  => 70.0,
        'date'       => '2026-10-18',
    ],
];

$filtered_logs = array_filter($cohort_logs, function (array $row) use ($filter_status, $filter_subject): bool {
    if ($filter_status === 'flagged' && $row['score_num'] >= 50.0) {
        return false;
    }
    if ($filter_subject !== 'all' && $row['subject'] !== $filter_subject) {
        return false;
    }
    return true;
});

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-outline">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-primary">View Student Cohort Log</a>
            <a href="dashboard.php" class="btn btn-outline">&larr; Workstation Home</a>
        </div>

        <!-- Cohort Filter Bar -->
        <section class="filter-bar-card" aria-label="Filter student cohort logs">
            <form action="student_logs.php" method="GET" class="filter-bar-grid">
                <div class="form-group mb-0">
                    <label for="cohort_subject" class="form-label">Subject Track</label>
                    <select id="cohort_subject" name="subject" class="form-control">
                        <option value="all" <?php echo $filter_subject === 'all' ? 'selected' : ''; ?>>All Subjects</option>
                        <option value="Cambridge Business" <?php echo $filter_subject === 'Cambridge Business' ? 'selected' : ''; ?>>Cambridge Business</option>
                        <option value="Cambridge Commerce" <?php echo $filter_subject === 'Cambridge Commerce' ? 'selected' : ''; ?>>Cambridge Commerce</option>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="cohort_status" class="form-label">Performance Threshold</label>
                    <select id="cohort_status" name="status" class="form-control">
                        <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Attempts</option>
                        <option value="flagged" <?php echo $filter_status === 'flagged' ? 'selected' : ''; ?>>Low-Performance Flags (&lt; 50%)</option>
                    </select>
                </div>

                <div class="filter-btn-wrap">
                    <button type="submit" class="btn btn-primary btn-block">Apply Filter</button>
                </div>
            </form>
        </section>

        <!-- Cohort Attempt Log Table -->
        <section class="inventory-card" aria-label="Student cohort assessment logs">
            <div class="inventory-card-head">
                <h2>Student Cohort Assessment Logs (FR-11 Oversight)</h2>
                <span class="inventory-count-pill"><?php echo count($filtered_logs); ?> records</span>
            </div>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Attempt ID</th>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Subject Track</th>
                            <th>Score (%)</th>
                            <th>Status Flag</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filtered_logs as $row): ?>
                            <?php
                            $score = $row['score_num'];
                            if ($score < 50.0) {
                                $pill = 'badge-pill--danger';
                                $flag_label = 'LOW PERFORMANCE (<50%)';
                                $flag_class = 'text-danger';
                            } elseif ($score >= 85.0) {
                                $pill = 'badge-pill--success';
                                $flag_label = 'EXCELLENT PASS';
                                $flag_class = 'text-success';
                            } elseif ($score >= 75.0) {
                                $pill = '';
                                $flag_label = 'PASS';
                                $flag_class = 'text-success';
                            } else {
                                $pill = 'badge-pill--warning';
                                $flag_label = 'MODERATE PASS';
                                $flag_class = 'text-muted';
                            }
                            ?>
                            <tr>
                                <td data-label="Attempt ID"><strong><?php echo htmlspecialchars($row['attempt_id'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td data-label="Student ID"><?php echo htmlspecialchars($row['student_id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Student Name"><?php echo htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Subject Track"><?php echo htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Score (%)">
                                    <span class="badge-pill <?php echo $pill; ?>">
                                        <?php echo htmlspecialchars(number_format($score, 1) . '%', ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td data-label="Status Flag">
                                    <span class="<?php echo $flag_class; ?> font-semibold"><?php echo $flag_label; ?></span>
                                </td>
                                <td data-label="Date"><?php echo htmlspecialchars($row['date'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>