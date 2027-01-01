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

$is_flagged_view = ($filter_status === 'flagged');
$flagged_toggle_qs = http_build_query([
    'subject_id' => $filter_subject_id,
    'status' => $is_flagged_view ? 'all' : 'flagged',
    'q' => $search_q,
]);

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Student Cohort Logs</h1>
                <p>Monitor quiz attempt history, filter by subject track or search keyword, and review low-performance flags.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill" aria-live="polite"><?php echo (int) $pagination['total']; ?> record(s)</span>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <a href="student_logs.php?<?php echo e($flagged_toggle_qs); ?>"
                class="btn <?php echo $is_flagged_view ? 'btn-danger' : 'btn-tonal'; ?>"
                aria-pressed="<?php echo $is_flagged_view ? 'true' : 'false'; ?>">
                <?php echo $is_flagged_view ? 'Showing Flagged (&lt;50%) &middot; Show All' : 'Flagged (&lt;50%)'; ?>
            </a>
            <a href="dashboard.php" class="btn btn-outline btn-pill">&larr; Workstation Home</a>
        </div>

        <form action="student_logs.php" method="GET" class="filter-bar filter-bar--logs" role="search" aria-label="Filter student cohort logs">
            <div class="form-group mb-0">
                <label for="cohort_search" class="form-label">Search Student / Email</label>
                <div class="input-icon-wrap">
                    <svg class="input-left-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                        <circle cx="11" cy="11" r="8" />
                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                    </svg>
                    <input type="text" id="cohort_search" name="q" maxlength="100" class="form-control m3e-search-pill"
                        placeholder="Search name or email..." value="<?php echo e($search_q); ?>">
                    <button type="button" class="search-clear-btn" data-clear-target="cohort_search" aria-label="Clear search">&times;</button>
                </div>
            </div>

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

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply Filter</button>
                <?php if ($filter_subject_id > 0 || $filter_status !== 'all' || $search_q !== ''): ?>
                    <a href="student_logs.php" class="btn btn-tonal">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <section class="panel-card" aria-labelledby="cohortLogsHeading">
            <div class="panel-card-header">
                <h2 id="cohortLogsHeading">Student Cohort Assessment Logs (FR-11 Oversight)</h2>
                <span class="inventory-count-pill">Page <?php echo (int) $pagination['page']; ?> of <?php echo (int) $pagination['pages']; ?></span>
            </div>

            <?php if (!empty($logs)): ?>
                <div class="table-scroll" role="region" aria-label="Student cohort assessment logs" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Paginated student cohort quiz attempts with scores, status flags, and timestamps</caption>
                        <thead>
                            <tr>
                                <th scope="col">Attempt ID</th>
                                <th scope="col">Student ID</th>
                                <th scope="col">Student Name</th>
                                <th scope="col">Subject Track</th>
                                <th scope="col">Correct / Total</th>
                                <th scope="col">Score (%)</th>
                                <th scope="col">Status Flag</th>
                                <th scope="col">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                $meta = fimi_status_meta($score, true);
                                ?>
                                <tr>
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></td>
                                    <td class="tabular-nums"><?php echo e(fimi_format_code('ST', (int) $row['student_uid'])); ?></td>
                                    <td class="col-title"><?php echo e($row['student_name']); ?></td>
                                    <td><?php echo e($row['subject_name']); ?></td>
                                    <td class="tabular-nums"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?></td>
                                    <td><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?></span></td>
                                    <td><span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span></td>
                                    <td class="tabular-nums"><?php echo e(date('Y-m-d H:i', strtotime($row['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Cohort log pages">
                        <span class="pagination-info">Showing page <?php echo (int) $pagination['page']; ?> of <?php echo (int) $pagination['pages']; ?></span>
                        <div class="pagination-links">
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
                                    class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                    <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></a>
                            <?php endfor; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                    </div>
                    <h3>No matching cohort records</h3>
                    <p>No student attempt records matched your selected filters.</p>
                    <a href="student_logs.php" class="btn btn-primary btn-pill">Reset Filters</a>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>