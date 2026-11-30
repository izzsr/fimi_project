<?php
require_once __DIR__ . '/../includes/auth_guard.php';
// fimi_require_auth('Student'); // Uncomment once live RBAC enforcement is enabled

$page_title  = 'Modular Revision Notes Directory | FiMi (FitMind)';
$page_layout = 'student';
$active_nav  = 'notes';

// Static sample revision notes matching Figma UI-03 (no DB queries yet)
$sample_notes = [
    [
        'note_id'      => 'NT0000001',
        'subject'      => 'Cambridge Business Studies',
        'subject_key'  => 'business',
        'accent'       => 'blue',
        'topic_title'  => 'Topic 2.1: Market Research Methods',
        'author'       => 'Ranjenii Subramaniam',
        'date_posted'  => '12 October 2026',
        'preview'      => 'Primary research entails collecting first-hand original data through questionnaires and focus groups...',
        'full_content' => "Primary research involves gathering new, first-hand data tailored to a specific business objective using tools such as customer questionnaires, interviews, observation, and focus groups.\n\nSecondary research uses existing published data (e.g., government census reports, trade journals, and historical sales archives). While secondary research is faster and cheaper, primary research provides targeted, up-to-date insights into customer preferences.",
    ],
    [
        'note_id'      => 'NT0000002',
        'subject'      => 'Cambridge Commerce',
        'subject_key'  => 'commerce',
        'accent'       => 'green',
        'topic_title'  => 'Topic 1.4: Production & Trade Chain',
        'author'       => 'Ranjenii Subramaniam',
        'date_posted'  => '15 October 2026',
        'preview'      => 'The chain of distribution links raw material extraction to primary, secondary, and tertiary stages...',
        'full_content' => "Production transforms resources into finished goods and services across three main sectors:\n• Primary Sector: Extraction of natural resources (farming, mining, fishing).\n• Secondary Sector: Manufacturing and processing raw materials into finished goods.\n• Tertiary Sector: Commercial and support services (retailing, banking, transport, and insurance) that deliver goods to final consumers.",
    ],
];

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">Your Learning Library</span>
            <h1>Modular Revision Notes Directory</h1>
            <p>Explore teacher-vetted notes for Cambridge Year 9 Business &amp; Commerce.</p>
        </section>

        <!-- Search & Subject Filter Bar -->
        <section class="filter-bar-card" aria-label="Filter revision notes">
            <form id="notesFilterForm" class="filter-bar-grid" onsubmit="return false;">
                <div class="form-group mb-0">
                    <label for="filterSubject" class="form-label">Select Subject</label>
                    <select id="filterSubject" class="form-control">
                        <option value="all">All Subjects</option>
                        <option value="business">Cambridge Business Studies</option>
                        <option value="commerce">Cambridge Commerce</option>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="filterKeyword" class="form-label">Search Keyword</label>
                    <div class="input-icon-wrap">
                        <input
                            type="text"
                            id="filterKeyword"
                            class="form-control"
                            placeholder="Market Research">
                        <span class="input-right-icon" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                        </span>
                    </div>
                </div>

                <div class="filter-btn-wrap">
                    <button type="button" id="applyNotesFilter" class="btn btn-primary btn-block">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <span>Search</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- Result Metadata Row -->
        <div class="notes-meta-row">
            <strong id="notesCountLabel"><?php echo count($sample_notes); ?> modular notes</strong>
            <span id="notesFilterStatus" class="text-muted">All subjects &middot; Search not yet applied</span>
        </div>

        <!-- Notes Card Grid -->
        <section class="notes-grid" id="notesDirectoryGrid">
            <?php foreach ($sample_notes as $note): ?>
                <article
                    class="note-card note-card--<?php echo htmlspecialchars($note['accent'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-subject="<?php echo htmlspecialchars($note['subject_key'], ENT_QUOTES, 'UTF-8'); ?>"
                    data-search="<?php echo htmlspecialchars(strtolower($note['topic_title'] . ' ' . $note['preview'] . ' ' . $note['subject']), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="note-card-top">
                        <span class="badge-pill <?php echo $note['accent'] === 'green' ? 'badge-pill--success' : ''; ?>">
                            Track: <?php echo htmlspecialchars($note['subject'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="<?php echo $note['accent'] === 'green' ? '#047857' : '#1d63ed'; ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                        </svg>
                    </div>

                    <h2><?php echo htmlspecialchars($note['topic_title'], ENT_QUOTES, 'UTF-8'); ?></h2>

                    <ul class="note-meta-list">
                        <li>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Author: <?php echo htmlspecialchars($note['author'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </li>
                        <li>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                            <span>Date: <?php echo htmlspecialchars($note['date_posted'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </li>
                    </ul>

                    <div class="note-preview-box">
                        <span class="note-preview-label">Content Preview</span>
                        <p><?php echo htmlspecialchars($note['preview'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>

                    <div class="note-full-body is-hidden">
                        <span class="note-preview-label">Full Revision Note (<?php echo htmlspecialchars($note['note_id'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                        <p><?php echo nl2br(htmlspecialchars($note['full_content'], ENT_QUOTES, 'UTF-8')); ?></p>
                    </div>

                    <button type="button" class="btn btn-outline btn-block toggle-note-btn">
                        <span aria-hidden="true">&rarr;</span>
                        <span>Read Full Modular Note</span>
                    </button>
                </article>
            <?php endforeach; ?>
        </section>

        <div id="noNotesAlert" class="alert alert-warning is-hidden" role="status">
            <span>No revision notes matched your selected subject or keyword.</span>
        </div>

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