<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Student');

$page_title  = 'Instant Assessment Feedback | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'quizzes';

$subject_name = trim($_POST['subject_name'] ?? 'Year 9 Business');

// Static answer key & teacher rationales matching Figma UI-04 & UI-06
$question_bank = [
    1 => [
        'question_text'  => 'Which of the following is considered a primary method of market research?',
        'correct_option' => 'B',
        'explanation'    => 'Rationale: Questionnaires collect direct, primary first-hand data.',
    ],
    2 => [
        'question_text'  => 'What defines opportunity cost in business decision-making?',
        'correct_option' => 'A',
        'explanation'    => 'Rationale: Opportunity cost measures the lost value of the chosen alternative.',
    ],
    3 => [
        'question_text'  => 'Explain the role of enterprise in business factor inputs.',
        'correct_option' => 'C',
        'explanation'    => 'Rationale: Enterprise represents the entrepreneur combining land, labor, and capital to organize a business and take risks.',
    ],
    4 => [
        'question_text'  => 'Which activity belongs to the tertiary sector of commerce?',
        'correct_option' => 'C',
        'explanation'    => 'Rationale: Tertiary sector activities provide commercial services such as banking, insurance, and retail distribution.',
    ],
    5 => [
        'question_text'  => 'Why do businesses conduct secondary market research before launching a product?',
        'correct_option' => 'A',
        'explanation'    => 'Rationale: Secondary research uses existing published sources, saving both time and cost during initial planning.',
    ],
];

// Use posted answers if submitted; otherwise render Figma's 4/5 (80%) demo state
$submitted_answers = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['answers']) && is_array($_POST['answers']))
    ? $_POST['answers']
    : [1 => 'B', 2 => 'A', 3 => 'C', 4 => 'C', 5 => 'D'];

$total_question = count($question_bank);
$correct_count  = 0;
$results        = [];

foreach ($question_bank as $q_num => $item) {
    $student_ans = strtoupper(trim((string) ($submitted_answers[$q_num] ?? '')));
    $is_correct  = ($student_ans === $item['correct_option']);
    if ($is_correct) {
        $correct_count++;
    }
    $results[$q_num] = [
        'question_text'  => $item['question_text'],
        'student_answer' => $student_ans !== '' ? $student_ans : 'None',
        'correct_option' => $item['correct_option'],
        'is_correct'     => $is_correct,
        'explanation'    => $item['explanation'],
    ];
}

// Deterministic server-side scoring formula (BR-05)
$score_percentage = $total_question > 0 ? round(($correct_count / $total_question) * 100, 2) : 0.00;
$pass_status      = ($score_percentage >= 75)
    ? 'EXCELLENT PASS'
    : (($score_percentage >= 50) ? 'PASS' : 'NEEDS REVISION');

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Practise &middot; Understand &middot; Improve</span>
            <h1>Interactive Assessment Arena - <?php echo htmlspecialchars($subject_name, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Completed <?php echo $total_question; ?>-question attempt &middot; Itemized scoring and teacher rationales shown below.</p>
        </section>

        <section class="feedback-layout">
            <div class="quiz-col-head">
                <h2>Instant assessment feedback</h2>
                <span class="badge-pill badge-pill--success badge-pill--uppercase">Submitted</span>
            </div>

            <!-- Score Summary Banner -->
            <article class="feedback-summary-card <?php echo $score_percentage >= 50 ? 'feedback-summary-card--pass' : 'feedback-summary-card--fail'; ?>">
                <div class="feedback-summary-title">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="9 12 11 14 15 10"></polyline>
                    </svg>
                    <span>Attempt Completed!</span>
                </div>
                <div class="feedback-summary-label">Your Result:</div>
                <div class="feedback-score-row">
                    <span class="feedback-score-big"><?php echo htmlspecialchars(number_format($score_percentage, 0), ENT_QUOTES, 'UTF-8'); ?>%</span>
                    <span>(<?php echo (int) $correct_count; ?> / <?php echo (int) $total_question; ?> Correct)</span>
                </div>
                <div class="feedback-status-line">
                    Status: <?php echo htmlspecialchars($pass_status, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </article>

            <!-- Itemized Question Rationales -->
            <div class="rationale-grid">
                <?php foreach ($results as $q_num => $res): ?>
                    <article class="rationale-card">
                        <div class="rationale-card-head">
                            <strong>Q<?php echo (int) $q_num; ?> Result</strong>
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
                <a href="take_quiz.php" class="btn btn-outline btn-lg btn-block">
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