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

$flash_success = match ($_GET['status'] ?? '') {
    'created' => 'Multiple-choice question published to the active pool.',
    'updated' => 'Question updated successfully.',
    'archived' => 'Question archived from future quizzes without breaking historical logs.',
    default => '',
};
$flash_error = '';

$subjects = [];
$active_subject_ids = [];
$questions_list = [];
$editing_question = null;
$edit_id_on_error = 0;
$posted_action = '';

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
                if ($posted_action === 'create' || $posted_action === 'update') {
                    $question_id = (int) ($_POST['question_id'] ?? 0);
                    $subject_id = (int) ($_POST['subject_id'] ?? 0);
                    $question_text = trim($_POST['question_text'] ?? '');
                    $option_a = trim($_POST['option_a'] ?? '');
                    $option_b = trim($_POST['option_b'] ?? '');
                    $option_c = trim($_POST['option_c'] ?? '');
                    $option_d = trim($_POST['option_d'] ?? '');
                    $correct_option = strtoupper(trim($_POST['correct_option'] ?? ''));
                    $explanation = trim($_POST['explanation'] ?? '');

                    if ($posted_action === 'update') {
                        $edit_id_on_error = $question_id;
                    }

                    if ($subject_id <= 0 || !in_array($subject_id, $active_subject_ids, true)) {
                        $flash_error = 'Please select a valid active subject module.';
                    } elseif (
                        $question_text === '' ||
                        $option_a === '' || $option_b === '' || $option_c === '' || $option_d === '' ||
                        !in_array($correct_option, ['A', 'B', 'C', 'D'], true) ||
                        $explanation === ''
                    ) {
                        $flash_error = 'Please complete the question text, all four options (A-D), the correct answer key, and the explanatory rationale.';
                    } elseif (
                        mb_strlen($option_a) > 255 ||
                        mb_strlen($option_b) > 255 ||
                        mb_strlen($option_c) > 255 ||
                        mb_strlen($option_d) > 255
                    ) {
                        $flash_error = 'Each answer option (A-D) must not exceed 255 characters.';
                    } elseif ($posted_action === 'create') {
                        $ins = $pdo->prepare(
                            'INSERT INTO quiz_question
                             (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, is_active)
                             VALUES (:sid, :qt, :oa, :ob, :oc, :od, :co, :exp, 1)'
                        );
                        $ins->execute([
                            ':sid' => $subject_id,
                            ':qt' => $question_text,
                            ':oa' => $option_a,
                            ':ob' => $option_b,
                            ':oc' => $option_c,
                            ':od' => $option_d,
                            ':co' => $correct_option,
                            ':exp' => $explanation,
                        ]);
                        $new_id = (int) $pdo->lastInsertId();
                        fimi_audit_log($pdo, $teacher_id, 'QUESTION_CREATE', 'quiz_question:' . fimi_format_code('Q', $new_id));
                        header('Location: manage_questions.php?status=created');
                        exit;
                    } elseif ($posted_action === 'update') {
                        if ($question_id <= 0) {
                            $flash_error = 'Invalid question selected for update.';
                        } else {
                            // Verify active row exists before updating & auditing
                            $exists_stmt = $pdo->prepare(
                                'SELECT question_id FROM quiz_question WHERE question_id = :qid AND is_active = 1 LIMIT 1'
                            );
                            $exists_stmt->execute([':qid' => $question_id]);

                            if (!$exists_stmt->fetch(PDO::FETCH_ASSOC)) {
                                $flash_error = 'Question not found or already archived.';
                                $edit_id_on_error = 0;
                            } else {
                                $upd = $pdo->prepare(
                                    'UPDATE quiz_question
                                     SET subject_id = :sid, question_text = :qt,
                                         option_a = :oa, option_b = :ob, option_c = :oc, option_d = :od,
                                         correct_option = :co, explanation = :exp
                                     WHERE question_id = :qid AND is_active = 1'
                                );
                                $upd->execute([
                                    ':sid' => $subject_id,
                                    ':qt' => $question_text,
                                    ':oa' => $option_a,
                                    ':ob' => $option_b,
                                    ':oc' => $option_c,
                                    ':od' => $option_d,
                                    ':co' => $correct_option,
                                    ':exp' => $explanation,
                                    ':qid' => $question_id,
                                ]);
                                fimi_audit_log($pdo, $teacher_id, 'QUESTION_UPDATE', 'quiz_question:' . fimi_format_code('Q', $question_id));
                                header('Location: manage_questions.php?status=updated');
                                exit;
                            }
                        }
                    }
                } elseif ($posted_action === 'archive') {
                    $question_id = (int) ($_POST['question_id'] ?? 0);
                    if ($question_id > 0) {
                        $arch = $pdo->prepare(
                            'UPDATE quiz_question
                             SET is_active = 0, deleted_at = NOW()
                             WHERE question_id = :qid AND is_active = 1'
                        );
                        $arch->execute([':qid' => $question_id]);

                        if ($arch->rowCount() > 0) {
                            fimi_audit_log($pdo, $teacher_id, 'QUESTION_ARCHIVE', 'quiz_question:' . fimi_format_code('Q', $question_id));
                            header('Location: manage_questions.php?status=archived');
                            exit;
                        }
                        $flash_error = 'Question could not be archived (not found).';
                    }
                }
            } catch (Throwable $e) {
                error_log('[FiMi Manage Questions Error] ' . $e->getMessage());
                $flash_error = 'Unable to save question changes right now. Please try again.';
            }
        }
    }

    try {
        $inv_stmt = $pdo->query(
            'SELECT qq.question_id, qq.question_text, qq.correct_option, s.subject_name
             FROM quiz_question qq
             INNER JOIN subject s ON s.subject_id = qq.subject_id
             WHERE qq.is_active = 1
             ORDER BY qq.question_id DESC'
        );
        $questions_list = $inv_stmt ? $inv_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $edit_id = $edit_id_on_error > 0 ? $edit_id_on_error : (isset($_GET['edit_id']) ? (int) $_GET['edit_id'] : 0);
        if ($edit_id > 0) {
            $ed_stmt = $pdo->prepare(
                'SELECT question_id, subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation
                 FROM quiz_question
                 WHERE question_id = :qid AND is_active = 1
                 LIMIT 1'
            );
            $ed_stmt->execute([':qid' => $edit_id]);
            $editing_question = $ed_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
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
    $form_question_text = trim($_POST['question_text'] ?? '');
    $form_options = [
        'A' => trim($_POST['option_a'] ?? ''),
        'B' => trim($_POST['option_b'] ?? ''),
        'C' => trim($_POST['option_c'] ?? ''),
        'D' => trim($_POST['option_d'] ?? ''),
    ];
    $form_correct = strtoupper(trim($_POST['correct_option'] ?? ''));
    $form_explanation = trim($_POST['explanation'] ?? '');
} else {
    $form_subject_id = $editing_question ? (int) $editing_question['subject_id'] : (int) ($subjects[0]['subject_id'] ?? 0);
    $form_question_text = $editing_question ? $editing_question['question_text'] : '';
    $form_options = [
        'A' => $editing_question ? $editing_question['option_a'] : '',
        'B' => $editing_question ? $editing_question['option_b'] : '',
        'C' => $editing_question ? $editing_question['option_c'] : '',
        'D' => $editing_question ? $editing_question['option_d'] : '',
    ];
    $form_correct = $editing_question ? $editing_question['correct_option'] : '';
    $form_explanation = $editing_question ? $editing_question['explanation'] : '';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Teacher / Admin Workstation &middot; <?php echo e($teacher_code); ?></span>
            <h1>Manage Question Bank</h1>
            <p>Author multiple-choice questions, define answer keys, and maintain rationales for student quizzes.</p>
        </section>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status"><span><?php echo e($flash_success); ?></span></div>
        <?php endif; ?>

        <?php if ($flash_error !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($flash_error); ?></span></div>
        <?php endif; ?>

        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
            <a href="dashboard.php" class="btn btn-outline">&larr; Workstation Home</a>
        </div>

        <section class="inventory-card" aria-label="Question bank inventory">
            <div class="inventory-card-head">
                <h2>Curriculum Question Bank Inventory (Cambridge Business &amp; Commerce)</h2>
                <span class="inventory-count-pill"><?php echo count($questions_list); ?> active question(s)</span>
            </div>

            <?php if (!empty($questions_list)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Question ID</th>
                                <th>Subject</th>
                                <th>Question Summary</th>
                                <th>Correct Option</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($questions_list as $row): ?>
                                <?php
                                $qid = (int) $row['question_id'];
                                $q_code = fimi_format_code('Q', $qid);
                                $summary = mb_strlen($row['question_text']) > 75
                                    ? mb_substr($row['question_text'], 0, 75) . '...'
                                    : $row['question_text'];
                                ?>
                                <tr>
                                    <td data-label="Question ID"><strong><?php echo e($q_code); ?></strong></td>
                                    <td data-label="Subject"><?php echo e($row['subject_name']); ?></td>
                                    <td data-label="Question Summary"><?php echo e($summary); ?></td>
                                    <td data-label="Correct Option"><span class="text-success font-semibold">Option <?php echo e($row['correct_option']); ?></span></td>
                                    <td data-label="Actions" class="table-actions">
                                        <a href="manage_questions.php?edit_id=<?php echo $qid; ?>#questionAuthoringCard" class="action-edit">Edit</a>
                                        <form action="manage_questions.php" method="POST" class="confirm-archive-form inline-form" data-confirm-msg="Archive question <?php echo e($q_code); ?>? It will be retired from new quizzes while keeping historical logs intact.">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                            <button type="submit" class="action-delete">Archive</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-warning" role="status">
                    <span>No active questions in the bank yet. Author your first question below.</span>
                </div>
            <?php endif; ?>
        </section>

        <section class="authoring-card <?php echo $editing_question ? 'authoring-card--editing' : ''; ?>" id="questionAuthoringCard">
            <div class="authoring-card-head">
                <div>
                    <span class="eyebrow">Question Authoring</span>
                    <h2>
                        <?php echo $editing_question
                            ? 'Edit Multiple-Choice Question (' . e(fimi_format_code('Q', (int) $editing_question['question_id'])) . ')'
                            : 'Author New Multiple-Choice Question'; ?>
                    </h2>
                </div>
                <div class="table-actions">
                    <?php if ($editing_question): ?>
                        <span class="badge-pill badge-pill--uppercase">Edit Mode</span>
                    <?php endif; ?>
                    <a href="<?php echo $editing_question ? 'manage_questions.php' : 'dashboard.php'; ?>" class="icon-close-btn" aria-label="Close authoring panel">&times;</a>
                </div>
            </div>

            <div id="questionErrorBox" class="alert alert-danger is-hidden" role="alert">
                <span id="questionErrorText"></span>
            </div>

            <form id="questionForm" action="manage_questions.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_question ? 'update' : 'create'; ?>">
                <?php if ($editing_question): ?>
                    <input type="hidden" name="question_id" value="<?php echo (int) $editing_question['question_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="q_subject" class="form-label">Subject</label>
                    <select id="q_subject" name="subject_id" class="form-control" required>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $form_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name'] . ' (' . ($sub['curriculum_level'] ?? 'Year 9') . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="question_text" class="form-label">Question Text</label>
                    <textarea id="question_text" name="question_text" class="form-control" rows="3"
                        placeholder="Enter the Cambridge Year 9 multiple-choice question..." required><?php echo e($form_question_text); ?></textarea>
                </div>

                <div class="form-group">
                    <div class="options-header-row">
                        <span class="form-label mb-0">Answer options</span>
                        <span class="text-muted">Select one correct key</span>
                    </div>

                    <div class="author-options-list">
                        <?php foreach ($form_options as $key => $val): ?>
                            <div class="author-option-row <?php echo $form_correct === $key ? 'is-correct-key' : ''; ?>">
                                <span class="author-opt-letter"><?php echo e($key); ?></span>
                                <input type="text" id="option_<?php echo strtolower($key); ?>" name="option_<?php echo strtolower($key); ?>"
                                    class="author-opt-input" placeholder="Enter option <?php echo e($key); ?>..."
                                    value="<?php echo e($val); ?>" maxlength="255" aria-label="Option <?php echo e($key); ?>" required>
                                <label class="correct-key-label">
                                    <input type="radio" name="correct_option" value="<?php echo e($key); ?>" <?php echo $form_correct === $key ? 'checked' : ''; ?>>
                                    <span>Set as Correct Key</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="explanation" class="form-label">Explanatory Rationale (Shown upon student submission)</label>
                    <textarea id="explanation" name="explanation" class="form-control" rows="3"
                        placeholder="Provide the pedagogical explanation shown after submission..." required><?php echo e($form_explanation); ?></textarea>
                </div>

                <div class="authoring-footer">
                    <a href="<?php echo $editing_question ? 'manage_questions.php' : 'dashboard.php'; ?>" class="btn btn-outline">
                        <?php echo $editing_question ? 'Cancel Edit' : 'Cancel'; ?>
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span><?php echo $editing_question ? 'Save & Update Question' : 'Save & Publish Question'; ?></span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>