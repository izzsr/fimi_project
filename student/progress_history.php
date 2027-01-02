<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'My Revision Progress Log | FiMi (FitMind)';
$page_layout = 'student';
$active_nav = 'results';

$student_id = fimi_current_user_id();
$student_code = fimi_format_code('ST', $student_id);
$student_name = $_SESSION['full_name'] ?? 'Student';
$initials = fimi_initials($student_name);

$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$raw_status = $_GET['status'] ?? 'all';
$filter_status = in_array($raw_status, ['all', 'review', 'passed', 'excellent'], true) ? $raw_status : 'all';
$raw_sort = $_GET['sort'] ?? 'date_desc';
$sort_key = in_array($raw_sort, ['date_desc', 'date_asc', 'score_desc', 'score_asc'], true) ? $raw_sort : 'date_desc';
$page_num = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 10;

$subjects = [];
$overall_total = 0;
$overall_avg = 0.0;
$summary = [
    'total_attempts' => 0,
    'avg_score' => 0.0,
    'best_score' => 0.0,
    'passed_count' => 0,
    'pass_rate' => 0.0,
];
$attempts = [];
$pagination = fimi_paginate(0, $per_page, 1);
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $metrics = fimi_get_student_metrics($pdo, $student_id);
        $overall_total = $metrics['total_attempts'];
        $overall_avg = $metrics['avg_score'];

        $summary = fimi_get_student_summary($pdo, $student_id, $filter_subject_id, $filter_status);
        $pagination = fimi_paginate($summary['total_attempts'], $per_page, $page_num);
        $attempts = fimi_get_student_attempts(
            $pdo,
            $student_id,
            $pagination['per_page'],
            $pagination['offset'],
            $filter_subject_id,
            $filter_status,
            $sort_key
        );
    } catch (Throwable $e) {
        error_log('[FiMi Progress History Error] ' . $e->getMessage());
        $db_msg = 'Unable to load your attempt history right now.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$ring_circ = 238.76;
$ring_offset = round($ring_circ * (1 - max(0, min(100, $overall_total > 0 ? $overall_avg : 0)) / 100), 2);
$ring_tone = ($overall_total > 0 && $overall_avg < 50.0) ? 'm3e-ring-fill--danger' : 'm3e-ring-fill--success';
$ring_label = $overall_total > 0
    ? 'Cumulative average ' . number_format($overall_avg, 1) . ' percent, Grade ' . fimi_grade($overall_avg)
    : 'No completed quizzes yet';

$base_qs = array_filter([
    'subject_id' => $filter_subject_id ?: null,
    'status' => $filter_status !== 'all' ? $filter_status : null,
    'sort' => $sort_key !== 'date_desc' ? $sort_key : null,
]);
$pdf_url = 'generate_pdf.php' . ($filter_subject_id > 0 ? '?subject_id=' . $filter_subject_id : '');
$is_filtered = ($filter_subject_id > 0 || $filter_status !== 'all' || $sort_key !== 'date_desc');

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Personal Revision Record &middot; <?php echo e($student_code); ?></span>
                <h1>My Revision Progress Log</h1>
                <p>Complete auditable log of your Cambridge Business &amp; Commerce quiz attempts.</p>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="profile-hero" aria-label="Student progress summary">
            <div class="profile-identity">
                <span class="profile-avatar" aria-hidden="true"><?php echo e($initials); ?></span>
                <div>
                    <span class="eyebrow" style="margin-bottom:0.15rem;">Student Profile</span>
                    <h2><?php echo e($student_name); ?></h2>
                    <p><?php echo e($student_code); ?> &middot; <?php echo $overall_total; ?> completed quiz <?php echo $overall_total === 1 ? 'attempt' : 'attempts'; ?></p>
                </div>
            </div>
            <div class="m3e-ring-wrap" role="img" aria-label="<?php echo e($ring_label); ?>">
                <svg class="m3e-ring-svg" viewBox="0 0 96 96" aria-hidden="true">
                    <circle class="m3e-ring-track" cx="48" cy="48" r="38" />
                    <circle class="m3e-ring-fill <?php echo $ring_tone; ?>" cx="48" cy="48" r="38"
                        stroke-dasharray="<?php echo $ring_circ; ?>"
                        stroke-dashoffset="<?php echo $ring_circ; ?>"
                        data-target-offset="<?php echo $ring_offset; ?>" />
                </svg>
                <div class="m3e-ring-center" aria-hidden="true">
                    <span class="m3e-ring-value"><?php echo $overall_total > 0 ? e(number_format($overall_avg, 0) . '%') : '&mdash;'; ?></span>
                    <span class="m3e-ring-sub"><?php echo $overall_total > 0 ? 'Grade ' . e(fimi_grade($overall_avg)) : 'New'; ?></span>
                </div>
            </div>
        </section>

        <?php if ($overall_total > 0): ?>
            <!-- Filter & Sort Bar -->
            <form method="GET" action="progress_history.php" class="filter-bar filter-bar--logs" role="search">
                <div class="form-group">
                    <label for="histSubject" class="form-label">Subject</label>
                    <select id="histSubject" name="subject_id" class="form-control">
                        <option value="0">All Subjects</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="histStatus" class="form-label">Performance</label>
                    <select id="histStatus" name="status" class="form-control">
                        <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Attempts</option>
                        <option value="review" <?php echo $filter_status === 'review' ? 'selected' : ''; ?>>Needs Revision (&lt;50%)</option>
                        <option value="passed" <?php echo $filter_status === 'passed' ? 'selected' : ''; ?>>Passed (&ge;50%)</option>
                        <option value="excellent" <?php echo $filter_status === 'excellent' ? 'selected' : ''; ?>>Excellent (&ge;85%)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="histSort" class="form-label">Sort By</label>
                    <select id="histSort" name="sort" class="form-control">
                        <option value="date_desc" <?php echo $sort_key === 'date_desc' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="date_asc" <?php echo $sort_key === 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="score_desc" <?php echo $sort_key === 'score_desc' ? 'selected' : ''; ?>>Highest Score</option>
                        <option value="score_asc" <?php echo $sort_key === 'score_asc' ? 'selected' : ''; ?>>Lowest Score</option>
                    </select>
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Apply</button>
                    <?php if ($is_filtered): ?>
                        <a href="progress_history.php" class="btn btn-tonal">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <!-- Filtered KPI Strip -->
            <?php if ($summary['total_attempts'] > 0): ?>
                <section class="kpi-grid-4" aria-label="Filtered progress metrics">
                    <article class="kpi-box kpi-box--surface">
                        <div class="kpi-copy">
                            <span class="kpi-label">Matching Attempts</span>
                            <div class="kpi-value kpi-value--sm"><?php echo $summary['total_attempts']; ?></div>
                        </div>
                    </article>
                    <article class="kpi-box <?php echo $summary['avg_score'] < 50.0 ? 'kpi-box--danger' : 'kpi-box--primary'; ?>">
                        <div class="kpi-copy">
                            <span class="kpi-label">Average Score</span>
                            <div class="kpi-value kpi-value--sm"><?php echo e(number_format($summary['avg_score'], 1) . '%'); ?></div>
                            <span class="kpi-sub">Grade <?php echo e(fimi_grade($summary['avg_score'])); ?></span>
                        </div>
                    </article>
                    <article class="kpi-box kpi-box--success">
                        <div class="kpi-copy">
                            <span class="kpi-label">Best Score</span>
                            <div class="kpi-value kpi-value--sm"><?php echo e(number_format($summary['best_score'], 1) . '%'); ?></div>
                            <span class="kpi-sub">Grade <?php echo e(fimi_grade($summary['best_score'])); ?></span>
                        </div>
                    </article>
                    <article class="kpi-box <?php echo $summary['pass_rate'] >= 50.0 ? 'kpi-box--success' : 'kpi-box--danger'; ?>">
                        <div class="kpi-copy">
                            <span class="kpi-label">Pass Rate (&ge;50%)</span>
                            <div class="kpi-value kpi-value--sm"><?php echo e(number_format($summary['pass_rate'], 1) . '%'); ?></div>
                            <span class="kpi-sub"><?php echo $summary['passed_count']; ?> passed</span>
                        </div>
                    </article>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <article class="panel-card">
            <div class="panel-card-header">
                <h2>Attempt History</h2>
                <span class="inventory-count-pill"><?php echo $pagination['total']; ?> record(s)</span>
            </div>

            <?php if (!empty($attempts)): ?>
                <div class="table-scroll" role="region" aria-label="Quiz attempt history table" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Past quiz attempts with raw score, percentage, grade, status, date, and quick actions</caption>
                        <thead>
                            <tr>
                                <th scope="col">Attempt ID</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Raw Score</th>
                                <th scope="col">Percentage</th>
                                <th scope="col">Status</th>
                                <th scope="col">Date</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($attempts as $row): ?>
                                <?php
                                $score = (float) $row['score_percentage'];
                                $meta = fimi_status_meta($score, false);
                                $sid = (int) $row['subject_id'];
                                ?>
                                <tr>
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('AT', (int) $row['attempt_id'])); ?></td>
                                    <td><?php echo e($row['subject_name']); ?></td>
                                    <td class="tabular-nums"><?php echo (int) $row['correct_count']; ?> / <?php echo (int) $row['total_question']; ?></td>
                                    <td><span class="badge-pill <?php echo e($meta['pill_class']); ?>"><?php echo e(number_format($score, 1) . '% (' . fimi_grade($score) . ')'); ?></span></td>
                                    <td><span class="<?php echo e($meta['text_class']); ?> font-semibold"><?php echo e($meta['label']); ?></span></td>
                                    <td class="tabular-nums"><?php echo e(date('Y-m-d H:i', strtotime($row['attempt_date']))); ?></td>
                                    <td class="col-actions">
                                        <div class="table-action-group">
                                            <?php if ($score < 50.0): ?>
                                                <a href="view_notes.php?subject_id=<?php echo $sid; ?>" class="table-action-btn table-action-btn--view">Revise</a>
                                            <?php endif; ?>
                                            <a href="take_quiz.php?subject_id=<?php echo $sid; ?>" class="table-action-btn table-action-btn--edit">Retake</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <?php
                    $from_idx = $pagination['offset'] + 1;
                    $to_idx = min($pagination['total'], $pagination['offset'] + count($attempts));
                    $win_start = max(1, $pagination['page'] - 2);
                    $win_end = min($pagination['pages'], $pagination['page'] + 2);
                    ?>
                    <nav class="pagination-bar" aria-label="Progress history pages">
                        <span class="pagination-info">
                            Showing <?php echo $from_idx; ?>&ndash;<?php echo $to_idx; ?> of <?php echo $pagination['total']; ?>
                            (Page <?php echo $pagination['page']; ?> of <?php echo $pagination['pages']; ?>)
                        </span>
                        <div class="pagination-links">
                            <?php if ($pagination['page'] > 1): ?>
                                <a class="pagination-btn" href="progress_history.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] - 1])); ?>">&larr; Prev</a>
                            <?php endif; ?>
                            <?php if ($win_start > 1): ?>
                                <a class="pagination-btn" href="progress_history.php?<?php echo e(http_build_query($base_qs + ['page' => 1])); ?>">1</a>
                                <?php if ($win_start > 2): ?>
                                    <span class="pagination-btn is-disabled" aria-hidden="true">&hellip;</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php for ($p = $win_start; $p <= $win_end; $p++): ?>
                                <a class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                    href="progress_history.php?<?php echo e(http_build_query($base_qs + ['page' => $p])); ?>"
                                    <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></a>
                            <?php endfor; ?>
                            <?php if ($win_end < $pagination['pages']): ?>
                                <?php if ($win_end < $pagination['pages'] - 1): ?>
                                    <span class="pagination-btn is-disabled" aria-hidden="true">&hellip;</span>
                                <?php endif; ?>
                                <a class="pagination-btn" href="progress_history.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['pages']])); ?>"><?php echo $pagination['pages']; ?></a>
                            <?php endif; ?>
                            <?php if ($pagination['page'] < $pagination['pages']): ?>
                                <a class="pagination-btn" href="progress_history.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] + 1])); ?>">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <circle cx="12" cy="12" r="9" />
                            <polyline points="12 7 12 12 15 15" />
                        </svg>
                    </div>
                    <?php if ($is_filtered && $overall_total > 0): ?>
                        <h3>No attempts match this filter</h3>
                        <p>Try clearing your subject or performance filter to see all of your records.</p>
                        <a href="progress_history.php" class="btn btn-tonal btn-pill">Clear Filters</a>
                    <?php else: ?>
                        <h3>No quiz attempts logged yet</h3>
                        <p>Complete your first practice quiz to build your personal progress log.</p>
                        <a href="take_quiz.php" class="btn btn-primary btn-pill">Start a Quiz &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>

        <section class="export-banner">
            <div>
                <h3>Download Official Academic Report</h3>
                <p>Export a formatted PDF dossier containing your subject breakdown and verified score history.</p>
            </div>
            <div class="m3e-btn-group m3e-btn-group--wrap">
                <a href="<?php echo e($pdf_url . (str_contains($pdf_url, '?') ? '&' : '?') . 'mode=view'); ?>" class="btn btn-outline btn-lg" target="_blank" rel="noopener">Preview PDF</a>
                <a href="<?php echo e($pdf_url); ?>" class="btn btn-primary btn-lg" data-loader-label="Generating PDF dossier…">Download PDF Report &darr;</a>
            </div>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>