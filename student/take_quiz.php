<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$page_title  = 'Interactive Assessment Arena | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'quizzes';

$csrf_token          = fimi_csrf_token();
$selected_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$error_banner        = (isset($_GET['error']) && $_GET['error'] === 'invalid_submission')
    ? 'Please select valid answers and submit the quiz form directly.'
    : '';

$subjects         = [];
$active_subject   = null;
$questions        = [];
$subject_attempts = 0;

if ($pdo instanceof PDO) {
    try {
        $subj_stmt = $pdo->query(
            'SELECT subject_id, subject_name, curriculum_level
             FROM subject
             WHERE is_active = 1
             ORDER BY subject_id ASC'
        );
        $subjects = $subj_stmt ? $subj_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        if (!empty($subjects)) {
            foreach ($subjects as $sub) {
                if ((int) $sub['subject_id'] === $selected_subject_id) {
                    $active_subject = $sub;
                    break;
                }
            }
            if (!$active_subject) {
                $active_subject      = $subjects[0];
                $selected_subject_id = (int) $active_subject['subject_id'];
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
                'SELECT COUNT(*) FROM quiz_attempt WHERE user_id = :uid AND subject_id = :sid'
            );
            $att_stmt->execute([
                ':uid' => fimi_current_user_id(),
                ':sid' => $selected_subject_id,
            ]);
            $subject_attempts = (int) $att_stmt->fetchColumn();
        }
    } catch (Throwable $e) {
        error_log('[FiMi Take Quiz Error] ' . $e->getMessage());
        $error_banner = 'Unable to load quiz questions right now. Please try again.';
    }
} else {
    $error_banner = 'Database connection is unavailable.';
}

$total_q = count($questions);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Practise &middot; Understand &middot; Improve</span>
            <h1>
                Interactive Assessment Arena
                <?php if ($active_subject): ?>
                    - <?php echo htmlspecialchars($active_subject['subject_name'], ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </h1>
            <p>Select one option for every question below, then submit to receive instant server-scored feedback and teacher rationales.</p>
        </section>

        <?php if ($error_banner !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo htmlspecialchars($error_banner, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="quiz-workspace-grid">
            <!-- Left Column: Active Quiz Sheet -->
            <section aria-label="Quiz questions">
                <div class="quiz-col-head">
                    <h2>Active Assessment</h2>
                    <span class="badge-pill badge-pill--uppercase">
                        <?php echo $total_q > 0 ? 'Active &middot; ' . $total_q . ' Questions' : 'No Questions Yet'; ?>
                    </span>
                </div>
                <p class="quiz-col-sub">
                    <?php if ($active_subject): ?>
                        <?php echo htmlspecialchars($active_subject['curriculum_level'], ENT_QUOTES, 'UTF-8'); ?> &middot;
                        Showing <?php echo $total_q; ?> active question(s)
                    <?php endif; ?>
                </p>

                <!-- Unanswered Question JS Alert Banner -->
                <div id="quizValidationAlert" class="alert alert-danger is-hidden" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span id="quizValidationText">Please answer all questions before submitting your quiz attempt.</span>
                </div>

                <?php if ($total_q > 0): ?>
                    <form id="quizForm" action="quiz_process.php" method="POST" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo (int) $selected_subject_id; ?>">

                        <?php foreach ($questions as $idx => $q): ?>
                            <?php
                            $display_num = $idx + 1;
                            $qid         = (int) $q['question_id'];
                            $options     = [
                                'A' => $q['option_a'],
                                'B' => $q['option_b'],
                                'C' => $q['option_c'],
                                'D' => $q['option_d'],
                            ];
                            ?>
                            <article class="quiz-question-card" data-question-number="<?php echo $display_num; ?>">
                                <input type="hidden" name="question_ids[]" value="<?php echo $qid; ?>">
                                <span class="quiz-q-label">Question <?php echo $display_num; ?> of <?php echo $total_q; ?></span>
                                <h3><?php echo htmlspecialchars($q['question_text'], ENT_QUOTES, 'UTF-8'); ?></h3>

                                <div class="quiz-options-list">
                                    <?php foreach ($options as $letter => $opt_text): ?>
                                        <label class="quiz-option">
                                            <input
                                                type="radio"
                                                name="answers[<?php echo $qid; ?>]"
                                                value="<?php echo htmlspecialchars($letter, ENT_QUOTES, 'UTF-8'); ?>">
                                            <span class="quiz-option-box">
                                                <span class="quiz-radio-dot" aria-hidden="true"></span>
                                                <span><?php echo htmlspecialchars($letter . ') ' . $opt_text, ENT_QUOTES, 'UTF-8'); ?></span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>

                        <div class="quiz-actions-row">
                            <button type="button" id="clearQuizBtn" class="btn btn-outline">Clear Selection</button>
                            <button type="submit" class="btn btn-success btn-lg">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12"></polyline>
                                </svg>
                                <span>Submit Quiz Attempt</span>
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-warning" role="status">
                        <span>No active multiple-choice questions are currently available for this subject. Please select another subject or review revision notes first.</span>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Right Column: Dynamic Subject Switcher & Assessment Guide -->
            <aside aria-label="Assessment guide">
                <div class="quiz-col-head">
                    <h2>Assessment Guide</h2>
                    <span class="badge-pill badge-pill--success">Live DB Pool</span>
                </div>
                <p class="quiz-col-sub">Completed attempts in this subject: <strong><?php echo $subject_attempts; ?></strong></p>

                <div class="feedback-guide-card">
                    <h3>How Scoring Works</h3>
                    <ul class="guide-list">
                        <li>All <?php echo $total_q; ?> multiple-choice question(s) must be answered before submission.</li>
                        <li>Scores are computed deterministically on the server (<code>(Correct / Total) &times; 100</code>).</li>
                        <li>Each completed attempt is permanently recorded to your revision progress log.</li>
                    </ul>

                    <?php if (!empty($subjects)): ?>
                        <div class="guide-track-switch">
                            <span class="form-label">Switch Subject Track</span>
                            <div class="demo-btn-grid">
                                <?php foreach ($subjects as $sub): ?>
                                    <?php $is_cur = ((int) $sub['subject_id'] === $selected_subject_id); ?>
                                    <a
                                        href="take_quiz.php?subject_id=<?php echo (int) $sub['subject_id']; ?>"
                                        class="btn <?php echo $is_cur ? 'btn-primary' : 'btn-outline'; ?>">
                                        <?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <a href="view_notes.php?subject_id=<?php echo (int) $selected_subject_id; ?>" class="btn btn-outline btn-block" style="margin-top: 1rem;">
                        Review Revision Notes First &rarr;
                    </a>
                </div>
            </aside>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>