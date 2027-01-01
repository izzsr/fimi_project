<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Student Cohort Logs | Teacher Workstation';
$page_layout = 'teacher';

$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$raw_status = $_GET['status'] ?? 'all';
$filter_status = in_array($raw_status, ['all', 'flagged', 'passed', 'excellent'], true) ? $raw_status : 'all';
$search_q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$date_from = fimi_normalize_iso_date($_GET['date_from'] ?? '');
$date_to = fimi_normalize_iso_date($_GET['date_to'] ?? '');
$raw_sort = $_GET['sort'] ?? 'date_desc';
$sort_key = in_array($raw_sort, ['date_desc', 'date_asc', 'score_desc', 'score_asc', 'name_asc'], true) ? $raw_sort : 'date_desc';
$page_num = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 12;

/**
 * Neutralizes Excel/CSV formula injection (=, +, -, @, tab, CR).
 */
function fimi_csv_cell(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

// Handle CSV Export before sending any HTML
if (($_GET['export'] ?? '') === 'csv' && $pdo instanceof PDO) {
    try {
        $rows = fimi_get_cohort_logs(
            $pdo,
            $filter_subject_id,
            $filter_status,
            $search_q,
            5000,
            0,
            $date_from,
            $date_to,
            $sort_key
        );

        fimi_audit_log(
            $pdo,
            $teacher_id,
            'COHORT_CSV_EXPORT',
            'status:' . $filter_status . ',subject:' . $filter_subject_id . ',rows:' . count($rows)
        );

        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        $filename = 'fimi_cohort_logs_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Microsoft Excel
            fputcsv($out, [
                'Attempt ID',
                'Student Name',
                'Student Email',
                'Account Status',
                'Subject',
                'Correct',
                'Total Questions',
                'Score (%)',
                'Grade',
                'Assessment Status',
                'Attempt Date',
            ]);

            foreach ($rows as $r) {
                $score = (float) $r['score_percentage'];
                $meta = fimi_status_meta($score, true);
                fputcsv($out, [
                    fimi_csv_cell(fimi_format_code('AT', (int) $r['attempt_id'])),
                    fimi_csv_cell($r['student_name']),
                    fimi_csv_cell($r['student_email']),
                    ((int) ($r['student_active'] ?? 1) === 1) ? 'Active' : 'Inactive',
                    fimi_csv_cell($r['subject_name']),
                    (string) (int) $r['correct_count'],
                    (string) (int) $r['total_question'],
                    number_format($score, 2, '.', ''),
                    fimi_grade($score),
                    fimi_csv_cell($meta['label']),
                    date('Y-m-d H:i:s', strtotime($r['attempt_date'])),
                ]);
            }
            fclose($out);
        }
        exit;
    } catch (Throwable $e) {
        error_log('[FiMi Cohort CSV Export Error] ' . $e->getMessage());
        $db_msg = 'Unable to export CSV right now. Please try again.';
    }
}

