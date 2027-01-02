<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
/** @var string|null $db_error */
$db_error = $db_error ?? ($GLOBALS['db_error'] ?? null);

$page_title = 'Interactive Assessment Arena | FiMi (FitMind)';
$page_layout = 'student';
$active_nav = 'quizzes';

$csrf_token = fimi_csrf_token();
$student_id = fimi_current_user_id();
$requested_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$selected_subject_id = $requested_subject_id;

$error_banner = match ($_GET['error'] ?? '') {
    'incomplete_quiz' => 'Please answer all active questions using their displayed options before submitting your quiz attempt.',
    'tampered_submission' => 'The quiz question pool changed while you were answering. Please review the updated questions and try again.',
    'invalid_submission' => 'Please select valid answers and submit the quiz form directly.',
    default => '',
};

$notice_banner = match ($_GET['notice'] ?? '') {
    'result_expired' => 'That previous quiz breakdown is no longer in your current session. Start a new attempt below or view your summary in Progress History.',
    default => '',
};

$subjects = [];
$active_subject = null;
$questions = [];
$subject_attempts = 0;
$subject_best = 0.0;

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, true);
        if (!empty($subjects)) {
            foreach ($subjects as $sub) {
                if ((int) $sub['subject_id'] === $selected_subject_id) {
                    $active_subject = $sub;
                    break;
                }
            }
            if (!$active_subject) {
                $active_subject = $subjects[0];
                $selected_subject_id = (int) $active_subject['subject_id'];
                if ($requested_subject_id > 0 && $notice_banner === '') {
                    $notice_banner = 'The requested subject was unavailable, so we loaded ' . $active_subject['subject_name'] . ' instead.';
                }
            }

            $q_stmt = $pdo->prepare(
                'SELECT question_id, question_text, option_a, option_b, option_c, option_d
                 FROM quiz_question
                 WHERE subject_id = :sid AND is_active = 1
                 ORDER BY question_id ASC'
            );
            $q_stmt->execute([':sid' => $selected_subject_id]);
            $questions = $q_stmt->fetchAll(PDO::FETCH_ASSOC);

            $att_stmt = $pdo->prepare(
                'SELECT COUNT(*) AS cnt, COALESCE(MAX(score_percentage), 0) AS best
                 FROM quiz_attempt
                 WHERE user_id = :uid AND subject_id = :sid'
            );
            $att_stmt->execute([':uid' => $student_id, ':sid' => $selected_subject_id]);
            $att_row = $att_stmt->fetch(PDO::FETCH_ASSOC);
            $subject_attempts = (int) ($att_row['cnt'] ?? 0);
            $subject_best = (float) ($att_row['best'] ?? 0.0);
        }
    } catch (Throwable $e) {
        error_log('[FiMi Take Quiz Error] ' . $e->getMessage());
        $error_banner = 'Unable to load quiz questions right now. Please try again.';
    }
} else {
    $error_banner = $db_error ?? 'Database connection is unavailable.';
}

