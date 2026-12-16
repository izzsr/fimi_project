<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';

fimi_require_auth('Student');

$page_title  = 'Instant Assessment Feedback | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'quizzes';

$student_id = fimi_current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_csrf = $_POST['csrf_token'] ?? '';
    $subject_id     = (int) ($_POST['subject_id'] ?? 0);
    $raw_answers    = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : [];
    $raw_qids       = isset($_POST['question_ids']) && is_array($_POST['question_ids']) ? $_POST['question_ids'] : [];

    if (!fimi_verify_csrf($submitted_csrf) || $subject_id <= 0 || !($pdo instanceof PDO)) {
        header('Location: take_quiz.php?error=invalid_submission');
        exit;
    }

    try {
        // Verify active subject exists
        $subj_stmt = $pdo->prepare('SELECT subject_id, subject_name FROM subject WHERE subject_id = :sid AND is_active = 1 LIMIT 1');
        $subj_stmt->execute([':sid' => $subject_id]);
        $subject = $subj_stmt->fetch(PDO::FETCH_ASSOC);

        if (!$subject) {
            header('Location: take_quiz.php?error=invalid_submission');
            exit;
        }

        // Fetch exact active questions evaluated on the student's quiz sheet
        $clean_qids = array_values(array_unique(array_filter(array_map('intval', $raw_qids), static fn(int $id): bool => $id > 0)));

        if (!empty($clean_qids)) {
            $placeholders = implode(',', array_fill(0, count($clean_qids), '?'));
            $q_sql        = "SELECT question_id, question_text, correct_option, explanation
                             FROM quiz_question
                             WHERE subject_id = ? AND is_active = 1 AND question_id IN ({$placeholders})
                             ORDER BY question_id ASC";
            $q_stmt       = $pdo->prepare($q_sql);
            $q_stmt->execute(array_merge([$subject_id], $clean_qids));
        } else {
            $q_stmt = $pdo->prepare(
                'SELECT question_id, question_text, correct_option, explanation
                 FROM quiz_question
                 WHERE subject_id = :sid AND is_active = 1
                 ORDER BY question_id ASC'
            );
            $q_stmt->execute([':sid' => $subject_id]);
        }

        $questions = $q_stmt->fetchAll(PDO::FETCH_ASSOC);
        $total_q   = count($questions);

        if ($total_q === 0) {
            header('Location: take_quiz.php?subject_id=' . $subject_id . '&error=invalid_submission');
            exit;
        }

        // Deterministic Server-Side Scoring (BR-05)
        $correct_count = 0;
        $results       = [];

        foreach ($questions as $idx => $item) {
            $qid         = (int) $item['question_id'];
            $student_ans = strtoupper(trim((string) ($raw_answers[$qid] ?? '')));
            if (!in_array($student_ans, ['A', 'B', 'C', 'D'], true)) {
                $student_ans = 'None';
            }

            $is_correct = ($student_ans === $item['correct_option']);
            if ($is_correct) {
                $correct_count++;
            }

            $results[] = [
                'display_num'    => $idx + 1,
                'question_text'  => $item['question_text'],
                'student_answer' => $student_ans,
                'correct_option' => $item['correct_option'],
                'is_correct'     => $is_correct,
                'explanation'    => $item['explanation'],
            ];
        }

        $score_percentage = round(($correct_count / $total_q) * 100, 2);

        // Atomic insert into immutable quiz_attempt log + audit_log (BR-06)
        $pdo->beginTransaction();

        $ins_stmt = $pdo->prepare(
            'INSERT INTO quiz_attempt (user_id, subject_id, total_question, correct_count, score_percentage)
             VALUES (:uid, :sid, :tq, :cc, :pct)'
        );
        $ins_stmt->execute([
            ':uid' => $student_id,
            ':sid' => $subject_id,
            ':tq'  => $total_q,
            ':cc'  => $correct_count,
            ':pct' => $score_percentage,
        ]);

        $attempt_id   = (int) $pdo->lastInsertId();
        $attempt_code = fimi_format_code('AT', $attempt_id);

        fimi_audit_log($pdo, $student_id, 'QUIZ_SUBMIT', 'quiz_attempt:' . $attempt_code);

        $pdo->commit();

        // Store scored breakdown in session and PRG-redirect to prevent duplicate resubmission
        $_SESSION['last_quiz_result'] = [
            'attempt_id'       => $attempt_id,
            'attempt_code'     => $attempt_code,
            'subject_id'       => $subject_id,
            'subject_name'     => $subject['subject_name'],
            'total_question'   => $total_q,
            'correct_count'    => $correct_count,
            'score_percentage' => $score_percentage,
            'results'          => $results,
        ];

        header('Location: quiz_process.php?attempt=' . $attempt_id);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[FiMi Quiz Process Error] ' . $e->getMessage());
        header('Location: take_quiz.php?subject_id=' . $subject_id . '&error=invalid_submission');
        exit;
    }
}

