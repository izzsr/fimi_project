<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Manage Question Bank | Teacher Workstation';
$page_layout = 'teacher';

$csrf_token = fimi_csrf_token();
$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$view_mode = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$filter_opt_count = isset($_GET['opt_count']) && in_array((int) $_GET['opt_count'], [2, 3, 4], true) ? (int) $_GET['opt_count'] : 0;
$search_q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$page_num = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 10;

$flash_success = match ($_GET['status'] ?? '') {
    'created' => 'New MCQ question added to the question bank.',
    'updated' => 'Question updated successfully.',
    'archived' => 'Question archived from active student quizzes. You can restore it from the Archived tab.',
    'restored' => 'Question restored to the active question bank.',
    default => '',
};
$flash_error = '';

$subjects = [];
$subject_active_counts = [];
$active_subject_ids = [];
$questions_list = [];
$active_total = 0;
$archived_total = 0;
$pagination = fimi_paginate(0, $per_page, 1);
$editing_q = null;
$edit_id_on_error = 0;
$posted_action = '';
$open_new_modal = (($_GET['new'] ?? '') === '1');

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, true);
        foreach ($subjects as $s) {
            $sid = (int) $s['subject_id'];
            $active_subject_ids[] = $sid;
            $subject_active_counts[$sid] = (int) $s['question_count'];
        }
    } catch (Throwable $e) {
        error_log('[FiMi Load Subjects Error] ' . $e->getMessage());
        $flash_error = 'Unable to load active subject tracks.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $posted_action = $_POST['action'] ?? '';

        if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
            $flash_error = 'Invalid security token. Please refresh and try again.';
        } else {
            try {
                if (in_array($posted_action, ['create', 'update'], true)) {
                    $question_id = (int) ($_POST['question_id'] ?? 0);
                    $subject_id = (int) ($_POST['subject_id'] ?? 0);
                    $question_text = trim($_POST['question_text'] ?? '');
                    $opt_a = trim($_POST['option_a'] ?? '');
                    $opt_b = trim($_POST['option_b'] ?? '');
                    $opt_c = trim($_POST['option_c'] ?? '');
                    $opt_d = trim($_POST['option_d'] ?? '');
                    $correct_option = strtoupper(trim($_POST['correct_option'] ?? ''));
                    $explanation = trim($_POST['explanation'] ?? '');

                    if ($posted_action === 'update') {
                        $edit_id_on_error = $question_id;
                    }

                    $opts = ['A' => $opt_a, 'B' => $opt_b, 'C' => $opt_c, 'D' => $opt_d];
                    $non_empty_opts = array_filter($opts, static fn(string $v): bool => $v !== '');
                    $normalized_vals = array_map(static fn(string $v): string => mb_strtolower($v), array_values($non_empty_opts));
                    $has_duplicate = (count($normalized_vals) !== count(array_unique($normalized_vals)));
                    $has_too_long = false;
                    foreach ($non_empty_opts as $val) {
                        if (mb_strlen($val) > 255) {
                            $has_too_long = true;
                            break;
                        }
                    }

                    if ($posted_action === 'update' && $question_id <= 0) {
                        $flash_error = 'Invalid question selected for update.';
                    } elseif ($subject_id <= 0 || !in_array($subject_id, $active_subject_ids, true)) {
                        $flash_error = 'Please select a valid active subject track.';
                    } elseif (mb_strlen($question_text) < 5) {
                        $flash_error = 'Question prompt must be at least 5 characters long.';
                    } elseif ($opt_a === '' || $opt_b === '') {
                        $flash_error = 'Options A and B are required (minimum 2 options per question).';
                    } elseif ($opt_c === '' && $opt_d !== '') {
                        $flash_error = 'Option C cannot be blank when Option D is provided. Fill options sequentially (A, B, C, D).';
                    } elseif ($has_too_long) {
                        $flash_error = 'Each answer option must be 255 characters or fewer.';
                    } elseif ($has_duplicate) {
                        $flash_error = 'Duplicate answer options are not allowed. Give each option distinct text.';
                    } elseif (!array_key_exists($correct_option, $non_empty_opts)) {
                        $flash_error = 'Correct answer key must point to a populated option.';
                    } elseif (mb_strlen($explanation) < 5) {
                        $flash_error = 'Please provide an explanation of at least 5 characters for student feedback.';
                    } else {
                        $db_opt_c = $opt_c !== '' ? $opt_c : null;
                        $db_opt_d = $opt_d !== '' ? $opt_d : null;

                        if ($posted_action === 'create') {
                            $ins = $pdo->prepare(
                                'INSERT INTO quiz_question
                                    (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, is_active)
                                 VALUES
                                    (:sid, :qt, :oa, :ob, :oc, :od, :co, :ex, 1)'
                            );
                            $ins->execute([
                                ':sid' => $subject_id,
                                ':qt' => $question_text,
                                ':oa' => $opt_a,
                                ':ob' => $opt_b,
                                ':oc' => $db_opt_c,
                                ':od' => $db_opt_d,
                                ':co' => $correct_option,
                                ':ex' => $explanation,
                            ]);
                            $new_id = (int) $pdo->lastInsertId();
                            fimi_audit_log($pdo, $teacher_id, 'QUESTION_CREATE', 'quiz_question:' . fimi_format_code('QZ', $new_id));
                            header('Location: manage_questions.php?status=created');
                            exit;
                        }

                        $upd = $pdo->prepare(
                            'UPDATE quiz_question
                             SET subject_id = :sid, question_text = :qt,
                                 option_a = :oa, option_b = :ob, option_c = :oc, option_d = :od,
                                 correct_option = :co, explanation = :ex
                             WHERE question_id = :qid AND is_active = 1'
                        );
                        $upd->execute([
                            ':sid' => $subject_id,
                            ':qt' => $question_text,
                            ':oa' => $opt_a,
                            ':ob' => $opt_b,
                            ':oc' => $db_opt_c,
                            ':od' => $db_opt_d,
                            ':co' => $correct_option,
                            ':ex' => $explanation,
                            ':qid' => $question_id,
                        ]);

                        if ($upd->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'QUESTION_UPDATE', 'quiz_question:' . fimi_format_code('QZ', $question_id));
                            header('Location: manage_questions.php?status=updated');
                            exit;
                        }
                        $flash_error = 'Question not found, already archived, or no changes were saved.';
                    }
                } elseif ($posted_action === 'archive') {
                    $question_id = (int) ($_POST['question_id'] ?? 0);
                    if ($question_id <= 0) {
                        $flash_error = 'Invalid question selected for archiving.';
                    } else {
                        $arch = $pdo->prepare(
                            'UPDATE quiz_question
                             SET is_active = 0, deleted_at = NOW()
                             WHERE question_id = :qid AND is_active = 1'
                        );
                        $arch->execute([':qid' => $question_id]);

                        if ($arch->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'QUESTION_ARCHIVE', 'quiz_question:' . fimi_format_code('QZ', $question_id));
                            header('Location: manage_questions.php?status=archived');
                            exit;
                        }
                        $flash_error = 'Unable to archive question (not found or already archived).';
                    }
                } elseif ($posted_action === 'restore') {
                    $question_id = (int) ($_POST['question_id'] ?? 0);
                    if ($question_id <= 0) {
                        $flash_error = 'Invalid question selected for restoration.';
                    } else {
                        $rest = $pdo->prepare(
                            'UPDATE quiz_question
                             SET is_active = 1, deleted_at = NULL
                             WHERE question_id = :qid AND is_active = 0'
                        );
                        $rest->execute([':qid' => $question_id]);

                        if ($rest->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'QUESTION_RESTORE', 'quiz_question:' . fimi_format_code('QZ', $question_id));
                            header('Location: manage_questions.php?view=archived&status=restored');
                            exit;
                        }
                        $flash_error = 'Unable to restore question (not found or already active).';
                    }
                }
            } catch (Throwable $e) {
                error_log('[FiMi Manage Questions Error] ' . $e->getMessage());
                $flash_error = 'Unable to save question changes right now. Please try again.';
            }
        }
    }

    try {
        $counts = $pdo->query(
            'SELECT
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_cnt,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS archived_cnt
             FROM quiz_question'
        )->fetch(PDO::FETCH_ASSOC);
        $active_total = (int) ($counts['active_cnt'] ?? 0);
        $archived_total = (int) ($counts['archived_cnt'] ?? 0);

        $target_active = ($view_mode === 'archived') ? 0 : 1;
        $where_parts = ['qq.is_active = :active_flag'];
        $params = [':active_flag' => [$target_active, PDO::PARAM_INT]];

        if ($filter_subject_id > 0) {
            $where_parts[] = 'qq.subject_id = :sid';
            $params[':sid'] = [$filter_subject_id, PDO::PARAM_INT];
        }

        if ($filter_opt_count === 2) {
            $where_parts[] = '(qq.option_c IS NULL OR TRIM(qq.option_c) = \'\') AND (qq.option_d IS NULL OR TRIM(qq.option_d) = \'\')';
        } elseif ($filter_opt_count === 3) {
            $where_parts[] = '(qq.option_c IS NOT NULL AND TRIM(qq.option_c) <> \'\') AND (qq.option_d IS NULL OR TRIM(qq.option_d) = \'\')';
        } elseif ($filter_opt_count === 4) {
            $where_parts[] = '(qq.option_c IS NOT NULL AND TRIM(qq.option_c) <> \'\') AND (qq.option_d IS NOT NULL AND TRIM(qq.option_d) <> \'\')';
        }

        if ($search_q !== '') {
            $like = '%' . $search_q . '%';
            $where_parts[] = '(qq.question_text LIKE :kw1 OR qq.explanation LIKE :kw2 OR qq.option_a LIKE :kw3 OR qq.option_b LIKE :kw4)';
            $params[':kw1'] = [$like, PDO::PARAM_STR];
            $params[':kw2'] = [$like, PDO::PARAM_STR];
            $params[':kw3'] = [$like, PDO::PARAM_STR];
            $params[':kw4'] = [$like, PDO::PARAM_STR];
        }

        $where_sql = implode(' AND ', $where_parts);

        $cnt_stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM quiz_question qq
             INNER JOIN subject s ON s.subject_id = qq.subject_id
             WHERE {$where_sql}"
        );
        foreach ($params as $k => [$val, $type]) {
            $cnt_stmt->bindValue($k, $val, $type);
        }
        $cnt_stmt->execute();
        $filtered_total = (int) $cnt_stmt->fetchColumn();

        $pagination = fimi_paginate($filtered_total, $per_page, $page_num);

        $order_sql = ($view_mode === 'archived')
            ? 'qq.deleted_at DESC, qq.question_id DESC'
            : 'qq.question_id DESC';

        $inv_stmt = $pdo->prepare(
            "SELECT qq.question_id, qq.subject_id, qq.question_text,
                    qq.option_a, qq.option_b, qq.option_c, qq.option_d,
                    qq.correct_option, qq.explanation, qq.updated_at, qq.deleted_at,
                    s.subject_name
             FROM quiz_question qq
             INNER JOIN subject s ON s.subject_id = qq.subject_id
             WHERE {$where_sql}
             ORDER BY {$order_sql}
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => [$val, $type]) {
            $inv_stmt->bindValue($k, $val, $type);
        }
        $inv_stmt->bindValue(':lim', $pagination['per_page'], PDO::PARAM_INT);
        $inv_stmt->bindValue(':off', $pagination['offset'], PDO::PARAM_INT);
        $inv_stmt->execute();
        $questions_list = $inv_stmt->fetchAll(PDO::FETCH_ASSOC);

        $edit_id = $edit_id_on_error > 0 ? $edit_id_on_error : (isset($_GET['edit_id']) ? (int) $_GET['edit_id'] : 0);
        if ($edit_id > 0) {
            $ed_stmt = $pdo->prepare(
                'SELECT question_id, subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation
                 FROM quiz_question
                 WHERE question_id = :qid AND is_active = 1
                 LIMIT 1'
            );
            $ed_stmt->execute([':qid' => $edit_id]);
            $editing_q = $ed_stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if (!$editing_q && isset($_GET['edit_id'])) {
                $flash_error = 'Question not found or already archived. Restore it before editing.';
            }
        }
    } catch (Throwable $e) {
        error_log('[FiMi Load Questions Error] ' . $e->getMessage());
        $flash_error = 'Unable to load question bank inventory.';
    }
} else {
    $flash_error = $db_error ?? 'Database connection is unavailable.';
}

