<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Student');

$page_title = 'Modular Revision Notes Directory | FiMi (FitMind)';
$page_layout = 'student';
$active_nav = 'notes';

$selected_subject_id = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$keyword = trim($_GET['q'] ?? '');

$subjects = [];
$notes = [];
$db_msg = '';

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, false);
        $notes = fimi_search_notes($pdo, $selected_subject_id, $keyword);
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
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Your Learning Library</span>
                <h1>Modular Revision Notes Directory</h1>
                <p>Explore teacher-vetted notes for Business &amp; Commerce.</p>
            </div>
            <div class="portal-header-aside">
                <span class="inventory-count-pill" aria-live="polite"><?php echo count($notes); ?> modular <?php echo count($notes) === 1 ? 'note' : 'notes'; ?></span>
            </div>
        </section>

        <?php if ($db_msg !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($db_msg); ?></span></div>
        <?php endif; ?>

        <?php if (!empty($subjects)): ?>
            <nav class="subject-chip-row" aria-label="Quick subject filter">
                <a href="view_notes.php<?php echo $keyword !== '' ? '?q=' . urlencode($keyword) : ''; ?>"
                    class="subject-chip <?php echo $selected_subject_id === 0 ? 'is-active' : ''; ?>"
                    <?php echo $selected_subject_id === 0 ? 'aria-current="true"' : ''; ?>>All Tracks</a>
                <?php foreach ($subjects as $sub): ?>
                    <?php
                    $is_cur = ((int) $sub['subject_id'] === $selected_subject_id);
                    $qs = 'subject_id=' . (int) $sub['subject_id'] . ($keyword !== '' ? '&q=' . urlencode($keyword) : '');
                    ?>
                    <a href="view_notes.php?<?php echo e($qs); ?>"
                        class="subject-chip <?php echo $is_cur ? 'is-active' : ''; ?>"
                        <?php echo $is_cur ? 'aria-current="true"' : ''; ?>><?php echo e($sub['subject_name']); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <form id="notesFilterForm" action="view_notes.php" method="GET" class="filter-bar" role="search" aria-label="Filter revision notes">
            <div class="form-group mb-0">
                <label for="filterKeyword" class="form-label">Search Keyword</label>
                <div class="input-icon-wrap">
                    <svg class="input-left-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                        <circle cx="11" cy="11" r="8" />
                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                    </svg>
                    <input type="text" id="filterKeyword" name="q" class="form-control m3e-search-pill"
                        placeholder="Search topic or keyword..." value="<?php echo e($keyword); ?>">
                    <button type="button" class="search-clear-btn" data-clear-target="filterKeyword" aria-label="Clear search">&times;</button>
                </div>
            </div>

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

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Search</button>
                <?php if ($selected_subject_id > 0 || $keyword !== ''): ?>
                    <a href="view_notes.php" class="btn btn-tonal">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="section-header-row" style="margin-bottom:0.9rem;" aria-live="polite">
            <span class="text-muted font-semibold">
                Showing: <strong><?php echo e($selected_subject_label); ?></strong>
                <?php if ($keyword !== ''): ?> &middot; Keyword: &ldquo;<?php echo e($keyword); ?>&rdquo;<?php endif; ?>
            </span>
        </div>

        <?php if (!empty($notes)): ?>
            <section class="notes-grid" id="notesDirectoryGrid" aria-label="Revision notes list">
                <?php foreach ($notes as $note): ?>
                    <?php
                    $is_alt = ((int) $note['subject_id'] % 2 === 0);
                    $note_code = fimi_format_code('NT', (int) $note['note_id']);
                    $plain_text = trim((string) $note['content']);
                    $preview_text = mb_strlen($plain_text) > 135 ? mb_substr($plain_text, 0, 135) . '...' : $plain_text;
                    $formatted_date = date('d F Y', strtotime($note['date_posted']));
                    ?>
                    <article class="note-card">
                        <div class="note-card-top">
                            <span class="badge-pill <?php echo $is_alt ? 'badge-pill--success' : ''; ?>">
                                <?php echo e($note['subject_name']); ?>
                            </span>
                            <span class="curriculum-track-id"><?php echo e($note_code); ?></span>
                        </div>

                        <h2><?php echo e($note['topic_title']); ?></h2>

                        <div class="note-preview-box">
                            <p class="note-preview"><?php echo e($preview_text); ?></p>
                        </div>

                        <!-- Hidden XSS-safe source text read by the popup reader modal -->
                        <div class="note-full-source is-hidden" aria-hidden="true"><?php echo e($plain_text); ?></div>

                        <div class="note-meta">
                            Author: <strong><?php echo e($note['author_name']); ?></strong> &middot; <?php echo e($formatted_date); ?>
                        </div>

                        <div class="note-card-footer">
                            <button type="button"
                                class="btn btn-tonal btn-pill open-note-reader-btn"
                                aria-label="Read full modular note: <?php echo e($note['topic_title']); ?>"
                                data-note-code="<?php echo e($note_code); ?>"
                                data-subject-id="<?php echo (int) $note['subject_id']; ?>"
                                data-subject-name="<?php echo e($note['subject_name']); ?>"
                                data-is-alt="<?php echo $is_alt ? '1' : '0'; ?>"
                                data-note-title="<?php echo e($note['topic_title']); ?>"
                                data-note-author="<?php echo e($note['author_name']); ?>"
                                data-note-date="<?php echo e($formatted_date); ?>">
                                Read Full Modular Note
                            </button>
                            <a href="take_quiz.php?subject_id=<?php echo (int) $note['subject_id']; ?>" class="btn btn-primary btn-pill">Practise Quiz &rarr;</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="11" cy="11" r="8" />
                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                    </svg>
                </div>
                <h3>No matching revision notes</h3>
                <p>No revision notes matched your selected subject or keyword filter.</p>
                <a href="view_notes.php" class="btn btn-primary btn-pill">Show All Notes</a>
            </div>
        <?php endif; ?>

        <p class="text-muted mt-2" style="text-align:center; font-size:0.84rem;">
            Prepared in collaboration with Ranjenii Subramaniam, International School.
        </p>
    </div>
</main>

<!-- M3E Popup Modal: Full Modular Note Reader -->
<dialog id="noteReaderModal" class="m3e-dialog m3e-dialog--form" aria-labelledby="readerNoteTitle" data-backdrop-close="true">
    <div class="m3e-dialog-card m3e-dialog-card--form">
        <div class="m3e-dialog-header">
            <div style="min-width:0;">
                <span class="eyebrow" style="margin-bottom:0.2rem;">
                    Full Revision Note &middot; <span id="readerNoteCode"></span>
                </span>
                <h2 id="readerNoteTitle">Modular Revision Note</h2>
            </div>
            <div class="m3e-dialog-header-actions">
                <button type="button" class="icon-close-btn" data-modal-close="noteReaderModal" data-autofocus aria-label="Close note reader">&times;</button>
            </div>
        </div>

        <div class="m3e-dialog-body">
            <div class="note-reader-meta">
                <span id="readerNoteSubject" class="badge-pill"></span>
                <span>Author: <strong id="readerNoteAuthor"></strong></span>
                <span aria-hidden="true">&middot;</span>
                <span id="readerNoteDate"></span>
            </div>

            <div id="readerNoteContent" class="note-reader-body"></div>

            <div class="note-reader-actions">
                <button type="button" class="btn btn-tonal btn-pill" data-modal-close="noteReaderModal">Close</button>
                <a id="readerQuizLink" href="take_quiz.php" class="btn btn-primary btn-pill">Practise Quiz &rarr;</a>
            </div>
        </div>
    </div>
</dialog>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>