<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Teacher');

$page_title  = 'Manage Revision Notes | Teacher Workstation';
$page_layout = 'teacher';

$sample_notes = [
    [
        'id'          => 'NT1',
        'subject'     => 'Business Year 9',
        'topic_title' => 'Topic 2.1: Market Research Methods',
        'date_posted' => '2026-10-12',
    ],
    [
        'id'          => 'NT2',
        'subject'     => 'Commerce Year 9',
        'topic_title' => 'Topic 1.4: Production & Trade Chain',
        'date_posted' => '2026-10-15',
    ],
];

$flash_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $topic_title = trim($_POST['topic_title'] ?? '');
    if ($topic_title !== '') {
        $flash_msg = 'Revision note "' . $topic_title . '" validated (static demo mode — ready for PDO insert).';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <!-- Teacher Action Bar (Matches UI-06) -->
        <div class="teacher-action-bar">
            <a href="manage_notes.php" class="btn btn-primary">+ Add New Revision Note</a>
            <a href="manage_questions.php" class="btn btn-outline">+ Add Question to Pool</a>
            <a href="student_logs.php" class="btn btn-outline">View Student Cohort Log</a>
        </div>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-success" role="status">
                <span><?php echo htmlspecialchars($flash_msg, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Notes Inventory Table -->
        <section class="inventory-card" aria-label="Revision notes inventory">
            <div class="inventory-card-head">
                <h2>Curriculum Revision Notes Inventory (Cambridge Business &amp; Commerce)</h2>
                <span class="inventory-count-pill"><?php echo count($sample_notes); ?> notes</span>
            </div>

            <div class="table-responsive">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Note ID</th>
                            <th>Subject</th>
                            <th>Topic Title</th>
                            <th>Date Posted</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sample_notes as $row): ?>
                            <tr>
                                <td data-label="Note ID"><strong><?php echo htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td data-label="Subject"><?php echo htmlspecialchars($row['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Topic Title"><?php echo htmlspecialchars($row['topic_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Date Posted"><?php echo htmlspecialchars($row['date_posted'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td data-label="Actions" class="table-actions">
                                    <a href="#noteAuthoringCard" class="action-edit">Edit</a>
                                    <a href="#noteAuthoringCard" class="action-delete">Archive</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Note Authoring Card -->
        <section class="authoring-card" id="noteAuthoringCard">
            <div class="authoring-card-head">
                <div>
                    <span class="eyebrow">Note Authoring</span>
                    <h2>Author / Edit Modular Revision Note</h2>
                </div>
            </div>

            <div id="noteErrorBox" class="alert alert-danger is-hidden" role="alert">
                <span id="noteErrorText"></span>
            </div>

            <form id="noteForm" action="manage_notes.php" method="POST" novalidate>
                <div class="form-group">
                    <label for="note_subject" class="form-label">Subject</label>
                    <select id="note_subject" name="subject_id" class="form-control">
                        <option value="1">Cambridge Business Year 9</option>
                        <option value="2">Cambridge Commerce Year 9</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="topic_title" class="form-label">Topic Title</label>
                    <input
                        type="text"
                        id="topic_title"
                        name="topic_title"
                        class="form-control"
                        placeholder="e.g. Topic 2.1: Market Research Methods"
                        maxlength="200"
                        required>
                </div>

                <div class="form-group">
                    <label for="note_content" class="form-label">Revision Content</label>
                    <textarea
                        id="note_content"
                        name="content"
                        class="form-control"
                        placeholder="Write syllabus-aligned study notes, key definitions, and examples..."
                        rows="5"
                        required></textarea>
                </div>

                <div class="authoring-footer">
                    <a href="dashboard.php" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                        <span>Save &amp; Publish Note</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>