$use_post_values = (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $flash_error !== ''
    && in_array($posted_action, ['create', 'update'], true)
);

if ($use_post_values) {
    $form_subject_id = (int) ($_POST['subject_id'] ?? ($subjects[0]['subject_id'] ?? 0));
    $form_text = trim($_POST['question_text'] ?? '');
    $form_opt_a = trim($_POST['option_a'] ?? '');
    $form_opt_b = trim($_POST['option_b'] ?? '');
    $form_opt_c = trim($_POST['option_c'] ?? '');
    $form_opt_d = trim($_POST['option_d'] ?? '');
    $form_correct = strtoupper(trim($_POST['correct_option'] ?? ''));
    $form_explanation = trim($_POST['explanation'] ?? '');
} else {
    $form_subject_id = $editing_q
        ? (int) $editing_q['subject_id']
        : ($filter_subject_id > 0 && in_array($filter_subject_id, $active_subject_ids, true)
            ? $filter_subject_id
            : (int) ($subjects[0]['subject_id'] ?? 0));
    $form_text = $editing_q ? $editing_q['question_text'] : '';
    $form_opt_a = $editing_q ? $editing_q['option_a'] : '';
    $form_opt_b = $editing_q ? $editing_q['option_b'] : '';
    $form_opt_c = $editing_q ? (string) ($editing_q['option_c'] ?? '') : '';
    $form_opt_d = $editing_q ? (string) ($editing_q['option_d'] ?? '') : '';
    $form_correct = $editing_q ? strtoupper($editing_q['correct_option']) : '';
    $form_explanation = $editing_q ? $editing_q['explanation'] : '';
}