$total_q = count($questions);
require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Practise &middot; Understand &middot; Improve</span>
                <h1>Interactive Assessment Arena<?php if ($active_subject): ?> &mdash; <?php echo e($active_subject['subject_name']); ?><?php endif; ?></h1>
                <p>Select one option for every question below, then submit for instant server-scored feedback and teacher rationales.</p>
            </div>
            <div class="portal-header-aside" style="flex-wrap:wrap; justify-content:flex-end;">
                <span class="badge-pill badge-pill--success">Attempts: <?php echo $subject_attempts; ?></span>
                <?php if ($subject_attempts > 0): ?>
                    <span class="badge-pill">Best: <?php echo e(number_format($subject_best, 0) . '%'); ?></span>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($notice_banner !== ''): ?>
            <div class="alert alert-warning" role="status"><span><?php echo e($notice_banner); ?></span></div>
        <?php endif; ?>
        <?php if ($error_banner !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($error_banner); ?></span></div>
        <?php endif; ?>

        <?php if (!empty($subjects)): ?>
            <div class="teacher-action-bar">
                <nav class="m3e-btn-group m3e-btn-group--wrap" aria-label="Switch subject track">
                    <?php foreach ($subjects as $sub): ?>
                        <?php
                        $sid = (int) $sub['subject_id'];
                        $is_cur = ($sid === $selected_subject_id);
                        ?>
                        <a href="take_quiz.php?subject_id=<?php echo $sid; ?>"
                            class="btn <?php echo $is_cur ? 'btn-primary is-active' : 'btn-tonal'; ?>"
                            <?php echo $is_cur ? 'aria-current="page"' : ''; ?>>
                            <?php echo e($sub['subject_name']); ?> (<?php echo (int) $sub['question_count']; ?>)
                        </a>
                    <?php endforeach; ?>
                </nav>
                <a href="view_notes.php?subject_id=<?php echo (int) $selected_subject_id; ?>" class="btn btn-outline btn-pill">Review Notes First</a>
            </div>
        <?php endif; ?>

        <div class="quiz-arena">
            <?php if ($total_q > 0): ?>
                <!-- Sticky M3E Wavy Linear Progress Bar & Question Jump Chips -->
                <div class="quiz-status-bar" aria-live="polite">
                    <div class="m3-progress-meta">
                        <span>
                            <span id="quizProgressText">0 / <?php echo $total_q; ?> answered</span>
                            <span id="quizRemainingText" class="td-muted" style="font-weight:600; margin-left:0.5rem;">&middot; <?php echo $total_q; ?> remaining</span>
                        </span>
                        <span id="quizProgressPct">0%</span>
                    </div>
                    <svg id="quizWavySvg" class="m3e-wavy-linear" viewBox="0 0 400 22" preserveAspectRatio="none" role="img" aria-label="Quiz completion wavy progress bar">
                        <line id="quizWavyTrack" class="m3e-wavy-track" x1="4" y1="11" x2="396" y2="11" />
                        <path id="quizWavyPath" class="m3e-wavy-active" d="" />
                        <circle id="quizWavyStop" class="m3e-wavy-stop" cx="396" cy="11" r="3.5" />
                    </svg>
                    <div class="quiz-jump-grid" aria-label="Jump to question">
                        <?php foreach ($questions as $jidx => $jq): ?>
                            <button type="button" class="quiz-jump-chip" data-jump-target="qcard-<?php echo (int) $jq['question_id']; ?>" aria-label="Jump to question <?php echo $jidx + 1; ?>"><?php echo $jidx + 1; ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="quizValidationAlert" class="alert alert-danger is-hidden" role="alert">
                    <span id="quizValidationText">Please answer all questions before submitting your quiz attempt.</span>
                </div>

                <form id="quizForm" action="quiz_process.php" method="POST" novalidate data-warn-unsaved="true">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                    <input type="hidden" name="subject_id" value="<?php echo (int) $selected_subject_id; ?>">

                    <?php foreach ($questions as $idx => $q): ?>
                        <?php
                        $display_num = $idx + 1;
                        $qid = (int) $q['question_id'];
                        $options = fimi_extract_question_options($q);
                        $option_count = count($options);
                        $format_label = $option_count === 2 ? '2 options (Choice / True-False)' : $option_count . ' options';
                        ?>
                        <fieldset id="qcard-<?php echo $qid; ?>" class="question-card" data-qid="<?php echo $qid; ?>" data-qnum="<?php echo $display_num; ?>" data-question-number="<?php echo $display_num; ?>">
                            <input type="hidden" name="question_ids[]" value="<?php echo $qid; ?>">
                            <div class="question-card-head">
                                <span class="question-number">Question <?php echo $display_num; ?> of <?php echo $total_q; ?></span>
                                <span class="curriculum-track-id"><?php echo e($format_label); ?></span>
                            </div>
                            <legend class="question-prompt"><?php echo e($q['question_text']); ?></legend>

                            <div class="option-grid" data-option-count="<?php echo $option_count; ?>">
                                <?php foreach ($options as $letter => $opt_text): ?>
                                    <label class="option-tile">
                                        <input type="radio" name="answers[<?php echo $qid; ?>]" value="<?php echo e($letter); ?>">
                                        <span class="option-key" aria-hidden="true"><?php echo e($letter); ?></span>
                                        <span class="option-text"><?php echo e($opt_text); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>

                    <div class="quiz-submit-bar">
                        <span class="text-muted font-semibold" style="font-size:0.86rem;">Your answers stay here until you submit. Passing mark is 50%.</span>
                        <div class="m3e-btn-group">
                            <button type="button" id="clearQuizBtn" class="btn btn-tonal">Clear Selection</button>
                            <button type="submit" class="btn btn-success btn-lg">Submit Quiz Attempt</button>
                        </div>
                    </div>
                </form>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <circle cx="12" cy="12" r="9" />
                            <line x1="12" y1="8" x2="12" y2="12" />
                            <line x1="12" y1="16" x2="12.01" y2="16" />
                        </svg>
                    </div>
                    <h3>No active questions available</h3>
                    <p>Your teacher hasn&rsquo;t published any quiz questions for this subject track yet. Review the study notes in the meantime!</p>
                    <a href="view_notes.php?subject_id=<?php echo (int) $selected_subject_id; ?>" class="btn btn-primary btn-pill">Browse Revision Notes</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>