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

$flash_success = match ($_GET['status'] ?? '') {
    'created' => 'New modular revision note published successfully.',
    'updated' => 'Revision note updated successfully.',
    'archived' => 'Revision note archived cleanly.',
    default => '',
};
$flash_error = '';

$subjects = [];
$active_subject_ids = [];
$notes_list = [];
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
                    } elseif ($topic_title === '' || mb_strlen($topic_title) > 200 || $content === '') {
                        $flash_error = 'Please complete both Topic Title (max 200 characters) and Revision Content.';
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
                    } elseif ($topic_title === '' || mb_strlen($topic_title) > 200 || $content === '') {
                        $flash_error = 'All note fields are required when updating (title max 200 characters).';
                    } else {
                        $own_stmt = $pdo->prepare(
                            'SELECT note_id FROM revision_note
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 1
                             LIMIT 1'
                        );
                        $own_stmt->execute([':nid' => $note_id, ':uid' => $teacher_id]);

                        if (!$own_stmt->fetch(PDO::FETCH_ASSOC)) {
                            fimi_audit_log($pdo, $teacher_id, 'NOTE_UPDATE_DENIED', 'revision_note:' . fimi_format_code('NT', $note_id));
                            $flash_error = 'Unable to update note (not found or owned by another teacher).';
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

                    if ($note_id > 0) {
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
                        $flash_error = 'Unable to archive note (not found or owned by another teacher).';
                    }
                }
            } catch (Throwable $e) {
                error_log('[FiMi Manage Notes Error] ' . $e->getMessage());
                $flash_error = 'Unable to save note changes right now. Please try again.';
            }
        }
    }

    try {
        $inv_stmt = $pdo->query(
            'SELECT rn.note_id, rn.user_id, rn.topic_title, rn.date_posted, s.subject_name, u.full_name AS author_name
             FROM revision_note rn
             INNER JOIN subject s ON s.subject_id = rn.subject_id
             INNER JOIN user u ON u.user_id = rn.user_id
             WHERE rn.is_active = 1
             ORDER BY rn.date_posted DESC, rn.note_id DESC'
        );
        $notes_list = $inv_stmt ? $inv_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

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
                $flash_error = 'You can only edit revision notes authored under your own account.';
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
    $form_subject_id = $editing_note ? (int) $editing_note['subject_id'] : (int) ($subjects[0]['subject_id'] ?? 0);
    $form_topic_title = $editing_note ? $editing_note['topic_title'] : '';
    $form_content = $editing_note ? $editing_note['content'] : '';
}

$should_open_modal = ($editing_note !== null || $use_post_values || $open_new_modal);

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Teacher Workstation &middot; <?php echo e($teacher_code); ?></span>
                <h1>Manage Revision Notes</h1>
                <p>Create, edit, and safely soft-archive Business &amp; Commerce study units.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill"><?php echo count($notes_list); ?> active note(s)</span>
            </div>
        </section>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status" aria-live="polite"><span><?php echo e($flash_success); ?></span></div>
        <?php endif; ?>
        <?php if ($flash_error !== '' && !$use_post_values): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($flash_error); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <?php if ($editing_note || $use_post_values): ?>
                <a href="manage_notes.php?new=1" class="btn btn-primary">+ Add New Revision Note</a>
            <?php else: ?>
                <button type="button" class="btn btn-primary" data-modal-open="noteAuthoringModal">+ Add New Revision Note</button>
            <?php endif; ?>
            <a href="dashboard.php" class="btn btn-outline btn-pill">&larr; Workstation Home</a>
        </div>

        <section class="panel-card" aria-labelledby="notesInventoryHeading">
            <div class="panel-card-header">
                <h2 id="notesInventoryHeading">Curriculum Revision Notes Inventory</h2>
                <span class="inventory-count-pill"><?php echo count($notes_list); ?> published</span>
            </div>

            <?php if (!empty($notes_list)): ?>
                <div class="table-scroll" role="region" aria-label="Revision notes inventory" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Active curriculum revision notes with ownership-scoped edit and archive actions</caption>
                        <thead>
                            <tr>
                                <th scope="col">Note ID</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Topic Title</th>
                                <th scope="col">Author</th>
                                <th scope="col">Posted</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($notes_list as $row): ?>
                                <?php
                                $nid = (int) $row['note_id'];
                                $note_code = fimi_format_code('NT', $nid);
                                $is_owner = ((int) $row['user_id'] === $teacher_id);
                                $is_editing = ($editing_note && (int) $editing_note['note_id'] === $nid);
                                ?>
                                <tr class="<?php echo $is_editing ? 'is-editing' : ''; ?>">
                                    <td class="col-title tabular-nums"><?php echo e($note_code); ?></td>
                                    <td><span class="badge-pill"><?php echo e($row['subject_name']); ?></span></td>
                                    <td class="col-title"><?php echo e($row['topic_title']); ?></td>
                                    <td><?php echo e($row['author_name']); ?></td>
                                    <td class="tabular-nums"><?php echo e(date('Y-m-d', strtotime($row['date_posted']))); ?></td>
                                    <td class="col-actions">
                                        <?php if ($is_owner): ?>
                                            <div class="table-action-group">
                                                <a href="manage_notes.php?edit_id=<?php echo $nid; ?>"
                                                    class="table-action-btn table-action-btn--edit"
                                                    aria-label="Edit note <?php echo e($note_code); ?>: <?php echo e($row['topic_title']); ?>">Edit</a>
                                                <form action="manage_notes.php" method="POST" class="confirm-archive-form inline-form"
                                                    data-confirm-msg="Archive revision note <?php echo e($note_code); ?>? It will be hidden from students while keeping audit history.">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                                    <input type="hidden" name="action" value="archive">
                                                    <input type="hidden" name="note_id" value="<?php echo $nid; ?>">
                                                    <button type="submit"
                                                        class="table-action-btn table-action-btn--delete"
                                                        aria-label="Archive note <?php echo e($note_code); ?>: <?php echo e($row['topic_title']); ?>">Archive</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">Read-only</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>No active revision notes found. Click <strong>+ Add New Revision Note</strong> to create your first modular note.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<!-- M3E Popup Modal: Note Authoring -->
