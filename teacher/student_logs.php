<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Teacher');

$page_title  = 'Student Cohort Log | Teacher Workstation';
$page_layout = 'teacher';

$filter_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$filter_status     = $_GET['status'] ?? 'all';
$search_q          = trim($_GET['q'] ?? '');

$subjects = [];
$logs     = [];
$db_msg   = '';

if ($pdo instanceof PDO) {
    try {
        $subj_stmt = $pdo->query('SELECT subject_id, subject_name FROM subject WHERE is_active = 1 ORDER BY subject_id ASC');
        $subjects  = $subj_stmt ? $subj_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $sql = 'SELECT qa.attempt_id, qa.total_question, qa.correct_count, qa.score_percentage, qa.attempt_date,
                       u.user_id AS student_uid, u.full_name AS student_name,
                       s.subject_name
                FROM quiz_attempt qa
                INNER JOIN user u ON u.user_id = qa.user_id
                INNER JOIN subject s ON s.subject_id = qa.subject_id
                WHERE 1=1';

        $params = [];

        if ($filter_subject_id > 0) {
            $sql .= ' AND qa.subject_id = :sid';
            $params[':sid'] = $filter_subject_id;
        }

        if ($filter_status === 'flagged') {
            $sql .= ' AND qa.score_percentage < 50.00';
        }

        if ($search_q !== '') {
            $sql .= ' AND (u.full_name LIKE :kw1 OR u.email LIKE :kw2)';
            $like = '%' . $search_q . '%';
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
        }

        $sql .= ' ORDER BY qa.attempt_date DESC, qa.attempt_id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('[FiMi Student Logs Error] ' . $e->getMessage());
        $db_msg = 'Unable to load student cohort logs right now.';
    }
} else {
    $db_msg = 'Database connection is unavailable.';
}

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

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($db_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Dynamic Cohort Filter Bar -->
        <section class="filter-bar-card" aria-label="Filter student cohort logs">
            <form action="student_logs.php" method="GET" class="filter-bar-grid">
                <div class="form-group mb-0">
                    <label for="cohort_subject" class="form-label">Subject Track</label>
                    <select id="cohort_subject" name="subject_id" class="form-control">
                        <option value="0" <?php echo $filter_subject_id === 0 ? 'selected' : ''; ?>>All Subjects</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option
                                value="<?php echo (int) $sub['subject_id']; ?>"
                                <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>
                            >
                                <?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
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

            <form action="student_logs.php" method="GET" style="margin-top: 0.85rem; display:flex; gap:0.65rem; flex-wrap:wrap;">
                <input type="hidden" name="subject_id" value="<?php echo (int) $filter_subject_id; ?>">
                <input type="hidden" name="status" value="<?php echo htmlspecialchars($filter_status, ENT_QUOTES, 'UTF-8'); ?>">
                <input
                    type="text"
                    name="q"
                    class="form-control"
                    style="max-width: 340px;"
                    placeholder="Search student name or email..."
                    value="<?php echo htmlspecialchars($search_q, ENT_QUOTES, 'UTF-8'); ?>"
                >
                <button type="submit" class="btn btn-outline">Search Student</button>
                <?php if ($filter_subject_id > 0 || $filter_status !== 'all' || $search_q !== ''): ?>
                    <a href="student_logs.php" class="btn btn-outline">Reset</a>
                <?php endif; ?>
            </form>
        </section>

        <!-- Live Cohort Attempt Log Table -->
        <section class="inventory-card" aria-label="Student cohort assessment logs">
            <div class="inventory-card-head">
                <h2>Student Cohort Assessment Logs (FR-11 Oversight)</h2>
                <span class="inventory-count-pill"><?php echo count($logs); ?> record(s)</span>
            </div>

            <?php if (!empty($logs)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Attempt ID</th>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Subject Track</th>
                                <th>Correct / Total</th>
                                <th>Score (%)</th>
                                <th>Status Flag</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                if ($score < 50.0) {
                                    $pill       = 'badge-pill--danger';
                                    $flag_label = 'LOW PERFORMANCE (<50%)';
                                    $flag_class = 'text-danger';
                                } elseif ($score >= 85.0) {
                                    $pill       = 'badge-pill--success';
                                    $flag_label = 'EXCELLENT PASS';
                                    $flag_class = 'text-success';
                                } elseif ($score >= 75.0) {
                                    $pill       = '';
                                    $flag_label = 'PASS';
                                    $flag_class = 'text-success';
                                } else {
                                    $pill       = 'badge-pill--warning';
                                    $flag_label = 'MODERATE PASS';
                                    $flag_class = 'text-muted';
                                }
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo htmlspecialchars(fimi_format_code('AT', (int) $row['attempt_id']), ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Student ID"><?php echo htmlspecialchars(fimi_format_code('ST', (int) $row['student_uid']), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Student Name"><?php echo htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Subject Track"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Correct / Total"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?></td>
                                    <td data-label="Score (%)">
                                        <span class="badge-pill <?php echo $pill; ?>">
                                            <?php echo htmlspecialchars(number_format($score, 1) . '%', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Status Flag">
                                        <span class="<?php echo $flag_class; ?> font-semibold"><?php echo $flag_label; ?></span>
                                    </td>
                                    <td data-label="Date"><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($row['attempt_date'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No student attempt records matched your selected filters.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>