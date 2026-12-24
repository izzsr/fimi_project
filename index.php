<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/services.php';

$csrf_token  = fimi_csrf_token();
$page_title  = 'FiMi (FitMind) | Cambridge Year 9 Revision in Business & Commerce';
$page_layout = 'public';
$active_nav  = 'home';

$is_logged_in = fimi_is_logged_in();
$user_role    = fimi_current_role();

$inquiry_success  = (($_GET['inquiry'] ?? '') === 'sent')
    ? 'Thank you! Your inquiry has been received by the FiMi team.'
    : '';
$inquiry_error    = '';
$old_sender_name  = $is_logged_in ? ($_SESSION['full_name'] ?? '') : '';
$old_sender_email = $is_logged_in ? ($_SESSION['email'] ?? '') : '';
$old_message      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_inquiry'])) {
    $old_sender_name  = trim($_POST['sender_name'] ?? '');
    $old_sender_email = trim($_POST['sender_email'] ?? '');
    $old_message      = trim($_POST['message'] ?? '');

    if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
        $inquiry_error = 'Invalid security token. Please refresh the page and try again.';
    } elseif ($old_sender_name === '' || mb_strlen($old_sender_name) > 100) {
        $inquiry_error = 'Please enter your full name (max 100 characters).';
    } elseif (!filter_var($old_sender_email, FILTER_VALIDATE_EMAIL) || mb_strlen($old_sender_email) > 100) {
        $inquiry_error = 'Please provide a valid email address.';
    } elseif (mb_strlen($old_message) < 5) {
        $inquiry_error = 'Please enter an inquiry message (at least 5 characters).';
    } elseif (!($pdo instanceof PDO)) {
        $inquiry_error = $db_error ?? 'Database connection is unavailable.';
    } else {
        try {
            $session_uid = $is_logged_in ? fimi_current_user_id() : null;
            fimi_save_inquiry($pdo, $session_uid, $old_sender_name, $old_sender_email, $old_message);
            header('Location: index.php?inquiry=sent#contact');
            exit;
        } catch (Throwable $e) {
            error_log('[FiMi Inquiry Error] ' . $e->getMessage());
            $inquiry_error = 'Unable to submit your inquiry right now. Please try again shortly.';
        }
    }
}

$subjects        = [];
$total_notes     = 0;
$total_questions = 0;

if ($pdo instanceof PDO) {
    try {
        $subjects = fimi_get_active_subjects($pdo, true);
        foreach ($subjects as $sub) {
            $total_notes     += (int) $sub['note_count'];
            $total_questions += (int) $sub['question_count'];
        }
    } catch (Throwable $e) {
        error_log('[FiMi Index Subjects Error] ' . $e->getMessage());
        $subjects = [];
    }
}

$featured_subject = $subjects[0] ?? null;

