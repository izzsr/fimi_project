<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Student Cohort Log | Teacher Workstation';
$page_layout = 'teacher';

$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$raw_status = $_GET['status'] ?? 'all';
$filter_status = in_array($raw_status, ['all', 'flagged'], true) ? $raw_status : 'all';
$search_q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$page_num = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 10;

$subjects = [];
$logs = [];
$pagination = fimi_paginate(0, $per_page, 1);
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $total_rows = fimi_count_cohort_logs($pdo, $filter_subject_id, $filter_status, $search_q);
        $pagination = fimi_paginate($total_rows, $per_page, $page_num);
        $logs = fimi_get_cohort_logs(
            $pdo,
            $filter_subject_id,
            $filter_status,
            $search_q,
            $pagination['per_page'],
            $pagination['offset']
        );
    } catch (Throwable $e) {
        error_log('[FiMi Student Logs Error] ' . $e->getMessage());
        $db_msg = 'Unable to load student cohort logs right now.';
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
            <h1>Student Cohort Logs</h1>
            <p>Monitor quiz attempt history, filter by subject track or search keyword, and review low-performance flags.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-outline">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-primary">View Student Cohort Log</a>
            <a href="dashboard.php" class="btn btn-outline">&larr; Workstation Home</a>
        </div>

        <section class="filter-bar-card" aria-label="Filter student cohort logs">
            <form action="student_logs.php" method="GET" class="filter-bar-grid filter-bar-grid--4">
                <div class="form-group mb-0">
                    <label for="cohort_subject" class="form-label">Subject Track</label>
                    <select id="cohort_subject" name="subject_id" class="form-control">
                        <option value="0" <?php echo $filter_subject_id === 0 ? 'selected' : ''; ?>>All Subjects</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name']); ?>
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

                <div class="form-group mb-0">
                    <label for="cohort_search" class="form-label">Search Student / Email</label>
                    <div class="input-icon-wrap">
                        <input
                            type="text"
                            id="cohort_search"
                            name="q"
                            maxlength="100"
                            class="form-control"
                            placeholder="Search name or email..."
                            value="<?php echo e($search_q); ?>">
                        <span class="input-right-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                    </div>
                </div>

                <div class="filter-btn-wrap">
                    <button type="submit" class="btn btn-primary">Apply Filter</button>
                    <?php if ($filter_subject_id > 0 || $filter_status !== 'all' || $search_q !== ''): ?>
                        <a href="student_logs.php" class="btn btn-outline">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="inventory-card" aria-label="Student cohort assessment logs">
            <div class="inventory-card-head">
                <h2>Student Cohort Assessment Logs (FR-11 Oversight)</h2>
                <span class="inventory-count-pill">Page <?php echo (int) $pagination['page']; ?> of <?php echo (int) $pagination['pages']; ?> (<?php echo (int) $pagination['total']; ?> record(s))</span>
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
                                $meta = fimi_status_meta($score, true);
                                ?>
                                <tr>
                                    <td data-label="Attempt ID"><strong><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></strong></td>
                                    <td data-label="Student ID"><?php echo e(fimi_format_code('ST', (int) $row['student_uid'])); ?></td>
                                    <td data-label="Student Name"><?php echo e($row['student_name']); ?></td>
                                    <td data-label="Subject Track"><?php echo e($row['subject_name']); ?></td>
                                    <td data-label="Correct / Total"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?></td>
                                    <td data-label="Score (%)">
                                        <span class="badge-pill <?php echo e($meta['pill_class']); ?>">
                                            <?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Status Flag">
                                        <span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span>
                                    </td>
                                    <td data-label="Date"><?php echo e(date('Y-m-d H:i', strtotime($row['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Cohort log pages">
                        <?php for ($p = 1; $p <= $pagination['pages']; $p++): ?>
                            <?php
                            $qs = http_build_query([
                                'subject_id' => $filter_subject_id,
                                'status' => $filter_status,
                                'q' => $search_q,
                                'page' => $p,
                            ]);
                            ?>
                            <a href="student_logs.php?<?php echo e($qs); ?>"
                                class="pagination-link <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>>
                                <?php echo $p; ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No student attempt records matched your selected filters.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>