$subjects = [];
$logs = [];
$summary = [
    'total_attempts' => 0,
    'unique_students' => 0,
    'avg_score' => 0.0,
    'passed_count' => 0,
    'flagged_count' => 0,
    'pass_rate' => 0.0,
];
$pagination = fimi_paginate(0, $per_page, 1);
$db_msg = $db_msg ?? '';

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $summary = fimi_get_cohort_summary($pdo, $filter_subject_id, $filter_status, $search_q, $date_from, $date_to);
        $pagination = fimi_paginate($summary['total_attempts'], $per_page, $page_num);
        $logs = fimi_get_cohort_logs(
            $pdo,
            $filter_subject_id,
            $filter_status,
            $search_q,
            $pagination['per_page'],
            $pagination['offset'],
            $date_from,
            $date_to,
            $sort_key
        );
    } catch (Throwable $e) {
        error_log('[FiMi Student Logs Error] ' . $e->getMessage());
        $db_msg = 'Unable to load student cohort assessment logs right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$base_qs = array_filter([
    'subject_id' => $filter_subject_id ?: null,
    'status' => $filter_status !== 'all' ? $filter_status : null,
    'q' => $search_q !== '' ? $search_q : null,
    'date_from' => $date_from !== '' ? $date_from : null,
    'date_to' => $date_to !== '' ? $date_to : null,
    'sort' => $sort_key !== 'date_desc' ? $sort_key : null,
]);
$export_url = 'student_logs.php?' . http_build_query($base_qs + ['export' => 'csv']);

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Student Cohort Assessment Logs</h1>
                <p>Filter, sort, and export student quiz attempts across Business &amp; Commerce tracks.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill"><?php echo $summary['total_attempts']; ?> record(s)</span>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <a href="dashboard.php" class="btn btn-outline btn-pill">&larr; Back to Dashboard</a>
            <div class="m3e-btn-group m3e-btn-group--wrap">
                <a href="<?php echo e($export_url); ?>" class="btn btn-primary" data-loader-label="Preparing CSV export…">
                    Export Filtered CSV &darr;
                </a>
                <?php if ($filter_status !== 'flagged'): ?>
                    <a href="student_logs.php?status=flagged" class="btn btn-danger">Show Flagged (&lt;50%)</a>
                <?php else: ?>
                    <a href="student_logs.php" class="btn btn-tonal">Show All Attempts</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Multi-Criteria Filter Form -->
        <form method="GET" action="student_logs.php" class="filter-bar filter-bar--logs-ext" role="search">
            <div class="form-group">
                <label for="searchLogInput" class="form-label">Search Student / Email</label>
                <div class="input-icon-wrap">
                    <span class="input-left-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                    </span>
                    <input type="search" id="searchLogInput" name="q" class="form-control m3e-search-pill"
                        value="<?php echo e($search_q); ?>" placeholder="e.g. Aina, student@...">
                </div>
            </div>

            <div class="form-group">
                <label for="filterSubject" class="form-label">Subject</label>
                <select id="filterSubject" name="subject_id" class="form-control">
                    <option value="0">All Subjects</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                            <?php echo e($sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="filterStatus" class="form-label">Performance</label>
                <select id="filterStatus" name="status" class="form-control">
                    <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Attempts</option>
                    <option value="flagged" <?php echo $filter_status === 'flagged' ? 'selected' : ''; ?>>Needs Support (&lt;50%)</option>
                    <option value="passed" <?php echo $filter_status === 'passed' ? 'selected' : ''; ?>>Passed (&ge;50%)</option>
                    <option value="excellent" <?php echo $filter_status === 'excellent' ? 'selected' : ''; ?>>Excellent (&ge;85%)</option>
                </select>
            </div>

            <div class="form-group">
                <label for="filterDateFrom" class="form-label">From Date</label>
                <input type="date" id="filterDateFrom" name="date_from" class="form-control" value="<?php echo e($date_from); ?>">
            </div>

            <div class="form-group">
                <label for="filterDateTo" class="form-label">To Date</label>
                <input type="date" id="filterDateTo" name="date_to" class="form-control" value="<?php echo e($date_to); ?>">
            </div>

            <div class="form-group">
                <label for="filterSort" class="form-label">Sort By</label>
                <select id="filterSort" name="sort" class="form-control">
                    <option value="date_desc" <?php echo $sort_key === 'date_desc' ? 'selected' : ''; ?>>Newest First</option>
                    <option value="date_asc" <?php echo $sort_key === 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                    <option value="score_asc" <?php echo $sort_key === 'score_asc' ? 'selected' : ''; ?>>Lowest Score First</option>
                    <option value="score_desc" <?php echo $sort_key === 'score_desc' ? 'selected' : ''; ?>>Highest Score First</option>
                    <option value="name_asc" <?php echo $sort_key === 'name_asc' ? 'selected' : ''; ?>>Student Name (A&ndash;Z)</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="student_logs.php" class="btn btn-tonal">Reset</a>
            </div>
        </form>

        <!-- Filtered Summary KPI Strip -->
        <?php if ($summary['total_attempts'] > 0): ?>
            <section class="kpi-grid-4" aria-label="Filtered cohort summary">
                <article class="kpi-box kpi-box--surface">
                    <div class="kpi-copy">
                        <span class="kpi-label">Filtered Attempts</span>
                        <div class="kpi-value kpi-value--sm"><?php echo $summary['total_attempts']; ?></div>
                        <span class="kpi-sub"><?php echo $summary['unique_students']; ?> unique student(s)</span>
                    </div>
                </article>
                <article class="kpi-box <?php echo $summary['avg_score'] < 50.0 ? 'kpi-box--danger' : 'kpi-box--primary'; ?>">
                    <div class="kpi-copy">
                        <span class="kpi-label">Filtered Avg Score</span>
                        <div class="kpi-value kpi-value--sm"><?php echo e(number_format($summary['avg_score'], 1) . '%'); ?></div>
                        <span class="kpi-sub">Grade <?php echo e(fimi_grade($summary['avg_score'])); ?></span>
                    </div>
                </article>
                <article class="kpi-box <?php echo $summary['pass_rate'] >= 50.0 ? 'kpi-box--success' : 'kpi-box--danger'; ?>">
                    <div class="kpi-copy">
                        <span class="kpi-label">Pass Rate (&ge;50%)</span>
                        <div class="kpi-value kpi-value--sm"><?php echo e(number_format($summary['pass_rate'], 1) . '%'); ?></div>
                        <span class="kpi-sub"><?php echo $summary['passed_count']; ?> passed</span>
                    </div>
                </article>
                <article class="kpi-box <?php echo $summary['flagged_count'] > 0 ? 'kpi-box--danger' : 'kpi-box--success'; ?>">
                    <div class="kpi-copy">
                        <span class="kpi-label">Flagged (&lt;50%)</span>
                        <div class="kpi-value kpi-value--sm"><?php echo $summary['flagged_count']; ?></div>
                        <span class="kpi-sub">In current filter</span>
                    </div>
                </article>
            </section>
        <?php endif; ?>

        <article class="panel-card">
            <div class="panel-card-header">
                <h2>Cohort Assessment Records</h2>
                <?php if ($filter_status === 'flagged'): ?>
                    <span class="badge-pill badge-pill--danger">Filter: Needs Support (&lt;50%)</span>
                <?php elseif ($filter_status === 'passed'): ?>
                    <span class="badge-pill badge-pill--success">Filter: Passed (&ge;50%)</span>
                <?php elseif ($filter_status === 'excellent'): ?>
                    <span class="badge-pill badge-pill--success">Filter: Excellent (&ge;85%)</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($logs)): ?>
                <div class="table-scroll" role="region" aria-label="Student cohort assessment records" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Student assessment attempts with email, subject, raw score, percentage, grade, status, and date</caption>
                        <thead>
                            <tr>
                                <th scope="col">Attempt ID</th>
                                <th scope="col">Student</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Raw Score</th>
                                <th scope="col">Score (%)</th>
                                <th scope="col">Grade</th>
                                <th scope="col">Status</th>
                                <th scope="col">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                $meta = fimi_status_meta($score, true);
                                $is_inactive = ((int) ($row['student_active'] ?? 1) === 0);
                                ?>
                                <tr class="<?php echo $is_inactive ? 'row-archived' : ''; ?>">
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></td>
                                    <td>
                                        <div class="col-title">
                                            <?php echo e($row['student_name']); ?>
                                            <?php if ($is_inactive): ?>
                                                <span class="badge-pill badge-pill--warning" style="margin-left:0.35rem; font-size:0.65rem; padding:0.1rem 0.45rem;">Inactive</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="td-muted" style="font-size:0.78rem;"><?php echo e($row['student_email']); ?></div>
                                    </td>
                                    <td><?php echo e($row['subject_name']); ?></td>
                                    <td class="tabular-nums"><?php echo (int) $row['correct_count'] . ' / ' . (int) $row['total_question']; ?></td>
                                    <td><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '%'); ?></span></td>
                                    <td class="col-title"><?php echo e(fimi_grade($score)); ?></td>
                                    <td><span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span></td>
                                    <td class="tabular-nums"><?php echo e(date('Y-m-d H:i', strtotime($row['attempt_date']))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <?php
                    $from_idx = $pagination['offset'] + 1;
                    $to_idx = min($pagination['total'], $pagination['offset'] + count($logs));
                    $win_start = max(1, $pagination['page'] - 2);
                    $win_end = min($pagination['pages'], $pagination['page'] + 2);
                    ?>
                    <nav class="pagination-bar" aria-label="Cohort logs pagination">
                        <span class="pagination-info">
                            Showing <?php echo $from_idx; ?>&ndash;<?php echo $to_idx; ?> of <?php echo $pagination['total']; ?>
                            (Page <?php echo $pagination['page']; ?> of <?php echo $pagination['pages']; ?>)
                        </span>
                        <div class="pagination-links">
                            <?php if ($pagination['page'] > 1): ?>
                                <a class="pagination-btn" href="student_logs.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] - 1])); ?>">&larr; Prev</a>
                            <?php endif; ?>
                            <?php if ($win_start > 1): ?>
                                <a class="pagination-btn" href="student_logs.php?<?php echo e(http_build_query($base_qs + ['page' => 1])); ?>">1</a>
                                <?php if ($win_start > 2): ?>
                                    <span class="pagination-btn is-disabled" aria-hidden="true">&hellip;</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php for ($p = $win_start; $p <= $win_end; $p++): ?>
                                <a class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                    href="student_logs.php?<?php echo e(http_build_query($base_qs + ['page' => $p])); ?>"
                                    <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></a>
                            <?php endfor; ?>
                            <?php if ($win_end < $pagination['pages']): ?>
                                <?php if ($win_end < $pagination['pages'] - 1): ?>
                                    <span class="pagination-btn is-disabled" aria-hidden="true">&hellip;</span>
                                <?php endif; ?>
                                <a class="pagination-btn" href="student_logs.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['pages']])); ?>"><?php echo $pagination['pages']; ?></a>
                            <?php endif; ?>
                            <?php if ($pagination['page'] < $pagination['pages']): ?>
                                <a class="pagination-btn" href="student_logs.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] + 1])); ?>">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <p>No student quiz attempts match the selected filters.</p>
                    <a href="student_logs.php" class="btn btn-tonal">Clear Filters</a>
                </div>
            <?php endif; ?>
        </article>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>