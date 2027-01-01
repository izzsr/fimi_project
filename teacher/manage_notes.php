<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Teacher');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Manage Revision Notes | Teacher Workstation';
$page_layout = 'teacher';

$csrf_token = fimi_csrf_token();
$teacher_id = fimi_current_user_id();
$teacher_code = fimi_format_code('TC', $teacher_id);

$view_mode = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$filter_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : 0;
$search_q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$page_num = max(1, (int) ($_GET['page'] ?? 1));
$per_page = 10;

$flash_success = match ($_GET['status'] ?? '') {
    'created' => 'New modular revision note published successfully.',
    'updated' => 'Revision note updated successfully.',
    'archived' => 'Revision note archived cleanly. You can restore it anytime from the Archived tab.',
    'restored' => 'Revision note restored and visible to students again.',
    default => '',
};
$flash_error = '';

$subjects = [];
$active_subject_ids = [];
$notes_list = [];
$active_total = 0;
$archived_total = 0;
$pagination = fimi_paginate(0, $per_page, 1);
$editing_note = null;
$edit_id_on_error = 0;
$posted_action = '';
$open_new_modal = (($_GET['new'] ?? '') === '1');

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $active_subject_ids = array_map(static fn(array $s): int => (int) $s['subject_id'], $subjects);
    } catch (Throwable $e) {
        error_log('[FiMi Load Subjects Error] ' . $e->getMessage());
        $flash_error = 'Unable to load active subject modules.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $posted_action = $_POST['action'] ?? '';

        if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
            $flash_error = 'Invalid security token. Please refresh and try again.';
        } else {
            try {
                if ($posted_action === 'create') {
                    $subject_id = (int) ($_POST['subject_id'] ?? 0);
                    $topic_title = trim($_POST['topic_title'] ?? '');
                    $content = trim($_POST['content'] ?? '');

                    if ($subject_id <= 0 || !in_array($subject_id, $active_subject_ids, true)) {
                        $flash_error = 'Please select a valid active subject module.';
                    } elseif (mb_strlen($topic_title) < 3 || mb_strlen($topic_title) > 200) {
                        $flash_error = 'Topic title must be between 3 and 200 characters.';
                    } elseif (mb_strlen($content) < 10) {
                        $flash_error = 'Revision content must be at least 10 characters long.';
                    } else {
                        $ins = $pdo->prepare(
                            'INSERT INTO revision_note (subject_id, user_id, topic_title, content, is_active)
                             VALUES (:sid, :uid, :title, :content, 1)'
                        );
                        $ins->execute([
                            ':sid' => $subject_id,
                            ':uid' => $teacher_id,
                            ':title' => $topic_title,
                            ':content' => $content,
                        ]);
                        $new_id = (int) $pdo->lastInsertId();
                        fimi_audit_log($pdo, $teacher_id, 'NOTE_CREATE', 'revision_note:' . fimi_format_code('NT', $new_id));
                        header('Location: manage_notes.php?status=created');
                        exit;
                    }
                } elseif ($posted_action === 'update') {
                    $note_id = (int) ($_POST['note_id'] ?? 0);
                    $subject_id = (int) ($_POST['subject_id'] ?? 0);
                    $topic_title = trim($_POST['topic_title'] ?? '');
                    $content = trim($_POST['content'] ?? '');
                    $edit_id_on_error = $note_id;

                    if ($note_id <= 0) {
                        $flash_error = 'Invalid revision note selected for update.';
                    } elseif ($subject_id <= 0 || !in_array($subject_id, $active_subject_ids, true)) {
                        $flash_error = 'Please select a valid active subject module.';
                    } elseif (mb_strlen($topic_title) < 3 || mb_strlen($topic_title) > 200) {
                        $flash_error = 'Topic title must be between 3 and 200 characters.';
                    } elseif (mb_strlen($content) < 10) {
                        $flash_error = 'Revision content must be at least 10 characters long.';
                    } else {
                        $own_stmt = $pdo->prepare(
                            'SELECT note_id FROM revision_note
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 1
                             LIMIT 1'
                        );
                        $own_stmt->execute([':nid' => $note_id, ':uid' => $teacher_id]);

                        if (!$own_stmt->fetch(PDO::FETCH_ASSOC)) {
                            fimi_audit_log($pdo, $teacher_id, 'NOTE_UPDATE_DENIED', 'revision_note:' . fimi_format_code('NT', $note_id));
                            $flash_error = 'Unable to update note (not found, archived, or owned by another teacher).';
                            $edit_id_on_error = 0;
                        } else {
                            $upd = $pdo->prepare(
                                'UPDATE revision_note
                                 SET subject_id = :sid, topic_title = :title, content = :content
                                 WHERE note_id = :nid AND user_id = :uid AND is_active = 1'
                            );
                            $upd->execute([
                                ':sid' => $subject_id,
                                ':title' => $topic_title,
                                ':content' => $content,
                                ':nid' => $note_id,
                                ':uid' => $teacher_id,
                            ]);
                            fimi_audit_log($pdo, $teacher_id, 'NOTE_UPDATE', 'revision_note:' . fimi_format_code('NT', $note_id));
                            header('Location: manage_notes.php?status=updated');
                            exit;
                        }
                    }
                } elseif ($posted_action === 'archive') {
                    $note_id = (int) ($_POST['note_id'] ?? 0);
                    if ($note_id <= 0) {
                        $flash_error = 'Invalid revision note selected for archiving.';
                    } else {
                        $arch = $pdo->prepare(
                            'UPDATE revision_note
                             SET is_active = 0, deleted_at = NOW()
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 1'
                        );
                        $arch->execute([':nid' => $note_id, ':uid' => $teacher_id]);

                        if ($arch->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'NOTE_ARCHIVE', 'revision_note:' . fimi_format_code('NT', $note_id));
                            header('Location: manage_notes.php?status=archived');
                            exit;
                        }
                        $flash_error = 'Unable to archive note (not found, already archived, or owned by another teacher).';
                    }
                } elseif ($posted_action === 'restore') {
                    $note_id = (int) ($_POST['note_id'] ?? 0);
                    if ($note_id <= 0) {
                        $flash_error = 'Invalid revision note selected for restoration.';
                    } else {
                        $rest = $pdo->prepare(
                            'UPDATE revision_note
                             SET is_active = 1, deleted_at = NULL
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 0'
                        );
                        $rest->execute([':nid' => $note_id, ':uid' => $teacher_id]);

                        if ($rest->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'NOTE_RESTORE', 'revision_note:' . fimi_format_code('NT', $note_id));
                            header('Location: manage_notes.php?view=archived&status=restored');
                            exit;
                        }
                        $flash_error = 'Unable to restore note (not found, already active, or owned by another teacher).';
                    }
                }
            } catch (Throwable $e) {
                error_log('[FiMi Manage Notes Error] ' . $e->getMessage());
                $flash_error = 'Unable to save note changes right now. Please try again.';
            }
        }
    }

    try {
        $counts = $pdo->query(
            'SELECT
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_cnt,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS archived_cnt
             FROM revision_note'
        )->fetch(PDO::FETCH_ASSOC);
        $active_total = (int) ($counts['active_cnt'] ?? 0);
        $archived_total = (int) ($counts['archived_cnt'] ?? 0);

        $target_active = ($view_mode === 'archived') ? 0 : 1;
        $where_parts = ['rn.is_active = :active_flag'];
        $params = [':active_flag' => [$target_active, PDO::PARAM_INT]];

        if ($filter_subject_id > 0) {
            $where_parts[] = 'rn.subject_id = :sid';
            $params[':sid'] = [$filter_subject_id, PDO::PARAM_INT];
        }
        if ($search_q !== '') {
            $like = '%' . $search_q . '%';
            $where_parts[] = '(rn.topic_title LIKE :kw1 OR rn.content LIKE :kw2 OR u.full_name LIKE :kw3)';
            $params[':kw1'] = [$like, PDO::PARAM_STR];
            $params[':kw2'] = [$like, PDO::PARAM_STR];
            $params[':kw3'] = [$like, PDO::PARAM_STR];
        }

        $where_sql = implode(' AND ', $where_parts);

        $cnt_stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM revision_note rn
             INNER JOIN subject s ON s.subject_id = rn.subject_id
             INNER JOIN user u ON u.user_id = rn.user_id
             WHERE {$where_sql}"
        );
        foreach ($params as $k => [$val, $type]) {
            $cnt_stmt->bindValue($k, $val, $type);
        }
        $cnt_stmt->execute();
        $filtered_total = (int) $cnt_stmt->fetchColumn();

        $pagination = fimi_paginate($filtered_total, $per_page, $page_num);

        $order_sql = ($view_mode === 'archived')
            ? 'rn.deleted_at DESC, rn.note_id DESC'
            : 'rn.date_posted DESC, rn.note_id DESC';

        $inv_stmt = $pdo->prepare(
            "SELECT rn.note_id, rn.subject_id, rn.user_id, rn.topic_title, rn.content,
                    rn.date_posted, rn.updated_at, rn.deleted_at,
                    s.subject_name, u.full_name AS author_name
             FROM revision_note rn
             INNER JOIN subject s ON s.subject_id = rn.subject_id
             INNER JOIN user u ON u.user_id = rn.user_id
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
        $notes_list = $inv_stmt->fetchAll(PDO::FETCH_ASSOC);

        $edit_id = $edit_id_on_error > 0 ? $edit_id_on_error : (isset($_GET['edit_id']) ? (int) $_GET['edit_id'] : 0);
        if ($edit_id > 0) {
            $ed_stmt = $pdo->prepare(
                'SELECT note_id, subject_id, topic_title, content
                 FROM revision_note
                 WHERE note_id = :nid AND user_id = :uid AND is_active = 1
                 LIMIT 1'
            );
            $ed_stmt->execute([':nid' => $edit_id, ':uid' => $teacher_id]);
            $editing_note = $ed_stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if (!$editing_note && isset($_GET['edit_id'])) {
                $flash_error = 'You can only edit active revision notes authored under your own account.';
            }
        }
    } catch (Throwable $e) {
        error_log('[FiMi Load Notes Error] ' . $e->getMessage());
        $flash_error = 'Unable to load revision notes inventory.';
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
    $form_topic_title = trim($_POST['topic_title'] ?? '');
    $form_content = trim($_POST['content'] ?? '');
} else {
    $form_subject_id = $editing_note
        ? (int) $editing_note['subject_id']
        : ($filter_subject_id > 0 && in_array($filter_subject_id, $active_subject_ids, true)
            ? $filter_subject_id
            : (int) ($subjects[0]['subject_id'] ?? 0));
    $form_topic_title = $editing_note ? $editing_note['topic_title'] : '';
    $form_content = $editing_note ? $editing_note['content'] : '';
}