if ($is_logged_in) {
    $primary_cta_href  = ($user_role === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php';
    $primary_cta_label = 'Go to My Dashboard';
    $notes_target      = ($user_role === 'Teacher') ? 'teacher/manage_notes.php' : 'student/view_notes.php';
} else {
    $primary_cta_href  = 'register.php';
    $primary_cta_label = 'Get Started as Student';
    $notes_target      = 'index.php#curriculum';
}

require_once __DIR__ . '/includes/header.php';
?>

<main>
    <section class="hero-section">
        <div class="container hero-grid">
            <div class="hero-content">
                <span class="badge-pill badge-pill--uppercase">Cambridge Lower Secondary &middot; Year 9</span>
                <h1>Empowering Cambridge Year 9 Revision in Business &amp; Commerce</h1>
                <p class="hero-lead">
                    A syllabus-aligned interactive e-learning platform developed in direct collaboration
                    with Ranjenii Subramaniam, International School.
                </p>
                <div class="hero-cta-group">
                    <a href="<?php echo e($primary_cta_href); ?>" class="btn btn-primary btn-lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span><?php echo e($primary_cta_label); ?></span>
                    </a>
                    <a href="<?php echo e($notes_target); ?>" class="btn btn-outline btn-lg">View Syllabus Notes</a>
                </div>
            </div>

            <div class="hero-visual-frame" aria-label="Platform revision workflow highlight">
                <div class="hero-visual-card">
                    <div class="hero-visual-top">
                        <span class="badge-pill"><?php echo e($featured_subject['subject_name'] ?? 'Business & Commerce'); ?></span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                        </svg>
                    </div>
                    <h2>A clearer path to understanding.</h2>
                    <div class="mini-pillar-grid">
                        <div class="mini-pillar">
                            <span class="mini-pillar-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                    <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                                </svg>
                            </span>
                            <span>Read (<?php echo $total_notes; ?>)</span>
                        </div>
                        <div class="mini-pillar">
                            <span class="mini-pillar-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <polyline points="9 12 11 14 15 10"></polyline>
                                </svg>
                            </span>
                            <span>Practise (<?php echo $total_questions; ?>)</span>
                        </div>
                        <div class="mini-pillar">
                            <span class="mini-pillar-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="18" y1="20" x2="18" y2="10"></line>
                                    <line x1="12" y1="20" x2="12" y2="4"></line>
                                    <line x1="6" y1="20" x2="6" y2="14"></line>
                                </svg>
                            </span>
                            <span>Progress</span>
                        </div>
                    </div>
                    <div class="hero-visual-foot">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="9 12 11 14 15 10"></polyline>
                        </svg>
                        <span>Teacher-vetted. Syllabus-aligned.</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="curriculum" class="features-section">
        <div class="container">
            <div class="section-header-row">
                <h2>Built for quality education</h2>
                <span class="badge-pill badge-pill--uppercase">UN SDG 4 &middot; Quality Education</span>
            </div>

            <div class="card-grid-3">
                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                            <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                        </svg>
                    </div>
                    <h3>Target 4.1 Aligned</h3>
                    <p>Equal access to high-standard, teacher-vetted revision notes (<?php echo $total_notes; ?> published units).</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                    </div>
                    <h3>Real-time PHP Feedback</h3>
                    <p>Sub-second scoring across <?php echo $total_questions; ?> MCQ items with conceptual rationales.</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                            <line x1="16" y1="13" x2="8" y2="13"></line>
                            <line x1="16" y1="17" x2="8" y2="17"></line>
                        </svg>
                    </div>
                    <h3>Formal Dossier Export</h3>
                    <p>Downloadable official Revision Progress Report dossiers powered by FPDF.</p>
                </article>
            </div>

            <div class="curriculum-tracks-wrap">
                <div class="section-header-row" style="margin-top: 2.25rem;">
                    <h2>Available Year 9 Curriculum Tracks</h2>
                    <span class="inventory-count-pill"><?php echo count($subjects); ?> active track(s)</span>
                </div>

                <?php if (!empty($subjects)): ?>
                    <div class="curriculum-track-grid">
                        <?php foreach ($subjects as $sub): ?>
                            <article class="feature-card curriculum-track-card">
                                <div class="hero-visual-top">
                                    <span class="badge-pill"><?php echo e($sub['curriculum_level']); ?></span>
                                    <span class="curriculum-track-id"><?php echo e(fimi_format_code('SB', (int) $sub['subject_id'])); ?></span>
                                </div>
                                <h3><?php echo e($sub['subject_name']); ?></h3>
                                <p><?php echo e($sub['description'] ?: 'Cambridge Lower Secondary Year 9 revision track.'); ?></p>
                                <div class="curriculum-track-stats">
                                    <span><?php echo (int) $sub['note_count']; ?> Revision Notes</span>
                                    <span>&middot;</span>
                                    <span><?php echo (int) $sub['question_count']; ?> Practice Questions</span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state-box">
                        <p>No active curriculum subjects are published yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section id="contact" class="contact-section">
        <div class="container contact-grid">
            <div class="about-blurb">
                <span class="eyebrow">About FitMind</span>
                <h2>Learning is better together.</h2>
                <p>
                    FitMind supports accessible, focused revision for Cambridge Year 9 Business &amp;
                    Commerce. Developed in direct collaboration with Ranjenii Subramaniam,
                    International School, the project connects teacher-vetted resources with
                    meaningful feedback.
                </p>
                <a href="about.php" class="inline-icon-link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    </svg>
                    <span>Questions? Learn more &amp; contact our project team.</span>
                </a>
            </div>

            <article class="contact-card">
                <h3>Contact &amp; support</h3>

                <?php if ($inquiry_success !== ''): ?>
                    <div class="alert alert-success" role="status"><span><?php echo e($inquiry_success); ?></span></div>
                <?php endif; ?>

                <div id="inquiryErrorBox" class="alert alert-danger <?php echo $inquiry_error === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <span id="inquiryErrorText"><?php echo e($inquiry_error); ?></span>
                </div>

                <form id="inquiryForm" action="index.php#contact" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="sender_name" class="form-label">Full Name</label>
                            <input type="text" id="sender_name" name="sender_name" class="form-control"
                                placeholder="Your full name" maxlength="100" value="<?php echo e($old_sender_name); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="sender_email" class="form-label">Email Address</label>
                            <input type="email" id="sender_email" name="sender_email" class="form-control"
                                placeholder="you@school.edu" maxlength="100" value="<?php echo e($old_sender_email); ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="message" class="form-label">Message</label>
                        <textarea id="message" name="message" class="form-control" placeholder="How can we help?" required><?php echo e($old_message); ?></textarea>
                    </div>

                    <button type="submit" name="submit_inquiry" value="1" class="btn btn-primary btn-lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span>Submit Inquiry</span>
                    </button>
                </form>
            </article>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>