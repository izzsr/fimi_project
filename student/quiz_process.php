<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$page_title = 'Instant Assessment Feedback | FiMi (FitMind)';
$page_layout = 'student';
$active_nav = 'quizzes';

$student_id = fimi_current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject_id = (int) ($_POST['subject_id'] ?? 0);
    $raw_answers = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : [];
    $raw_qids = isset($_POST['question_ids']) && is_array($_POST['question_ids']) ? $_POST['question_ids'] : [];

    if (!fimi_verify_csrf($_POST['csrf_token'] ?? null) || $subject_id <= 0 || !($pdo instanceof PDO)) {
        header('Location: take_quiz.php?error=invalid_submission');
        exit;
    }

    try {
        $result = fimi_grade_and_record_attempt($pdo, $student_id, $subject_id, $raw_qids, $raw_answers);
        $_SESSION['last_quiz_result'] = $result;
        header('Location: quiz_process.php?attempt=' . (int) $result['attempt_id']);
        exit;
    } catch (InvalidArgumentException $e) {
        $code = in_array($e->getMessage(), ['incomplete_quiz', 'tampered_submission'], true)
            ? $e->getMessage()
            : 'invalid_submission';
        header('Location: take_quiz.php?subject_id=' . $subject_id . '&error=' . urlencode($code));
        exit;
    } catch (Throwable $e) {
        error_log('[FiMi Quiz Process Error] ' . $e->getMessage());
        header('Location: take_quiz.php?subject_id=' . $subject_id . '&error=invalid_submission');
        exit;
    }
}

$attempt_data = $_SESSION['last_quiz_result'] ?? null;
$requested_attempt_id = (int) ($_GET['attempt'] ?? 0);

if (
    !$attempt_data
    || !is_array($attempt_data)
    || (int) ($attempt_data['user_id'] ?? 0) !== $student_id
    || ($requested_attempt_id > 0 && $requested_attempt_id !== (int) ($attempt_data['attempt_id'] ?? 0))
) {
    header('Location: take_quiz.php');
    exit;
}

$score_percentage = (float) $attempt_data['score_percentage'];
$is_pass = $score_percentage >= 50.0;
$status_meta = fimi_status_meta($score_percentage, false);
$grade_letter = fimi_grade($score_percentage);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Practise &middot; Understand &middot; Improve &middot; <?php echo e($attempt_data['attempt_code']); ?></span>
            <h1>Interactive Assessment Arena - <?php echo e($attempt_data['subject_name']); ?></h1>
            <p>Completed <?php echo (int) $attempt_data['total_question']; ?>-question attempt &middot; Itemized scoring and teacher rationales shown below.</p>
        </section>

        <section class="feedback-layout">
            <div class="quiz-col-head">
                <h2>Instant assessment feedback</h2>
                <span class="badge-pill badge-pill--success badge-pill--uppercase">Saved &amp; Submitted</span>
            </div>

            <article class="feedback-summary-card <?php echo $is_pass ? 'feedback-summary-card--pass' : 'feedback-summary-card--fail'; ?>">
                <div class="feedback-summary-title">
                    <?php if ($is_pass): ?>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="9 12 11 14 15 10"></polyline>
                        </svg>
                        <span>Attempt Completed! (<?php echo e($attempt_data['attempt_code']); ?>)</span>
                    <?php else: ?>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="8" x2="12" y2="12"></line>
                            <line x1="12" y1="16" x2="12.01" y2="16"></line>
                        </svg>
                        <span>Needs Revision &middot; Review Below (<?php echo e($attempt_data['attempt_code']); ?>)</span>
                    <?php endif; ?>
                </div>
                <div class="feedback-summary-label">Your Result:</div>
                <div class="feedback-score-row">
                    <span class="feedback-score-big"><?php echo e(number_format($score_percentage, 2)); ?>%</span>
                    <span>(<?php echo (int) $attempt_data['correct_count']; ?> / <?php echo (int) $attempt_data['total_question']; ?> Correct &middot; Grade <?php echo e($grade_letter); ?>)</span>
                </div>
                <div class="feedback-status-line">
                    Status: <?php echo e($status_meta['label']); ?>
                </div>
                <div class="score-meter" aria-hidden="true">
                    <div class="score-meter-fill" style="width: <?php echo max(0, min(100, (int) round($score_percentage))); ?>%;"></div>
                </div>
            </article>

            <div class="rationale-grid">
                <?php foreach ($attempt_data['results'] as $res): ?>
                    <article class="rationale-card <?php echo $res['is_correct'] ? 'rationale-card--correct' : 'rationale-card--incorrect'; ?>">
                        <div class="rationale-card-head">
                            <strong>Q<?php echo (int) $res['display_num']; ?> Result</strong>
                            <?php if ($res['is_correct']): ?>
                                <span class="badge-pill badge-pill--success">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                    Correct
                                </span>
                            <?php else: ?>
                                <span class="badge-pill badge-pill--danger">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <line x1="18" y1="6" x2="6" y2="18"></line>
                                        <line x1="6" y1="6" x2="18" y2="18"></line>
                                    </svg>
                                    Incorrect
                                </span>
                            <?php endif; ?>
                        </div>

                        <p class="rationale-question-text">
                            <?php echo e($res['question_text']); ?>
                        </p>

                        <p class="rationale-verdict <?php echo $res['is_correct'] ? 'text-success' : 'text-danger'; ?>">
                            <?php if ($res['is_correct']): ?>
                                [ CORRECT ] - Your Answer: (<?php echo e($res['student_answer']); ?>)
                            <?php else: ?>
                                [ INCORRECT ] - Your Answer: (<?php echo e($res['student_answer']); ?>) &middot; Correct Key: (<?php echo e($res['correct_option']); ?>)
                            <?php endif; ?>
                        </p>

                        <div class="teacher-explanation-box">
                            <span class="note-preview-label">Teacher Explanation</span>
                            <p><?php echo e($res['explanation']); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="feedback-cta-stack">
                <a href="take_quiz.php?subject_id=<?php echo (int) $attempt_data['subject_id']; ?>" class="btn btn-outline btn-lg btn-block">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="1 4 1 10 7 10"></polyline>
                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                    </svg>
                    <span>Retake Quiz for Iterative Mastery</span>
                </a>
                <a href="progress_history.php" class="btn btn-primary btn-lg btn-block">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    <span>View Personal Progress History</span>
                </a>
            </div>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>