$should_open_modal = ($editing_note !== null || $use_post_values || $open_new_modal);

$active_tab_qs = http_build_query(array_filter([
    'view' => 'active',
    'subject_id' => $filter_subject_id ?: null,
    'q' => $search_q !== '' ? $search_q : null,
]));
$archived_tab_qs = http_build_query(array_filter([
    'view' => 'archived',
    'subject_id' => $filter_subject_id ?: null,
    'q' => $search_q !== '' ? $search_q : null,
]));

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Manage Revision Notes</h1>
                <p>Preview any syllabus note, publish new Business &amp; Commerce units, or safely archive and restore your notes.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill"><?php echo $active_total; ?> active &middot; <?php echo $archived_total; ?> archived</span>
            </div>
        </section>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status" aria-live="polite"><span><?php echo e($flash_success); ?></span></div>
        <?php endif; ?>
        <?php if ($flash_error !== '' && !$use_post_values): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($flash_error); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <div class="m3e-btn-group m3e-btn-group--wrap">
                <?php if ($editing_note || $use_post_values): ?>
                    <a href="manage_notes.php?new=1" class="btn btn-primary">+ Add New Revision Note</a>
                <?php else: ?>
                    <button type="button" class="btn btn-primary" data-modal-open="noteAuthoringModal">+ Add New Revision Note</button>
                <?php endif; ?>
            </div>

            <nav class="m3e-btn-group" aria-label="Filter active or archived notes">
                <a href="manage_notes.php?<?php echo e($active_tab_qs); ?>"
                    class="btn <?php echo $view_mode === 'active' ? 'btn-primary is-active' : 'btn-tonal'; ?>"
                    <?php echo $view_mode === 'active' ? 'aria-current="page"' : ''; ?>>Active (<?php echo $active_total; ?>)</a>
                <a href="manage_notes.php?<?php echo e($archived_tab_qs); ?>"
                    class="btn <?php echo $view_mode === 'archived' ? 'btn-primary is-active' : 'btn-tonal'; ?>"
                    <?php echo $view_mode === 'archived' ? 'aria-current="page"' : ''; ?>>Archived (<?php echo $archived_total; ?>)</a>
            </nav>

            <a href="dashboard.php" class="btn btn-outline btn-pill">&larr; Back to Dashboard</a>
        </div>

        <!-- Search & Subject Filter Bar -->
        <form method="GET" action="manage_notes.php" class="filter-bar" role="search">
            <input type="hidden" name="view" value="<?php echo e($view_mode); ?>">
            <div class="form-group">
                <label for="noteSearchInput" class="form-label">Search Title, Content, or Author</label>
                <div class="input-icon-wrap">
                    <span class="input-left-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                            <circle cx="11" cy="11" r="8" />
                            <line x1="21" y1="21" x2="16.65" y2="16.65" />
                        </svg>
                    </span>
                    <input type="search" id="noteSearchInput" name="q" class="form-control m3e-search-pill"
                        value="<?php echo e($search_q); ?>" placeholder="e.g. Entrepreneurship, Ranjenii...">
                </div>
            </div>

            <div class="form-group">
                <label for="noteFilterSubject" class="form-label">Subject Module</label>
                <select id="noteFilterSubject" name="subject_id" class="form-control">
                    <option value="0">All Subjects</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $filter_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                            <?php echo e($sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply</button>
                <a href="manage_notes.php?view=<?php echo e($view_mode); ?>" class="btn btn-tonal">Reset</a>
            </div>
        </form>

        <article class="panel-card">
            <div class="panel-card-header">
                <h2><?php echo $view_mode === 'archived' ? 'Archived Notes Repository' : 'Published Notes Inventory'; ?></h2>
                <span class="inventory-count-pill"><?php echo $pagination['total']; ?> matching note(s)</span>
            </div>

            <?php if (!empty($notes_list)): ?>
                <div class="table-scroll" role="region" aria-label="Revision notes inventory" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">List of revision notes with subject, author, dates, preview, and management controls</caption>
                        <thead>
                            <tr>
                                <th scope="col">Note ID</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Topic Title</th>
                                <th scope="col">Author</th>
                                <th scope="col"><?php echo $view_mode === 'archived' ? 'Archived' : 'Posted'; ?></th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($notes_list as $row): ?>
                                <?php
                                $nid = (int) $row['note_id'];
                                $is_owner = ((int) $row['user_id'] === $teacher_id);
                                $is_being_edited = ($editing_note && (int) $editing_note['note_id'] === $nid);
                                $is_alt_subject = stripos($row['subject_name'], 'Commerce') !== false;
                                $display_date = ($view_mode === 'archived' && !empty($row['deleted_at']))
                                    ? date('Y-m-d', strtotime($row['deleted_at']))
                                    : date('Y-m-d', strtotime($row['date_posted']));
                                $posted_label = date('d M Y', strtotime($row['date_posted']));
                                $updated_label = !empty($row['updated_at']) ? date('d M Y', strtotime($row['updated_at'])) : '';
                                ?>
                                <tr class="<?php echo $is_being_edited ? 'is-editing' : ($view_mode === 'archived' ? 'row-archived' : ''); ?>">
                                    <td class="col-title tabular-nums"><?php echo e(fimi_format_code('NT', $nid)); ?></td>
                                    <td><span class="badge-pill <?php echo $is_alt_subject ? 'badge-pill--success' : ''; ?>"><?php echo e($row['subject_name']); ?></span></td>
                                    <td class="col-title"><?php echo e($row['topic_title']); ?></td>
                                    <td class="td-muted"><?php echo e($row['author_name']); ?></td>
                                    <td class="tabular-nums"><?php echo e($display_date); ?></td>
                                    <td class="col-actions">
                                        <!-- Safe hidden payload for JS Preview modal (zero JSON/HTML injection risk) -->
                                        <div class="js-note-source is-hidden" data-note-id="<?php echo $nid; ?>"><?php echo e($row['content']); ?></div>

                                        <div class="table-action-group">
                                            <button type="button"
                                                class="table-action-btn table-action-btn--view js-teacher-preview-note"
                                                data-note-code="<?php echo e(fimi_format_code('NT', $nid)); ?>"
                                                data-note-title="<?php echo e($row['topic_title']); ?>"
                                                data-subject-name="<?php echo e($row['subject_name']); ?>"
                                                data-is-alt="<?php echo $is_alt_subject ? '1' : '0'; ?>"
                                                data-note-author="<?php echo e($row['author_name']); ?>"
                                                data-note-date="<?php echo e($posted_label); ?>"
                                                data-note-updated="<?php echo e($updated_label); ?>"
                                                data-edit-url="<?php echo ($is_owner && $view_mode === 'active') ? e('manage_notes.php?edit_id=' . $nid) : ''; ?>">
                                                Preview
                                            </button>

                                            <?php if ($view_mode === 'active'): ?>
                                                <?php if ($is_owner): ?>
                                                    <a href="manage_notes.php?edit_id=<?php echo $nid; ?>" class="table-action-btn table-action-btn--edit">Edit</a>
                                                    <form method="POST" action="manage_notes.php" class="inline-form confirm-archive-form"
                                                        data-confirm-msg="<?php echo e('Archive "' . $row['topic_title'] . '"? It will be hidden from active students until restored.'); ?>">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="archive">
                                                        <input type="hidden" name="note_id" value="<?php echo $nid; ?>">
                                                        <button type="submit" class="table-action-btn table-action-btn--delete">Archive</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="td-muted" style="font-size:0.78rem; padding-inline:0.25rem;">Read-only</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php if ($is_owner): ?>
                                                    <form method="POST" action="manage_notes.php?view=archived" class="inline-form">
                                                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="restore">
                                                        <input type="hidden" name="note_id" value="<?php echo $nid; ?>">
                                                        <button type="submit" class="table-action-btn table-action-btn--restore" data-loader-label="Restoring note…">Restore</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="td-muted" style="font-size:0.78rem; padding-inline:0.25rem;">Archived</span>
                                                <?php endif; ?>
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
                        'q' => $search_q !== '' ? $search_q : null,
                    ]);
                    $from_idx = $pagination['offset'] + 1;
                    $to_idx = min($pagination['total'], $pagination['offset'] + count($notes_list));
                    $win_start = max(1, $pagination['page'] - 2);
                    $win_end = min($pagination['pages'], $pagination['page'] + 2);
                    ?>
                    <nav class="pagination-bar" aria-label="Revision notes pagination">
                        <span class="pagination-info">Showing <?php echo $from_idx; ?>&ndash;<?php echo $to_idx; ?> of <?php echo $pagination['total']; ?></span>
                        <div class="pagination-links">
                            <?php if ($pagination['page'] > 1): ?>
                                <a class="pagination-btn" href="manage_notes.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] - 1])); ?>">&larr; Prev</a>
                            <?php endif; ?>
                            <?php for ($p = $win_start; $p <= $win_end; $p++): ?>
                                <a class="pagination-btn <?php echo $p === $pagination['page'] ? 'is-active' : ''; ?>"
                                    href="manage_notes.php?<?php echo e(http_build_query($base_qs + ['page' => $p])); ?>"
                                    <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>><?php echo $p; ?></a>
                            <?php endfor; ?>
                            <?php if ($pagination['page'] < $pagination['pages']): ?>
                                <a class="pagination-btn" href="manage_notes.php?<?php echo e(http_build_query($base_qs + ['page' => $pagination['page'] + 1])); ?>">Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <p>
                        <?php if ($search_q !== '' || $filter_subject_id > 0): ?>
                            No <?php echo e($view_mode); ?> revision notes match your current filters.
                        <?php elseif ($view_mode === 'archived'): ?>
                            No archived revision notes yet.
                        <?php else: ?>
                            No revision notes published yet. Click <strong>+ Add New Revision Note</strong> above to publish the first unit.
                        <?php endif; ?>
                    </p>
                    <?php if ($search_q !== '' || $filter_subject_id > 0): ?>
                        <a href="manage_notes.php?view=<?php echo e($view_mode); ?>" class="btn btn-tonal">Clear Filters</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    </div>
