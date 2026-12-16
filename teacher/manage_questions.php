<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Teacher');

$page_title  = 'Manage Question Bank | Teacher Workstation';
$page_layout = 'teacher';

$csrf_token = fimi_csrf_token();
$teacher_id = fimi_current_user_id();

$flash_success = '';
$flash_error   = '';

if (isset($_GET['status'])) {
    if ($_GET['status'] === 'created') {
        $flash_success = 'Multiple-choice question published to the active pool.';
    } elseif ($_GET['status'] === 'updated') {
        $flash_success = 'Question updated successfully.';
    } elseif ($_GET['status'] === 'archived') {
        $flash_success = 'Question archived from future quizzes without breaking historical logs.';
    }
}

$subjects         = [];
$questions_list   = [];
$editing_question = null;

if ($pdo instanceof PDO) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submitted_csrf = $_POST['csrf_token'] ?? '';
        $action         = $_POST['action'] ?? '';

        if (!fimi_verify_csrf($submitted_csrf)) {
            $flash_error = 'Invalid security token. Please refresh and try again.';
        } else {
            try {
                if ($action === 'create' || $action === 'update') {
                    $question_id    = (int) ($_POST['question_id'] ?? 0);
                    $subject_id     = (int) ($_POST['subject_id'] ?? 0);
                    $question_text  = trim($_POST['question_text'] ?? '');
                    $option_a       = trim($_POST['option_a'] ?? '');
                    $option_b       = trim($_POST['option_b'] ?? '');
                    $option_c       = trim($_POST['option_c'] ?? '');
                    $option_d       = trim($_POST['option_d'] ?? '');
                    $correct_option = strtoupper(trim($_POST['correct_option'] ?? ''));
                    $explanation    = trim($_POST['explanation'] ?? '');

                    if (
                        $subject_id <= 0 ||
                        $question_text === '' ||
                        $option_a === '' || $option_b === '' || $option_c === '' || $option_d === '' ||
                        !in_array($correct_option, ['A', 'B', 'C', 'D'], true) ||
                        $explanation === ''
                    ) {
                        $flash_error = 'Please complete the question text, all four options (A-D), the correct answer key, and the explanatory rationale.';
                    } elseif ($action === 'create') {
                        $ins = $pdo->prepare(
                            'INSERT INTO quiz_question
                                (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option, explanation, is_active)
                             VALUES (:sid, :qt, :oa, :ob, :oc, :od, :co, :exp, 1)'
                        );
                        $ins->execute([
                            ':sid' => $subject_id,
                            ':qt'  => $question_text,
                            ':oa'  => $option_a,
                            ':ob'  => $option_b,
                            ':oc'  => $option_c,
                            ':od'  => $option_d,
                            ':co'  => $correct_option,
                            ':exp' => $explanation,
                        ]);
                        $new_id = (int) $pdo->lastInsertId();
                        fimi_audit_log($pdo, $teacher_id, 'QUESTION_CREATE', 'quiz_question:' . fimi_format_code('Q', $new_id));
                        header('Location: manage_questions.php?status=created');
                        exit;
                    } elseif ($action === 'update' && $question_id > 0) {
                        $upd = $pdo->prepare(
                            'UPDATE quiz_question
                             SET subject_id = :sid, question_text = :qt,
                                 option_a = :oa, option_b = :ob, option_c = :oc, option_d = :od,
                                 correct_option = :co, explanation = :exp
                             WHERE question_id = :qid AND is_active = 1'
                        );
                        $upd->execute([
                            ':sid' => $subject_id,
                            ':qt'  => $question_text,
                            ':oa'  => $option_a,
                            ':ob'  => $option_b,
                            ':oc'  => $option_c,
                            ':od'  => $option_d,
                            ':co'  => $correct_option,
                            ':exp' => $explanation,
                            ':qid' => $question_id,
                        ]);
                        fimi_audit_log($pdo, $teacher_id, 'QUESTION_UPDATE', 'quiz_question:' . fimi_format_code('Q', $question_id));
                        header('Location: manage_questions.php?status=updated');
                        exit;
                    }
                } elseif ($action === 'archive') {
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
        $subj_stmt = $pdo->query('SELECT subject_id, subject_name, curriculum_level FROM subject WHERE is_active = 1 ORDER BY subject_id ASC');
        $subjects  = $subj_stmt ? $subj_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $inv_stmt = $pdo->query(
            'SELECT qq.question_id, qq.question_text, qq.correct_option, s.subject_name
             FROM quiz_question qq
             INNER JOIN subject s ON s.subject_id = qq.subject_id
             WHERE qq.is_active = 1
             ORDER BY qq.question_id DESC'
        );
        $questions_list = $inv_stmt ? $inv_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        if (isset($_GET['edit_id'])) {
            $edit_id = (int) $_GET['edit_id'];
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
        }
    } catch (Throwable $e) {
        error_log('[FiMi Load Questions Error] ' . $e->getMessage());
        $flash_error = 'Unable to load question bank inventory.';
    }
}

$form_subject_id    = $editing_question ? (int) $editing_question['subject_id'] : (int) ($_POST['subject_id'] ?? ($subjects[0]['subject_id'] ?? 0));
$form_question_text = $editing_question ? $editing_question['question_text'] : trim($_POST['question_text'] ?? '');
$form_options       = [
    'A' => $editing_question ? $editing_question['option_a'] : trim($_POST['option_a'] ?? ''),
    'B' => $editing_question ? $editing_question['option_b'] : trim($_POST['option_b'] ?? ''),
    'C' => $editing_question ? $editing_question['option_c'] : trim($_POST['option_c'] ?? ''),
    'D' => $editing_question ? $editing_question['option_d'] : trim($_POST['option_d'] ?? ''),
];
$form_correct     = $editing_question ? $editing_question['correct_option'] : strtoupper(trim($_POST['correct_option'] ?? ''));
$form_explanation = $editing_question ? $editing_question['explanation'] : trim($_POST['explanation'] ?? '');

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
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

        <!-- Question Bank Inventory Table -->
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
                                $qid     = (int) $row['question_id'];
                                $q_code  = fimi_format_code('Q', $qid);
                                $summary = mb_strlen($row['question_text']) > 75
                                    ? mb_substr($row['question_text'], 0, 75) . '...'
                                    : $row['question_text'];
                                ?>
                                <tr>
                                    <td data-label="Question ID"><strong><?php echo htmlspecialchars($q_code, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td data-label="Subject"><?php echo htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Question Summary"><?php echo htmlspecialchars($summary, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Correct Option"><span class="text-success font-semibold">Option <?php echo htmlspecialchars($row['correct_option'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td data-label="Actions" class="table-actions">
                                        <a href="manage_questions.php?edit_id=<?php echo $qid; ?>#questionAuthoringCard" class="action-edit">Edit</a>
                                        <form action="manage_questions.php" method="POST" class="confirm-archive-form" data-confirm-msg="Archive question <?php echo htmlspecialchars($q_code, ENT_QUOTES, 'UTF-8'); ?>? It will be retired from new quizzes while keeping historical logs intact." style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="question_id" value="<?php echo $qid; ?>">
                                            <button type="submit" class="action-delete" style="background:none; border:none; padding:0; font:inherit; cursor:pointer;">Archive</button>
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

        <!-- Question Authoring / Editing Card -->
        <section class="authoring-card" id="questionAuthoringCard">
            <div class="authoring-card-head">
                <div>
                    <span class="eyebrow">Question Authoring</span>
                    <h2>
                        <?php echo $editing_question
                            ? 'Edit Multiple-Choice Question (' . htmlspecialchars(fimi_format_code('Q', (int) $editing_question['question_id']), ENT_QUOTES, 'UTF-8') . ')'
                            : 'Author New Multiple-Choice Question'; ?>
                    </h2>
                </div>
                <a href="<?php echo $editing_question ? 'manage_questions.php' : 'dashboard.php'; ?>" class="icon-close-btn" aria-label="Close authoring panel">&times;</a>
            </div>

            <div id="questionErrorBox" class="alert alert-danger is-hidden" role="alert">
                <span id="questionErrorText"></span>
            </div>

            <form id="questionForm" action="manage_questions.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="<?php echo $editing_question ? 'update' : 'create'; ?>">
                <?php if ($editing_question): ?>
                    <input type="hidden" name="question_id" value="<?php echo (int) $editing_question['question_id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="q_subject" class="form-label">Subject</label>
                    <select id="q_subject" name="subject_id" class="form-control" required>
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
                    <label for="question_text" class="form-label">Question Text</label>
                    <textarea
                        id="question_text"
                        name="question_text"
                        class="form-control"
                        rows="3"
                        placeholder="Enter the Cambridge Year 9 multiple-choice question..."
                        required><?php echo htmlspecialchars($form_question_text, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>

                <div class="form-group">
                    <div class="options-header-row">
                        <span class="form-label mb-0">Answer options</span>
                        <span class="text-muted" style="font-size: 0.78rem;">Select one correct key</span>
                    </div>

                    <div class="author-options-list">
                        <?php foreach ($form_options as $key => $val): ?>
                            <div class="author-option-row <?php echo $form_correct === $key ? 'is-correct-key' : ''; ?>">
                                <span class="author-opt-letter"><?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?></span>
                                <input
                                    type="text"
                                    id="option_<?php echo strtolower($key); ?>"
                                    name="option_<?php echo strtolower($key); ?>"
                                    class="author-opt-input"
                                    placeholder="Enter option <?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>..."
                                    value="<?php echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8'); ?>"
                                    maxlength="255"
                                    aria-label="Option <?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"
                                    required>
                                <label class="correct-key-label">
                                    <input
                                        type="radio"
                                        name="correct_option"
                                        value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $form_correct === $key ? 'checked' : ''; ?>>
                                    <span>Set as Correct Key</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="explanation" class="form-label">Explanatory Rationale (Shown upon student submission)</label>
                    <textarea
                        id="explanation"
                        name="explanation"
                        class="form-control"
                        rows="3"
                        placeholder="Provide the pedagogical explanation shown after submission..."
                        required><?php echo htmlspecialchars($form_explanation, ENT_QUOTES, 'UTF-8'); ?></textarea>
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