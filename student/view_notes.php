<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$page_title  = 'Modular Revision Notes Directory | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'notes';

$selected_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$keyword             = trim($_GET['q'] ?? '');

$subjects = [];
$notes    = [];
$db_msg   = '';

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $notes    = fimi_search_notes($pdo, $selected_subject_id, $keyword);
    } catch (Throwable $e) {
        error_log('[FiMi View Notes Error] ' . $e->getMessage());
        $db_msg = 'Unable to load revision notes right now. Please try again.';
    }
} else {
    $db_msg = $db_error ?? 'Database connection is unavailable.';
}

$selected_subject_label = 'All subjects';
foreach ($subjects as $sub) {
    if ((int) $sub['subject_id'] === $selected_subject_id) {
        $selected_subject_label = $sub['subject_name'];
        break;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Your Learning Library</span>
            <h1>Modular Revision Notes Directory</h1>
            <p>Explore teacher-vetted notes for Cambridge Year 9 Business &amp; Commerce.</p>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <section class="filter-bar-card" aria-label="Filter revision notes">
            <form id="notesFilterForm" action="view_notes.php" method="GET" class="filter-bar-grid">
                <div class="form-group mb-0">
                    <label for="filterSubject" class="form-label">Select Subject</label>
                    <select id="filterSubject" name="subject_id" class="form-control">
                        <option value="0" <?php echo $selected_subject_id === 0 ? 'selected' : ''; ?>>All Subjects</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['subject_id']; ?>" <?php echo $selected_subject_id === (int) $sub['subject_id'] ? 'selected' : ''; ?>>
                                <?php echo e($sub['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="filterKeyword" class="form-label">Search Keyword</label>
                    <div class="input-icon-wrap">
                        <input type="text" id="filterKeyword" name="q" class="form-control"
                            placeholder="Search topic or keyword..." value="<?php echo e($keyword); ?>">
                        <span class="input-right-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                    </div>
                </div>

                <div class="filter-btn-wrap">
                    <button type="submit" class="btn btn-primary btn-block">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <span>Search</span>
                    </button>
                </div>
            </form>
        </section>

        <div class="notes-meta-row">
            <strong><?php echo count($notes); ?> modular <?php echo count($notes) === 1 ? 'note' : 'notes'; ?></strong>
            <span class="text-muted">
                <?php echo e($selected_subject_label); ?> &middot;
                <?php echo $keyword !== '' ? 'Keyword: "' . e($keyword) . '"' : 'No keyword filter'; ?>
                <?php if ($selected_subject_id > 0 || $keyword !== ''): ?>
                    (<a href="view_notes.php">Reset</a>)
                <?php endif; ?>
            </span>
        </div>

        <?php if (!empty($notes)): ?>
            <section class="notes-grid" id="notesDirectoryGrid">
                <?php foreach ($notes as $note): ?>
                    <?php
                    $is_green       = ((int) $note['subject_id'] % 2 === 0);
                    $accent_class   = $is_green ? 'green' : 'blue';
                    $note_code      = fimi_format_code('NT', (int) $note['note_id']);
                    $plain_text     = trim((string) $note['content']);
                    $preview_text   = mb_strlen($plain_text) > 135 ? mb_substr($plain_text, 0, 135) . '...' : $plain_text;
                    $formatted_date = date('d F Y', strtotime($note['date_posted']));
                    ?>
                    <article class="note-card note-card--<?php echo $accent_class; ?>">
                        <div class="note-card-top">
                            <span class="badge-pill <?php echo $is_green ? 'badge-pill--success' : ''; ?>">
                                Track: <?php echo e($note['subject_name']); ?>
                            </span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="<?php echo $is_green ? '#047857' : '#1d63ed'; ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                            </svg>
                        </div>

                        <h2><?php echo e($note['topic_title']); ?></h2>

                        <ul class="note-meta-list">
                            <li>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                                <span>Author: <?php echo e($note['author_name']); ?></span>
                            </li>
                            <li>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="16" y1="2" x2="16" y2="6"></line>
                                    <line x1="8" y1="2" x2="8" y2="6"></line>
                                    <line x1="3" y1="10" x2="21" y2="10"></line>
                                </svg>
                                <span>Date: <?php echo e($formatted_date); ?></span>
                            </li>
                        </ul>

                        <div class="note-preview-box">
                            <span class="note-preview-label">Content Preview</span>
                            <p><?php echo e($preview_text); ?></p>
                        </div>

                        <div class="note-full-body is-hidden">
                            <span class="note-preview-label">Full Revision Note (<?php echo e($note_code); ?>)</span>
                            <p><?php echo nl2br(e($plain_text)); ?></p>
                        </div>

                        <div style="display:flex; flex-direction:column; gap:0.5rem; margin-top:auto;">
                            <button type="button" class="btn btn-outline btn-block toggle-note-btn">
                                <span aria-hidden="true">&rarr;</span>
                                <span>Read Full Modular Note</span>
                            </button>
                            <a href="take_quiz.php?subject_id=<?php echo (int) $note['subject_id']; ?>" class="btn btn-primary btn-block">
                                Practise Subject Quiz &rarr;
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <div class="alert alert-warning" role="status">
                <span>No revision notes matched your selected subject or keyword.</span>
            </div>
        <?php endif; ?>

        <p class="notes-collab-foot">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1d63ed" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="9 12 11 14 15 10"></polyline>
            </svg>
            <span>Prepared in collaboration with Ranjenii Subramaniam, International School.</span>
        </p>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>