</main>

<!-- Teacher Note Preview Modal (Read-only for any teacher's note) -->
<dialog id="teacherNotePreviewModal"
    class="m3e-dialog m3e-dialog--form"
    aria-labelledby="tPreviewNoteTitle"
    data-backdrop-close="true">
    <div class="m3e-dialog-card m3e-dialog-card--form">
        <div class="m3e-dialog-header">
            <h2 id="tPreviewNoteTitle">Revision Note Preview</h2>
            <button type="button" class="icon-close-btn" data-modal-close="teacherNotePreviewModal" aria-label="Close note preview">&times;</button>
        </div>
        <div class="m3e-dialog-body">
            <div class="note-reader-meta">
                <span id="tPreviewNoteCode" class="td-mono font-semibold"></span>
                <span id="tPreviewNoteSubject" class="badge-pill"></span>
                <span>Author: <strong id="tPreviewNoteAuthor"></strong></span>
                <span id="tPreviewNoteDate"></span>
            </div>
            <div id="tPreviewNoteContent" class="note-reader-body"></div>
            <div class="note-reader-actions">
                <button type="button" class="btn btn-tonal" data-modal-close="teacherNotePreviewModal">Close</button>
                <a id="tPreviewEditLink" href="#" class="btn btn-primary is-hidden">Edit This Note</a>
            </div>
        </div>
    </div>
</dialog>

<!-- Add / Edit Revision Note Modal -->
<dialog id="noteAuthoringModal"
    class="m3e-dialog m3e-dialog--form"
    aria-labelledby="noteModalHeading"
    <?php echo $should_open_modal ? 'data-auto-open="true" data-cancel-url="manage_notes.php"' : 'data-backdrop-close="true"'; ?>>
    <div class="m3e-dialog-card m3e-dialog-card--form <?php echo $editing_note ? 'm3e-dialog-card--editing' : ''; ?>">
        <div class="m3e-dialog-header">
            <h2 id="noteModalHeading">
                <?php echo $editing_note
                    ? e('Edit Note (' . fimi_format_code('NT', (int) $editing_note['note_id']) . ')')
                    : 'Add New Revision Note'; ?>
            </h2>
            <div class="m3e-dialog-header-actions">
                <?php if ($editing_note): ?>
                    <span class="badge-pill badge-pill--uppercase">Edit Mode</span>
                <?php endif; ?>
                <?php if ($should_open_modal): ?>
                    <a href="manage_notes.php" class="icon-close-btn" aria-label="Close modal">&times;</a>
                <?php else: ?>
                    <button type="button" class="icon-close-btn" data-modal-close="noteAuthoringModal" aria-label="Close modal">&times;</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="m3e-dialog-body">
            <div id="noteErrorBox" class="alert alert-danger <?php echo $use_post_values ? '' : 'is-hidden'; ?>" role="alert" aria-live="assertive">
                <span id="noteErrorText"><?php echo $use_post_values ? e($flash_error) : ''; ?></span>
            </div>

            <form id="noteForm" method="POST" action="manage_notes.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_note ? 'update' : 'create'; ?>">
                <?php if ($editing_note): ?>
                    <input type="hidden" name="note_id" value="<?php echo (int) $editing_note['note_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="note_subject" class="form-label">Subject Module</label>
                    <select id="note_subject" name="subject_id" class="form-control" required>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $form_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="topic_title" class="form-label">Topic Title</label>
                    <input type="text" id="topic_title" name="topic_title" class="form-control"
                        maxlength="200" minlength="3" placeholder="e.g. Introduction to Entrepreneurship"
                        value="<?php echo e($form_topic_title); ?>" data-autofocus required>
                    <span class="form-hint">Minimum 3 characters, maximum 200 characters.</span>
                </div>

                <div class="form-group">
                    <label for="note_content" class="form-label">Revision Content</label>
                    <textarea id="note_content" name="content" class="form-control" rows="8"
                        minlength="10" placeholder="Enter clear, student-friendly syllabus revision notes..." required><?php echo e($form_content); ?></textarea>
                    <span class="form-hint">Minimum 10 characters. Line breaks are preserved when students read this note.</span>
                </div>

                <div class="author-form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?php echo $editing_note ? 'Save Changes' : 'Publish Revision Note'; ?>
                    </button>
                    <?php if ($should_open_modal): ?>
                        <a href="manage_notes.php" class="btn btn-tonal">Cancel</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-tonal" data-modal-close="noteAuthoringModal">Cancel</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</dialog>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>