// GET request: only render a freshly scored session attempt; otherwise return to take_quiz.php
$attempt_data = $_SESSION['last_quiz_result'] ?? null;
if (!$attempt_data || !is_array($attempt_data)) {
    header('Location: take_quiz.php');
    exit;
}

$score_percentage = (float) $attempt_data['score_percentage'];
$pass_status      = ($score_percentage >= 75.0)
    ? 'EXCELLENT PASS'
    : (($score_percentage >= 50.0) ? 'PASS' : 'NEEDS REVISION');

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Practise &middot; Understand &middot; Improve &middot; <?php echo htmlspecialchars($attempt_data['attempt_code'], ENT_QUOTES, 'UTF-8'); ?></span>
            <h1>Interactive Assessment Arena - <?php echo htmlspecialchars($attempt_data['subject_name'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Completed <?php echo (int) $attempt_data['total_question']; ?>-question attempt &middot; Itemized scoring and teacher rationales shown below.</p>
        </section>

        <section class="feedback-layout">
            <div class="quiz-col-head">
                <h2>Instant assessment feedback</h2>
                <span class="badge-pill badge-pill--success badge-pill--uppercase">Saved &amp; Submitted</span>
            </div>

            <!-- Score Summary Banner -->
            <article class="feedback-summary-card <?php echo $score_percentage >= 50.0 ? 'feedback-summary-card--pass' : 'feedback-summary-card--fail'; ?>">
                <div class="feedback-summary-title">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="9 12 11 14 15 10"></polyline>
                    </svg>
                    <span>Attempt Completed! (<?php echo htmlspecialchars($attempt_data['attempt_code'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                </div>
                <div class="feedback-summary-label">Your Result:</div>
                <div class="feedback-score-row">
                    <span class="feedback-score-big"><?php echo htmlspecialchars(number_format($score_percentage, 2), ENT_QUOTES, 'UTF-8'); ?>%</span>
                    <span>(<?php echo (int) $attempt_data['correct_count']; ?> / <?php echo (int) $attempt_data['total_question']; ?> Correct)</span>
                </div>
                <div class="feedback-status-line">
                    Status: <?php echo htmlspecialchars($pass_status, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </article>

            <!-- Itemized Question Rationales -->
            <div class="rationale-grid">
                <?php foreach ($attempt_data['results'] as $res): ?>
                    <article class="rationale-card">
                        <div class="rationale-card-head">
                            <strong>Q<?php echo (int) $res['display_num']; ?> Result</strong>
                            <?php if ($res['is_correct']): ?>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Correct">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <polyline points="9 12 11 14 15 10"></polyline>
                                </svg>
                            <?php else: ?>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Incorrect">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <line x1="15" y1="9" x2="9" y2="15"></line>
                                    <line x1="9" y1="9" x2="15" y2="15"></line>
                                </svg>
                            <?php endif; ?>
                        </div>

                        <p style="font-size: 0.875rem; color: var(--text-main); margin-bottom: 0.45rem;">
                            <?php echo htmlspecialchars($res['question_text'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>

                        <p class="rationale-verdict <?php echo $res['is_correct'] ? 'text-success' : 'text-danger'; ?>">
                            <?php if ($res['is_correct']): ?>
                                [ CORRECT ] - Your Answer: (<?php echo htmlspecialchars($res['student_answer'], ENT_QUOTES, 'UTF-8'); ?>)
                            <?php else: ?>
                                [ INCORRECT ] - Your Answer: (<?php echo htmlspecialchars($res['student_answer'], ENT_QUOTES, 'UTF-8'); ?>) &middot; Correct Key: (<?php echo htmlspecialchars($res['correct_option'], ENT_QUOTES, 'UTF-8'); ?>)
                            <?php endif; ?>
                        </p>

                        <div class="teacher-explanation-box">
                            <span class="note-preview-label">Teacher Explanation</span>
                            <p><?php echo htmlspecialchars($res['explanation'], ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Post-Submission Actions -->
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