<dialog id="noteAuthoringModal" class="m3e-dialog m3e-dialog--form"
    aria-labelledby="noteAuthoringModalTitle"
    <?php echo $should_open_modal ? 'data-auto-open="true"' : ''; ?>
    <?php echo ($editing_note || $open_new_modal) ? 'data-cancel-url="manage_notes.php"' : ''; ?>>
    <div class="m3e-dialog-card m3e-dialog-card--form <?php echo $editing_note ? 'm3e-dialog-card--editing' : ''; ?>">
        <div class="m3e-dialog-header">
            <div>
                <span class="eyebrow" style="margin-bottom:0.15rem;">Note Authoring</span>
                <h2 id="noteAuthoringModalTitle">
                    <?php echo $editing_note
                        ? 'Edit Note (' . e(fimi_format_code('NT', (int) $editing_note['note_id'])) . ')'
                        : 'Author New Note'; ?>
                </h2>
            </div>
            <div class="m3e-dialog-header-actions">
                <?php if ($editing_note): ?>
                    <span class="badge-pill badge-pill--uppercase">Edit Mode</span>
                    <a href="manage_notes.php" class="icon-close-btn" aria-label="Close and exit edit mode">&times;</a>
                <?php elseif ($open_new_modal): ?>
                    <a href="manage_notes.php" class="icon-close-btn" aria-label="Close modal">&times;</a>
                <?php else: ?>
                    <button type="button" class="icon-close-btn" data-modal-close="noteAuthoringModal" aria-label="Close modal">&times;</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="m3e-dialog-body">
            <div id="noteErrorBox" class="alert alert-danger <?php echo ($use_post_values && $flash_error !== '') ? '' : 'is-hidden'; ?>" role="alert">
                <span id="noteErrorText"><?php echo $use_post_values ? e($flash_error) : ''; ?></span>
            </div>

            <form id="noteForm" action="manage_notes.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_note ? 'update' : 'create'; ?>">
                <?php if ($editing_note): ?>
                    <input type="hidden" name="note_id" value="<?php echo (int) $editing_note['note_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="note_subject" class="form-label">Subject</label>
                    <select id="note_subject" name="subject_id" class="form-control" aria-required="true" required>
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
                        data-autofocus
                        placeholder="e.g. Topic 2.1: Market Research Methods" maxlength="200"
                        value="<?php echo e($form_topic_title); ?>" aria-required="true" required>
                </div>

                <div class="form-group">
                    <label for="note_content" class="form-label">Revision Content</label>
                    <textarea id="note_content" name="content" class="form-control"
                        placeholder="Write syllabus-aligned study notes, key definitions, and examples..."
                        rows="7" aria-required="true" required><?php echo e($form_content); ?></textarea>
                </div>

                <div class="author-form-actions">
                    <button type="submit" class="btn <?php echo $editing_note ? 'btn-tertiary' : 'btn-primary'; ?> btn-lg">
                        <?php echo $editing_note ? 'Save & Update Note' : 'Save & Publish Note'; ?>
                    </button>
                    <?php if ($editing_note || $open_new_modal): ?>
                        <a href="manage_notes.php" class="btn btn-tonal btn-lg">Cancel</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-tonal btn-lg" data-modal-close="noteAuthoringModal">Cancel</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</dialog>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>