$should_open_modal = ($editing_q !== null || $use_post_values || $open_new_modal);

$active_tab_qs = http_build_query(array_filter([
    'view' => 'active',
    'subject_id' => $filter_subject_id ?: null,
    'opt_count' => $filter_opt_count ?: null,
    'q' => $search_q !== '' ? $search_q : null,
]));
$archived_tab_qs = http_build_query(array_filter([
    'view' => 'archived',
    'subject_id' => $filter_subject_id ?: null,
    'opt_count' => $filter_opt_count ?: null,
    'q' => $search_q !== '' ? $search_q : null,
]));

$empty_pool_subjects = array_filter($subjects, static fn(array $s): bool => (int) $s['question_count'] === 0);

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Manage Question Bank</h1>
                <p>Author 2, 3, or 4 option MCQs with rationales, filter by subject or format, preview full items, and restore archived questions.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill"><?php echo $active_total; ?> active &middot; <?php echo $archived_total; ?> archived</span>
            </div>
        </section>

        <?php if (!empty($empty_pool_subjects)): ?>
            <div class="alert alert-warning" role="alert">
                <span>
                    <strong>Quiz pool warning:</strong>
                    <?php
                    $names = array_map(static fn(array $s): string => $s['subject_name'], $empty_pool_subjects);
                    echo e(implode(', ', $names) . ' currently has 0 active questions. Students cannot start a quiz in that subject until you publish or restore at least one question.');
                    ?>
                </span>
            </div>
        <?php endif; ?>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status" aria-live="polite"><span><?php echo e($flash_success); ?></span></div>
        <?php endif; ?>
        <?php if ($flash_error !== '' && !$use_post_values): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($flash_error); ?></span></div>
        <?php endif; ?>

        <!-- Subject Pool Health Chips -->
        <?php if (!empty($subjects)): ?>
            <div class="subject-chip-row" aria-label="Active question count by subject">
                <a href="manage_questions.php?view=<?php echo e($view_mode); ?>"
                    class="subject-chip <?php echo $filter_subject_id === 0 ? 'is-active' : ''; ?>">
                    All Tracks (<?php echo $active_total; ?>)
                </a>
                <?php foreach ($subjects as $s): ?>
                    <?php
                    $sid = (int) $s['subject_id'];
                    $cnt = (int) $s['question_count'];
                    ?>
                    <a href="manage_questions.php?view=<?php echo e($view_mode); ?>&amp;subject_id=<?php echo $sid; ?>"
                        class="subject-chip <?php echo $filter_subject_id === $sid ? 'is-active' : ''; ?>">
                        <?php echo e($s['subject_name']); ?>
                        <span class="badge-pill <?php echo $cnt === 0 ? 'badge-pill--danger' : ($cnt < 5 ? 'badge-pill--warning' : 'badge-pill--success'); ?>"
                            style="padding:0.12rem 0.5rem; font-size:0.7rem;"><?php echo $cnt; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <div class="m3e-btn-group m3e-btn-group--wrap">
                <?php if ($editing_q || $use_post_values): ?>
                    <a href="manage_questions.php?new=1" class="btn btn-primary">+ Add New Question</a>
                <?php else: ?>
                    <button type="button" class="btn btn-primary" data-modal-open="questionAuthoringModal">+ Add New Question</button>
                <?php endif; ?>
            </div>

            <nav class="m3e-btn-group" aria-label="Filter active or archived questions">
                <a href="manage_questions.php?<?php echo e($active_tab_qs); ?>"
                    class="btn <?php echo $view_mode === 'active' ? 'btn-primary is-active' : 'btn-tonal'; ?>"
                    <?php echo $view_mode === 'active' ? 'aria-current="page"' : ''; ?>>Active (<?php echo $active_total; ?>)</a>
                <a href="manage_questions.php?<?php echo e($archived_tab_qs); ?>"
                    class="btn <?php echo $view_mode === 'archived' ? 'btn-primary is-active' : 'btn-tonal'; ?>"
                    <?php echo $view_mode === 'archived' ? 'aria-current="page"' : ''; ?>>Archived (<?php echo $archived_total; ?>)</a>
            </nav>

            <a href="dashboard.php" class="btn btn-outline btn-pill">&larr; Back to Dashboard</a>
        </div>

        <!-- Search & Filter Bar -->
        <form method="GET" action="manage_questions.php" class="filter-bar filter-bar--logs" role="search">
            <input type="hidden" name="view" value="<?php echo e($view_mode); ?>">
            <div class="form-group">
                <label for="qSearchInput" class="form-label">Search Prompt, Options, or Explanation</label>
                <div class="input-icon-wrap">
                    <span class="input-left-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                    </span>
                    <input type="search" id="qSearchInput" name="q" class="form-control m3e-search-pill"
                        value="<?php echo e($search_q); ?>" placeholder="e.g. barter, profit, retail...">
                </div>
            </div>

            <div class="form-group">
                <label for="qFilterSubject" class="form-label">Subject</label>
                <select id="qFilterSubject" name="subject_id" class="form-control">
                    <option value="0">All Subjects</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                            <?php echo e($sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="qFilterOptCount" class="form-label">Options</label>
                <select id="qFilterOptCount" name="opt_count" class="form-control">
                    <option value="0" <?php echo $filter_opt_count === 0 ? 'selected' : ''; ?>>Any (2&ndash;4)</option>
                    <option value="2" <?php echo $filter_opt_count === 2 ? 'selected' : ''; ?>>2 Options</option>
                    <option value="3" <?php echo $filter_opt_count === 3 ? 'selected' : ''; ?>>3 Options</option>
                    <option value="4" <?php echo $filter_opt_count === 4 ? 'selected' : ''; ?>>4 Options</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="manage_questions.php?view=<?php echo e($view_mode); ?>" class="btn btn-tonal">Reset</a>
            </div>
        </form>

        <article class="panel-card">
            <div class="panel-card-header">
                <h2><?php echo $view_mode === 'archived' ? 'Archived Questions' : 'Active Question Pool'; ?></h2>
                <span class="inventory-count-pill"><?php echo $pagination['total']; ?> matching item(s)</span>
            </div>

            <?php if (!empty($questions_list)): ?>
                <div class="table-scroll" role="region" aria-label="Question bank inventory" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Question bank items with subject, truncated prompt, option count, answer key, preview, and actions</caption>
                        <thead>
                            <tr>
                                <th scope="col">QID</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Question</th>
                                <th scope="col">Options</th>
                                <th scope="col">Key</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($questions_list as $row): ?>
                                <?php
                                $qid = (int) $row['question_id'];
                                $sid = (int) $row['subject_id'];
                                $opts = fimi_extract_question_options($row);
                                $opt_count = count($opts);
                                $is_being_edited = ($editing_q && (int) $editing_q['question_id'] === $qid);
                                $is_alt_subject = stripos($row['subject_name'], 'Commerce') !== false;
                                $is_last_in_subject = ($view_mode === 'active' && ($subject_active_counts[$sid] ?? 0) <= 1);
                                $confirm_msg = $is_last_in_subject
                                    ? 'WARNING: This is the LAST active question in ' . $row['subject_name'] . '! Archiving it will prevent students from taking this quiz. Archive anyway?'
                                    : 'Archive question ' . fimi_format_code('QZ', $qid) . '? It will be hidden from active student quizzes until restored.';
                                $excerpt = mb_strlen($row['question_text']) > 90
                                    ? mb_substr($row['question_text'], 0, 90) . '…'
                                    : $row['question_text'];
                                $is_editing = ($editing_question && (int) $editing_question['question_id'] === $qid);
                                ?>
                                <tr class="<?php echo $is_being_edited ? 'is-editing' : ($view_mode === 'archived' ? 'row-archived' : ''); ?>">
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('QZ', $qid)); ?></td>
                                    <td><span class="badge-pill <?php echo $is_alt_subject ? 'badge-pill--success' : ''; ?>"><?php echo e($row['subject_name']); ?></span></td>
                                    <td><?php echo e($excerpt); ?></td>
                                    <td class="tabular-nums"><span class="badge-pill"><?php echo $opt_count; ?> opts</span></td>
                                    <td><span class="badge-pill badge-pill--success"><?php echo e($row['correct_option']); ?></span></td>
                                    <td class="col-actions">
                                        <!-- Safe hidden payload for JS Preview modal -->
                                        <div class="js-question-source is-hidden"
                                            data-q-code="<?php echo e(fimi_format_code('QZ', $qid)); ?>"
                                            data-subject-name="<?php echo e($row['subject_name']); ?>"
                                            data-is-alt="<?php echo $is_alt_subject ? '1' : '0'; ?>"
                                            data-correct-key="<?php echo e(strtoupper($row['correct_option'])); ?>"
                                            data-edit-url="<?php echo $view_mode === 'active' ? e('manage_questions.php?edit_id=' . $qid) : ''; ?>">
                                            <span class="js-q-prompt"><?php echo e($row['question_text']); ?></span>
                                            <span class="js-q-explanation"><?php echo e($row['explanation']); ?></span>
                                            <?php foreach (['A', 'B', 'C', 'D'] as $letter): ?>
                                                <?php if (isset($opts[$letter])): ?>
                                                    <span class="js-q-opt" data-opt-key="<?php echo $letter; ?>"><?php echo e($opts[$letter]); ?></span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="table-action-group">
                                            <button type="button" class="table-action-btn table-action-btn--view js-teacher-preview-question">Preview</button>
                                            <?php if ($view_mode === 'active'): ?>
                                                <a href="manage_questions.php?edit_id=<?php echo $qid; ?>" class="table-action-btn table-action-btn--edit">Edit</a>
                                                <form method="POST" action="manage_questions.php" class="inline-form confirm-archive-form"
                                                    data-confirm-msg="<?php echo e($confirm_msg); ?>">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                                    <input type="hidden" name="action" value="archive">
                                                    <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                                    <button type="submit" class="table-action-btn table-action-btn--delete">Archive</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" action="manage_questions.php?view=archived" class="inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                                    <input type="hidden" name="action" value="restore">
                                                    <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                                    <button type="submit" class="table-action-btn table-action-btn--restore" data-loader-label="Restoring question…">Restore</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <?php
                    $base_qs = array_filter([
                        'view' => $view_mode,
                        'subject_id' => $filter_subject_id ?: null,
                        'opt_count' => $filter_opt_count ?: null,
                        'q' => $search_q !== '' ? $search_q : null,
                    ]);
                    $from_idx = $pagination['offset'] + 1;
                    $to_idx = min($pagination['total'], $pagination['offset'] + count($questions_list));
                    $win_start = max(1, $pagination['page'] - 2);
                    $win_end = min($pagination['pages'], $pagination['page'] + 2);
                    ?>
                    <nav class="pagination-bar" aria-label="Question bank pagination">
                        <span class="pagination-info">Showing <?php echo $from_idx; ?>&ndash;<?php echo $to_idx; ?> of <?php echo $pagination['total']; ?></span>
                        <div class="pagination-links">
                            <?php if ($pagination['page'] > 1): ?>
                                <a class="pagination-btn" href="manage_questions.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] - 1])); ?>">&larr; Prev</a>
                            <?php endif; ?>
                            <?php for ($p = $win_start; $p <= $win_end; $p++): ?>
                                <a class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                    href="manage_questions.php?<?php echo e(http_build_query($base_qs + ['page' => $p])); ?>"
                                    <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></a>
                            <?php endfor; ?>
                            <?php if ($pagination['page'] < $pagination['pages']): ?>
                                <a class="pagination-btn" href="manage_questions.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] + 1])); ?>">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <p>
                        <?php if ($search_q !== '' || $filter_subject_id > 0 || $filter_opt_count > 0): ?>
                            No <?php echo e($view_mode); ?> questions match your current filters.
                        <?php elseif ($view_mode === 'archived'): ?>
                            No archived questions yet.
                        <?php else: ?>
                            No active questions available yet. Click <strong>+ Add New Question</strong> above to add one.
                        <?php endif; ?>
                    </p>
                    <?php if ($search_q !== '' || $filter_subject_id > 0 || $filter_opt_count > 0): ?>
                        <a href="manage_questions.php?view=<?php echo e($view_mode); ?>" class="btn btn-tonal">Clear Filters</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    </div>
