<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Teacher');

$page_title  = 'Manage Revision Notes | Teacher Workstation';
$page_layout = 'teacher';

$csrf_token = fimi_csrf_token();
$teacher_id = fimi_current_user_id();

$flash_success = '';
$flash_error   = '';

if (isset($_GET['status'])) {
    if ($_GET['status'] === 'created') {
        $flash_success = 'New modular revision note published successfully.';
    } elseif ($_GET['status'] === 'updated') {
        $flash_success = 'Revision note updated successfully.';
    } elseif ($_GET['status'] === 'archived') {
        $flash_success = 'Revision note archived cleanly.';
    }
}

$subjects     = [];
$notes_list   = [];
$editing_note = null;

if ($pdo instanceof PDO) {
    // Handle Create, Update, and Soft-Archive POST actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submitted_csrf = $_POST['csrf_token'] ?? '';
        $action         = $_POST['action'] ?? '';

        if (!fimi_verify_csrf($submitted_csrf)) {
            $flash_error = 'Invalid security token. Please refresh and try again.';
        } else {
            try {
                if ($action === 'create') {
                    $subject_id  = (int) ($_POST['subject_id'] ?? 0);
                    $topic_title = trim($_POST['topic_title'] ?? '');
                    $content     = trim($_POST['content'] ?? '');

                    if ($subject_id <= 0 || $topic_title === '' || mb_strlen($topic_title) > 200 || $content === '') {
                        $flash_error = 'Please select a subject and complete both Topic Title and Revision Content.';
                    } else {
                        $ins = $pdo->prepare(
                            'INSERT INTO revision_note (subject_id, user_id, topic_title, content, is_active)
                             VALUES (:sid, :uid, :title, :content, 1)'
                        );
                        $ins->execute([
                            ':sid'     => $subject_id,
                            ':uid'     => $teacher_id,
                            ':title'   => $topic_title,
                            ':content' => $content,
                        ]);
                        $new_id = (int) $pdo->lastInsertId();
                        fimi_audit_log($pdo, $teacher_id, 'NOTE_CREATE', 'revision_note:' . fimi_format_code('NT', $new_id));
                        header('Location: manage_notes.php?status=created');
                        exit;
                    }
                } elseif ($action === 'update') {
                    $note_id     = (int) ($_POST['note_id'] ?? 0);
                    $subject_id  = (int) ($_POST['subject_id'] ?? 0);
                    $topic_title = trim($_POST['topic_title'] ?? '');
                    $content     = trim($_POST['content'] ?? '');

                    if ($note_id <= 0 || $subject_id <= 0 || $topic_title === '' || mb_strlen($topic_title) > 200 || $content === '') {
                        $flash_error = 'All note fields are required when updating.';
                    } else {
                        // BR-03 ownership check: user_id = :uid
                        $upd = $pdo->prepare(
                            'UPDATE revision_note
                             SET subject_id = :sid, topic_title = :title, content = :content
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 1'
                        );
                        $upd->execute([
                            ':sid'     => $subject_id,
                            ':title'   => $topic_title,
                            ':content' => $content,
                            ':nid'     => $note_id,
                            ':uid'     => $teacher_id,
                        ]);
                        fimi_audit_log($pdo, $teacher_id, 'NOTE_UPDATE', 'revision_note:' . fimi_format_code('NT', $note_id));
                        header('Location: manage_notes.php?status=updated');
                        exit;
                    }
                } elseif ($action === 'archive') {
                    $note_id = (int) ($_POST['note_id'] ?? 0);

                    if ($note_id > 0) {
                        // Soft-delete preserving audit integrity (BR-03)
                        $arch = $pdo->prepare(
                            'UPDATE revision_note
                             SET is_active = 0, deleted_at = NOW()
                             WHERE note_id = :nid AND user_id = :uid AND is_active = 1'
                        );
                        $arch->execute([
                            ':nid' => $note_id,
                            ':uid' => $teacher_id,
                        ]);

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

    // Load active subjects, active notes inventory, and optional edit target
    try {
        $subj_stmt = $pdo->query('SELECT subject_id, subject_name FROM subject WHERE is_active = 1 ORDER BY subject_id ASC');
        $subjects  = $subj_stmt ? $subj_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $inv_stmt = $pdo->query(
            'SELECT rn.note_id, rn.user_id, rn.topic_title, rn.date_posted, s.subject_name, u.full_name AS author_name
             FROM revision_note rn
             INNER JOIN subject s ON s.subject_id = rn.subject_id
             INNER JOIN user u ON u.user_id = rn.user_id
             WHERE rn.is_active = 1
             ORDER BY rn.date_posted DESC, rn.note_id DESC'
        );
        $notes_list = $inv_stmt ? $inv_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        if (isset($_GET['edit_id'])) {
            $edit_id = (int) $_GET['edit_id'];
            if ($edit_id > 0) {
                $ed_stmt = $pdo->prepare(
                    'SELECT note_id, subject_id, topic_title, content
                     FROM revision_note
                     WHERE note_id = :nid AND user_id = :uid AND is_active = 1
                     LIMIT 1'
                );
                $ed_stmt->execute([':nid' => $edit_id, ':uid' => $teacher_id]);
                $editing_note = $ed_stmt->fetch(PDO::FETCH_ASSOC) ?: null;

                if (!$editing_note) {
                    $flash_error = 'You can only edit revision notes authored under your own account.';
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[FiMi Load Notes Error] ' . $e->getMessage());
        $flash_error = 'Unable to load revision notes inventory.';
    }
}

$form_subject_id  = $editing_note ? (int) $editing_note['subject_id'] : (int) ($_POST['subject_id'] ?? ($subjects[0]['subject_id'] ?? 0));
$form_topic_title = $editing_note ? $editing_note['topic_title'] : trim($_POST['topic_title'] ?? '');
$form_content     = $editing_note ? $editing_note['content'] : trim($_POST['content'] ?? '');

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-primary">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-outline">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status">
                <span><?php echo htmlspecialchars($flash_success, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($flash_error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Notes Inventory Table -->
        <section class="inventory-card" aria-label="Revision notes inventory">
            <div class="inventory-card-head">
                <h2>Curriculum Revision Notes Inventory (Cambridge Business &amp; Commerce)</h2>
                <span class="inventory-count-pill"><?php echo count($notes_list); ?> active note(s)</span>
            </div>

            <?php if (!empty($notes_list)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Note ID</th>
                                <th>Subject</th>
                                <th>Topic Title</th>
                                <th>Author</th>
                                <th>Date Posted</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($notes_list as $row): ?>
                                <?php
                                $nid       = (int) $row['note_id'];
                                $note_code = fimi_format_code('NT', $nid);
                                $is_owner  = ((int) $row['user_id'] === $teacher_id);
                                ?>
                                <tr>
                                    <td data-label="Note ID"><strong><?php echo htmlspecialchars($note_code, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Subject"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Topic Title"><?php echo htmlspecialchars($row['topic_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Author"><?php echo htmlspecialchars($row['author_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Date Posted"><?php echo htmlspecialchars(date('Y-m-d', strtotime($row['date_posted'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Actions" class="table-actions">
                                        <?php if ($is_owner): ?>
                                            <a href="manage_notes.php?edit_id=<?php echo $nid; ?>#noteAuthoringCard" class="action-edit">Edit</a>
                                            <form action="manage_notes.php" method="POST" class="confirm-archive-form" data-confirm-msg="Archive revision note <?php echo htmlspecialchars($note_code, ENT_QUOTES, 'UTF-8'); ?>? It will be hidden from students while keeping audit history." style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="archive">
                                                <input type="hidden" name="note_id" value="<?php echo $nid; ?>">
                                                <button type="submit" class="action-delete" style="background:none; border:none; padding:0; font:inherit; cursor:pointer;">Archive</button>
                                            </form>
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
                <div class="alert alert-warning" role="status">
                    <span>No active revision notes found. Create your first modular note below.</span>
                </div>
            <?php endif; ?>
        </section>

        <!-- Note Authoring / Editing Card -->
        <section class="authoring-card" id="noteAuthoringCard">
            <div class="authoring-card-head">
                <div>
                    <span class="eyebrow">Note Authoring</span>
                    <h2>
                        <?php echo $editing_note
                            ? 'Edit Revision Note (' . htmlspecialchars(fimi_format_code('NT', (int) $editing_note['note_id']), ENT_QUOTES, 'UTF-8') . ')'
                            : 'Author New Modular Revision Note'; ?>
                    </h2>
                </div>
            </div>

            <div id="noteErrorBox" class="alert alert-danger is-hidden" role="alert">
                <span id="noteErrorText"></span>
            </div>

            <form id="noteForm" action="manage_notes.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_note ? 'update' : 'create'; ?>">
                <?php if ($editing_note): ?>
                    <input type="hidden" name="note_id" value="<?php echo (int) $editing_note['note_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="note_subject" class="form-label">Subject</label>
                    <select id="note_subject" name="subject_id" class="form-control" required>
                        <?php foreach ($subjects as $sub): ?>
                            <option
                                value="<?php echo (int) $sub['subject_id']; ?>"
                                <?php echo $form_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_name'] . ' (' . $sub['curriculum_level'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="topic_title" class="form-label">Topic Title</label>
                    <input
                        type="text"
                        id="topic_title"
                        name="topic_title"
                        class="form-control"
                        placeholder="e.g. Topic 2.1: Market Research Methods"
                        maxlength="200"
                        value="<?php echo htmlspecialchars($form_topic_title, ENT_QUOTES, 'UTF-8'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label for="note_content" class="form-label">Revision Content</label>
                    <textarea
                        id="note_content"
                        name="content"
                        class="form-control"
                        placeholder="Write syllabus-aligned study notes, key definitions, and examples..."
                        rows="5"
                        required><?php echo htmlspecialchars($form_content, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>

                <div class="authoring-footer">
                    <a href="<?php echo $editing_note ? 'manage_notes.php' : 'dashboard.php'; ?>" class="btn btn-outline">
                        <?php echo $editing_note ? 'Cancel Edit' : 'Cancel'; ?>
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span><?php echo $editing_note ? 'Save & Update Note' : 'Save & Publish Note'; ?></span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>