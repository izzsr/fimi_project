<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Teacher');

$page_title  = 'Manage Question Bank | Teacher Workstation';
$page_layout = 'teacher';

// Static sample questions matching Figma UI-06
$sample_questions = [
    [
        'id'             => 'Q1',
        'subject'        => 'Business Year 9',
        'summary'        => 'Primary method of market research?',
        'correct_option' => 'Option B',
    ],
    [
        'id'             => 'Q2',
        'subject'        => 'Commerce Year 9',
        'summary'        => 'Definition of tertiary sector?',
        'correct_option' => 'Option C',
    ],
];

$flash_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $q_text = trim($_POST['question_text'] ?? '');
    if ($q_text !== '') {
        $flash_msg = 'Question validated successfully (static demo mode — ready for PDO insert).';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <!-- Teacher Action Bar (Matches UI-06) -->
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-outline">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-primary">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-success" role="status">
                <span><?php echo htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Question Bank Inventory Table -->
        <section class="inventory-card" aria-label="Question bank inventory">
            <div class="inventory-card-head">
                <h2>Curriculum Question Bank Inventory (Cambridge Business &amp; Commerce)</h2>
                <span class="inventory-count-pill"><?php echo count($sample_questions); ?> questions</span>
            </div>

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
                        <?php foreach ($sample_questions as $row): ?>
                            <tr>
                                <td data-label="Question ID"><strong><?php echo htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td data-label="Subject"><?php echo htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Question Summary"><?php echo htmlspecialchars($row['summary'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Correct Option"><span class="text-success font-semibold"><?php echo htmlspecialchars($row['correct_option'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td data-label="Actions" class="table-actions">
                                    <a href="#questionAuthoringCard" class="action-edit">Edit</a>
                                    <a href="#questionAuthoringCard" class="action-delete">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Question Authoring Form Card (Matches UI-06 Modal Blueprint) -->
        <section class="authoring-card" id="questionAuthoringCard">
            <div class="authoring-card-head">
                <div>
                    <span class="eyebrow">Question Authoring</span>
                    <h2>Author / Edit Multiple-Choice Question</h2>
                </div>
                <a href="dashboard.php" class="icon-close-btn" aria-label="Close authoring panel">&times;</a>
            </div>

            <div id="questionErrorBox" class="alert alert-danger is-hidden" role="alert">
                <span id="questionErrorText"></span>
            </div>

            <form id="questionForm" action="manage_questions.php" method="POST" novalidate>
                <div class="form-group">
                    <label for="q_subject" class="form-label">Subject</label>
                    <select id="q_subject" name="subject_id" class="form-control">
                        <option value="1">Cambridge Business Year 9</option>
                        <option value="2">Cambridge Commerce Year 9</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="question_text" class="form-label">Question Text</label>
                    <textarea
                        id="question_text"
                        name="question_text"
                        class="form-control"
                        rows="3"
                        placeholder="Explain the role of enterprise in business factor inputs..."
                        required>Explain the role of enterprise in business factor inputs...</textarea>
                </div>

                <div class="form-group">
                    <div class="options-header-row">
                        <span class="form-label mb-0">Answer options</span>
                        <span class="text-muted" style="font-size: 0.78rem;">Select one correct key</span>
                    </div>

                    <?php
                    $default_options = [
                        'A' => 'Land and physical real estate',
                        'B' => 'Human labor and physical tasks',
                        'C' => 'Risk-taking and business organization',
                        'D' => 'Financial capital borrowed from bank',
                    ];
                    ?>
                    <div class="author-options-list">
                        <?php foreach ($default_options as $key => $val): ?>
                            <div class="author-option-row <?php echo $key === 'C' ? 'is-correct-key' : ''; ?>">
                                <span class="author-opt-letter"><?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?></span>
                                <input
                                    type="text"
                                    id="option_<?php echo strtolower($key); ?>"
                                    name="option_<?php echo strtolower($key); ?>"
                                    class="author-opt-input"
                                    value="<?php echo htmlspecialchars($val, ENT_QUOTES, 'UTF-8'); ?>"
                                    maxlength="255"
                                    aria-label="Option <?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"
                                    required>
                                <label class="correct-key-label">
                                    <input
                                        type="radio"
                                        name="correct_option"
                                        value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo $key === 'C' ? 'checked' : ''; ?>>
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
                        required>Enterprise represents the entrepreneur combining land, labor, and capital to organize a business and take risks.</textarea>
                </div>

                <div class="authoring-footer">
                    <a href="dashboard.php" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span>Save &amp; Publish Question</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>