<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Student');

$page_title  = 'Interactive Assessment Arena | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'quizzes';

$selected_subject = $_GET['subject'] ?? 'Year 9 Business';

// Static 5-question sample assessment aligned with Figma UI-04 & UI-06
$questions = [
    1 => [
        'question_text' => 'Which of the following is considered a primary method of market research?',
        'options'       => [
            'A' => 'Analyzing competitor trade journals',
            'B' => 'Distributing customer questionnaires directly to shoppers',
            'C' => 'Reviewing governmental census population statistics',
            'D' => 'Reading historical sales revenue archives',
        ],
    ],
    2 => [
        'question_text' => 'What defines opportunity cost in business decision-making?',
        'options'       => [
            'A' => 'The benefit foregone of the next best alternative',
            'B' => 'The total financial capital required to initiate operations',
            'C' => 'The fixed overhead cost of leasing factory premises',
            'D' => 'The gross profit earned after deducting variable expenses',
        ],
    ],
    3 => [
        'question_text' => 'Explain the role of enterprise in business factor inputs.',
        'options'       => [
            'A' => 'Land and physical real estate',
            'B' => 'Human labor and physical tasks',
            'C' => 'Risk-taking and business organization',
            'D' => 'Financial capital borrowed from bank',
        ],
    ],
    4 => [
        'question_text' => 'Which activity belongs to the tertiary sector of commerce?',
        'options'       => [
            'A' => 'Harvesting timber from managed forests',
            'B' => 'Assembling smartphones in a factory',
            'C' => 'Providing commercial banking and retail distribution services',
            'D' => 'Extracting crude petroleum offshore',
        ],
    ],
    5 => [
        'question_text' => 'Why do businesses conduct secondary market research before launching a product?',
        'options'       => [
            'A' => 'It uses existing published data that is quicker and cheaper to gather',
            'B' => 'It guarantees 100% customer purchase commitment',
            'C' => 'It replaces the need for all financial accounting records',
            'D' => 'It eliminates competition within the domestic retail market',
        ],
    ],
];

$total_q = count($questions);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Practise &middot; Understand &middot; Improve</span>
            <h1>Interactive Assessment Arena - <?php echo htmlspecialchars($selected_subject, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p>Select one option for every question below, then submit to receive instant server-scored feedback and teacher rationales.</p>
        </section>

        <div class="quiz-workspace-grid">
            <!-- Left Column: Active Quiz Sheet -->
            <section aria-label="Quiz questions">
                <div class="quiz-col-head">
                    <h2>Quiz preview</h2>
                    <span class="badge-pill badge-pill--uppercase">Active &middot; Before Submission</span>
                </div>
                <p class="quiz-col-sub">Showing all <?php echo $total_q; ?> questions in this assessment.</p>

                <!-- Unanswered Question JS Alert Banner -->
                <div id="quizValidationAlert" class="alert alert-danger is-hidden" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span id="quizValidationText">Please answer all questions before submitting your quiz attempt.</span>
                </div>

                <form id="quizForm" action="quiz_process.php" method="POST" novalidate>
                    <input type="hidden" name="subject_name" value="<?php echo htmlspecialchars($selected_subject, ENT_QUOTES, 'UTF-8'); ?>">

                    <?php foreach ($questions as $num => $q): ?>
                        <article class="quiz-question-card" data-question-number="<?php echo (int) $num; ?>">
                            <span class="quiz-q-label">Question <?php echo (int) $num; ?> of <?php echo $total_q; ?></span>
                            <h3><?php echo htmlspecialchars($q['question_text'], ENT_QUOTES, 'UTF-8'); ?></h3>

                            <div class="quiz-options-list">
                                <?php foreach ($q['options'] as $letter => $opt_text): ?>
                                    <label class="quiz-option">
                                        <input
                                            type="radio"
                                            name="answers[<?php echo (int) $num; ?>]"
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
            </section>

            <!-- Right Column: Assessment Guide & Quick Track Switcher -->
            <aside aria-label="Assessment guide">
                <div class="quiz-col-head">
                    <h2>Assessment Guide</h2>
                    <span class="badge-pill badge-pill--success">Ready</span>
                </div>
                <p class="quiz-col-sub">Attempt rules &amp; automated scoring preview</p>

                <div class="feedback-guide-card">
                    <h3>How Scoring Works</h3>
                    <ul class="guide-list">
                        <li>All <?php echo $total_q; ?> multiple-choice questions must be answered before submission.</li>
                        <li>Scores are computed deterministically on the server (<code>(Correct / Total) &times; 100</code>).</li>
                        <li>Itemized teacher rationales appear immediately after submitting.</li>
                    </ul>

                    <div class="guide-track-switch">
                        <span class="form-label">Switch Subject Track</span>
                        <div class="demo-btn-grid">
                            <a href="take_quiz.php?subject=Year+9+Business" class="btn btn-outline">Business Year 9</a>
                            <a href="take_quiz.php?subject=Year+9+Commerce" class="btn btn-outline">Commerce Year 9</a>
                        </div>
                    </div>

                    <a href="quiz_process.php" class="btn btn-primary btn-block" style="margin-top: 1rem;">
                        Preview Sample Feedback State &rarr;
                    </a>
                </div>
            </aside>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>