</main>

<!-- Question Preview Modal -->
<dialog id="teacherQuestionPreviewModal"
    class="m3e-dialog m3e-dialog--form"
    aria-labelledby="qPreviewHeading"
    data-backdrop-close="true">
    <div class="m3e-dialog-card m3e-dialog-card--form">
        <div class="m3e-dialog-header">
            <h2 id="qPreviewHeading">Question Preview</h2>
            <button type="button" class="icon-close-btn" data-modal-close="teacherQuestionPreviewModal" aria-label="Close question preview">&times;</button>
        </div>
        <div class="m3e-dialog-body">
            <div class="note-reader-meta">
                <span id="qPreviewCode" class="td-mono font-semibold"></span>
                <span id="qPreviewSubject" class="badge-pill"></span>
                <span id="qPreviewKey" class="badge-pill badge-pill--success"></span>
            </div>
            <p id="qPreviewPrompt" class="question-prompt"></p>
            <ul id="qPreviewOptions" class="preview-option-list"></ul>
            <div class="review-explanation" style="margin-bottom:1.15rem;">
                <strong>Teacher Rationale / Student Feedback:</strong>
                <div id="qPreviewExplanation" style="margin-top:0.25rem;"></div>
            </div>
            <div class="note-reader-actions">
                <button type="button" class="btn btn-tonal" data-modal-close="teacherQuestionPreviewModal">Close</button>
                <a id="qPreviewEditLink" href="#" class="btn btn-primary is-hidden">Edit Question</a>
            </div>
        </div>
    </div>
