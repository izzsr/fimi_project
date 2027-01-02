<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

/** @var PDO|null $pdo */
$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);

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
    header('Location: take_quiz.php?notice=result_expired');
    exit;
}

$score_percentage = (float) $attempt_data['score_percentage'];
$is_pass = $score_percentage >= 50.0;
$status_meta = fimi_status_meta($score_percentage, false);
$grade_letter = fimi_grade($score_percentage);

$hero_heading = match (true) {
    $score_percentage >= 100.0 => 'Perfect Score! Outstanding Work!',
    $score_percentage >= 85.0 => 'Excellent Mastery!',
    $score_percentage >= 75.0 => 'Strong Pass — Keep It Up!',
    $score_percentage >= 50.0 => 'Good Pass — Push Even Higher!',
    default => 'Needs Revision — Review Below',
};

$correct_items = (int) $attempt_data['correct_count'];
$total_items = (int) $attempt_data['total_question'];
$wrong_items = max(0, $total_items - $correct_items);

$ring_circ = 326.73; // 2 * pi * 52
$ring_offset = round($ring_circ * (1 - max(0, min(100, $score_percentage)) / 100), 2);
$ring_tone = $is_pass ? 'm3e-ring-fill--success' : 'm3e-ring-fill--danger';

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <div class="quiz-arena">
            <section class="result-hero <?php echo $is_pass ? 'result-hero--pass' : 'result-hero--fail'; ?>">
                <div class="hero-deco-shape hero-deco-shape--a" aria-hidden="true"></div>
                <div style="position:relative; z-index:1;">
                    <span class="badge-pill <?php echo $is_pass ? 'badge-pill--success' : 'badge-pill--danger'; ?> badge-pill--uppercase">
                        Saved &amp; Submitted &middot; <?php echo e($attempt_data['attempt_code']); ?>
                    </span>
                    <h1><?php echo e($hero_heading); ?></h1>
                    <p>
                        <strong><?php echo e($attempt_data['subject_name']); ?></strong> &middot;
                        <?php echo $correct_items; ?> / <?php echo $total_items; ?> correct &middot;
                        Status: <strong><?php echo e($status_meta['label']); ?></strong>
                    </p>
                </div>
                <div class="result-score-badge" style="position:relative; z-index:1;">
                    <div class="m3e-ring-wrap m3e-ring-wrap--lg" role="img" aria-label="Score <?php echo e(number_format($score_percentage, 1)); ?> percent, Grade <?php echo e($grade_letter); ?>">
                        <svg class="m3e-ring-svg" viewBox="0 0 132 132" aria-hidden="true">
                            <circle class="m3e-ring-track" cx="66" cy="66" r="52" />
                            <circle class="m3e-ring-fill <?php echo $ring_tone; ?>" cx="66" cy="66" r="52"
                                stroke-dasharray="<?php echo $ring_circ; ?>"
                                stroke-dashoffset="<?php echo $ring_circ; ?>"
                                data-target-offset="<?php echo $ring_offset; ?>" />
                        </svg>
                        <div class="m3e-ring-center" aria-hidden="true">
                            <span class="m3e-ring-value"><?php echo e(number_format($score_percentage, 0)); ?>%</span>
                            <span class="m3e-ring-sub">Grade <?php echo e($grade_letter); ?></span>
                        </div>
                    </div>
                </div>
            </section>

            <div class="section-header-row quiz-review-toolbar" style="margin-bottom:1rem;">
                <div>
                    <h2>Itemized Results &amp; Teacher Rationales</h2>
                    <span class="form-hint">Tip: Use Print Review to save this question-by-question feedback before starting another quiz.</span>
                </div>
                <button type="button" class="btn btn-outline btn-pill js-print-review">Print Review</button>
            </div>

            <!-- Interactive Filter Chips (All / Wrong Only / Correct Only) -->
            <div class="quiz-review-filters" role="group" aria-label="Filter quiz review cards">
                <button type="button" class="subject-chip is-active js-review-filter" data-filter="all" aria-pressed="true">
                    All Questions (<?php echo $total_items; ?>)
                </button>
                <button type="button" class="subject-chip js-review-filter" data-filter="wrong" aria-pressed="false">
                    Incorrect (<?php echo $wrong_items; ?>)
                </button>
                <button type="button" class="subject-chip js-review-filter" data-filter="correct" aria-pressed="false">
                    Correct (<?php echo $correct_items; ?>)
                </button>
            </div>

            <div id="reviewFilterEmpty" class="empty-state is-hidden" style="margin-bottom:1rem;">
                <p>No questions in this filter category.</p>
            </div>

            <?php foreach ($attempt_data['results'] as $res): ?>
                <article class="review-card <?php echo $res['is_correct'] ? 'review-card--correct' : 'review-card--wrong'; ?>"
                    data-result="<?php echo $res['is_correct'] ? 'correct' : 'wrong'; ?>">
                    <div class="question-card-head">
                        <span class="question-number">Q<?php echo (int) $res['display_num']; ?> Result</span>
                        <span class="badge-pill <?php echo $res['is_correct'] ? 'badge-pill--success' : 'badge-pill--danger'; ?>">
                            <?php echo $res['is_correct'] ? 'Correct' : 'Incorrect'; ?>
                        </span>
                    </div>
                    <h3 style="font-size:1.03rem; margin-bottom:0.35rem;"><?php echo e($res['question_text']); ?></h3>

                    <div class="review-answer-grid">
                        <div class="review-answer-box <?php echo $res['is_correct'] ? 'review-answer-box--correct' : 'review-answer-box--wrong'; ?>">
                            <strong>Your Answer</strong>
                            Option (<?php echo e($res['student_answer']); ?>)<?php if (!empty($res['student_answer_text'])): ?> &mdash; <?php echo e($res['student_answer_text']); ?><?php endif; ?>
                        </div>
                        <?php if (!$res['is_correct']): ?>
                            <div class="review-answer-box review-answer-box--correct">
                                <strong>Correct Key</strong>
                                Option (<?php echo e($res['correct_option']); ?>)<?php if (!empty($res['correct_option_text'])): ?> &mdash; <?php echo e($res['correct_option_text']); ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="review-explanation">
                        <strong>Teacher Explanation:</strong> <?php echo e($res['explanation']); ?>
                    </div>
                </article>
            <?php endforeach; ?>

            <div class="quiz-submit-bar">
                <div class="m3e-btn-group m3e-btn-group--wrap">
                    <a href="view_notes.php?subject_id=<?php echo (int) $attempt_data['subject_id']; ?>" class="btn btn-tonal btn-lg">Review Notes</a>
                    <a href="take_quiz.php?subject_id=<?php echo (int) $attempt_data['subject_id']; ?>" class="btn btn-outline btn-lg">Retake Quiz</a>
                </div>
                <div class="m3e-btn-group m3e-btn-group--wrap">
                    <a href="generate_pdf.php?subject_id=<?php echo (int) $attempt_data['subject_id']; ?>" class="btn btn-outline btn-lg" data-loader-label="Generating PDF dossier…">Export PDF</a>
                    <a href="progress_history.php" class="btn btn-primary btn-lg">Progress History &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>