</dialog>

<!-- Add / Edit MCQ Authoring Modal -->
<dialog id="questionAuthoringModal"
    class="m3e-dialog m3e-dialog--form"
    aria-labelledby="questionModalHeading"
    <?php echo $should_open_modal ? 'data-auto-open="true" data-cancel-url="manage_questions.php"' : 'data-backdrop-close="true"'; ?>>
    <div class="m3e-dialog-card m3e-dialog-card--form <?php echo $editing_q ? 'm3e-dialog-card--editing' : ''; ?>">
        <div class="m3e-dialog-header">
            <h2 id="questionModalHeading">
                <?php echo $editing_q
                    ? e('Edit Question (' . fimi_format_code('QZ', (int) $editing_q['question_id']) . ')')
                    : 'Add New Question'; ?>
            </h2>
            <div class="m3e-dialog-header-actions">
                <?php if ($editing_q): ?>
                    <span class="badge-pill badge-pill--uppercase">Edit Mode</span>
                <?php endif; ?>
                <?php if ($should_open_modal): ?>
                    <a href="manage_questions.php" class="icon-close-btn" aria-label="Close modal">&times;</a>
                <?php else: ?>
                    <button type="button" class="icon-close-btn" data-modal-close="questionAuthoringModal" aria-label="Close modal">&times;</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="m3e-dialog-body">
            <div id="questionErrorBox" class="alert alert-danger <?php echo $use_post_values ? '' : 'is-hidden'; ?>" role="alert" aria-live="assertive">
                <span id="questionErrorText"><?php echo $use_post_values ? e($flash_error) : ''; ?></span>
            </div>

            <form id="questionForm" method="POST" action="manage_questions.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_q ? 'update' : 'create'; ?>">
                <?php if ($editing_q): ?>
                    <input type="hidden" name="question_id" value="<?php echo (int) $editing_q['question_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="q_subject" class="form-label">Subject Track</label>
                    <select id="q_subject" name="subject_id" class="form-control" required>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $form_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="question_text" class="form-label">Question Prompt</label>
                    <textarea id="question_text" name="question_text" class="form-control" rows="3" minlength="5"
                        placeholder="Enter a clear, unambiguous MCQ question..." data-autofocus required><?php echo e($form_text); ?></textarea>
                </div>

                <fieldset class="author-options-fieldset form-group" aria-required="true">
                    <legend class="form-label">Answer Options (2 to 4) &amp; Correct Key</legend>
                    <p id="optionLiveHint" class="form-hint" aria-live="polite" style="margin-bottom:0.75rem;">
                        Options A &amp; B are required. Leave C &amp; D blank for a 2-option question, or fill sequentially for 3 or 4 options.
                    </p>

                    <div class="author-options-list">
                        <?php
                        $option_defs = [
                            'A' => ['id' => 'option_a', 'name' => 'option_a', 'val' => $form_opt_a, 'req' => true, 'tag' => 'Required'],
                            'B' => ['id' => 'option_b', 'name' => 'option_b', 'val' => $form_opt_b, 'req' => true, 'tag' => 'Required'],
                            'C' => ['id' => 'option_c', 'name' => 'option_c', 'val' => $form_opt_c, 'req' => false, 'tag' => 'Optional'],
                            'D' => ['id' => 'option_d', 'name' => 'option_d', 'val' => $form_opt_d, 'req' => false, 'tag' => 'Optional'],
                        ];
                        foreach ($option_defs as $letter => $meta):
                            $is_checked = ($form_correct === $letter);
                            $is_disabled = (!$meta['req'] && $meta['val'] === '');
                        ?>
                            <div class="author-option-row <?php echo $is_checked ? 'is-correct-key' : ''; ?> <?php echo $is_disabled ? 'is-option-disabled' : ''; ?>"
                                data-option-letter="<?php echo $letter; ?>">
                                <label class="author-radio-label" for="correctOpt<?php echo $letter; ?>">
                                    <input type="radio" id="correctOpt<?php echo $letter; ?>"
                                        name="correct_option" value="<?php echo $letter; ?>"
                                        <?php echo $letter === 'A' ? 'required' : ''; ?>
                                        <?php echo $is_checked ? 'checked' : ''; ?>
                                        <?php echo $is_disabled ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span class="option-key"><?php echo $letter; ?></span>
                                    <span class="sr-only">Mark option <?php echo $letter; ?> as correct answer</span>
                                </label>

                                <label for="<?php echo $meta['id']; ?>" class="sr-only">Option <?php echo $letter; ?> text</label>
                                <input type="text" id="<?php echo $meta['id']; ?>" name="<?php echo $meta['name']; ?>"
                                    class="author-option-input" maxlength="255"
                                    placeholder="Option <?php echo $letter; ?><?php echo $meta['req'] ? ' (required)' : ' (optional)'; ?>"
                                    value="<?php echo e($meta['val']); ?>" <?php echo $meta['req'] ? 'required' : ''; ?>>

                                <span class="opt-status-tag <?php echo $meta['req'] ? 'opt-status-tag--req' : ''; ?>">
                                    <?php echo $meta['tag']; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="form-group">
                    <label for="explanation" class="form-label">Explanation / Rationale</label>
                    <textarea id="explanation" name="explanation" class="form-control" rows="3" minlength="5"
                        placeholder="Explain why the selected answer is correct..." required><?php echo e($form_explanation); ?></textarea>
                </div>

                <div class="author-form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editing_q ? 'Save Question Changes' : 'Add to Question Bank'; ?>
                    </button>
                    <?php if ($should_open_modal): ?>
                        <a href="manage_questions.php" class="btn btn-tonal">Cancel</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-tonal" data-modal-close="questionAuthoringModal">Cancel</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</dialog>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>