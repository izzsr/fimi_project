<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/services.php';

$csrf_token  = fimi_csrf_token();
$page_title  = 'About FiMi (FitMind) | Quality Education & Project Team';
$page_layout = 'public';
$active_nav  = 'about';

$is_logged_in = fimi_is_logged_in();

$inquiry_success  = (($_GET['inquiry'] ?? '') === 'sent')
    ? 'Thank you! Your inquiry has been logged for our team.'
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
            header('Location: about.php?inquiry=sent#contact-form');
            exit;
        } catch (Throwable $e) {
            error_log('[FiMi About Inquiry Error] ' . $e->getMessage());
            $inquiry_error = 'Unable to submit your inquiry right now. Please try again shortly.';
        }
    }
}

$subjects       = [];
$platform_stats = ['students' => 0, 'notes' => 0, 'questions' => 0, 'attempts' => 0];

if ($pdo instanceof PDO) {
    try {
        $subjects       = fimi_get_active_subjects($pdo, true);
        $platform_stats = fimi_get_platform_stats($pdo);
    } catch (Throwable $e) {
        error_log('[FiMi About Load Error] ' . $e->getMessage());
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main>
    <section class="page-banner">
        <div class="container">
            <span class="badge-pill badge-pill--uppercase">About FitMind &middot; UN SDG 4.1</span>
            <h1>Accessible Academic Revision for Cambridge Year 9</h1>
            <p>
                FiMi (FitMind) is an interactive e-learning and revision platform built in collaboration
                with subject teacher <strong>Ranjenii Subramaniam</strong> (International School) for
                Cambridge Lower Secondary Year 9 Business &amp; Commerce students.
            </p>

            <div class="stat-strip" aria-label="Live platform totals">
                <div class="stat-strip-item">
                    <strong><?php echo (int) $platform_stats['students']; ?></strong>
                    <span>Registered Students</span>
                </div>
                <div class="stat-strip-item">
                    <strong><?php echo (int) $platform_stats['notes']; ?></strong>
                    <span>Revision Units</span>
                </div>
                <div class="stat-strip-item">
                    <strong><?php echo (int) $platform_stats['questions']; ?></strong>
                    <span>MCQ Bank Items</span>
                </div>
                <div class="stat-strip-item">
                    <strong><?php echo (int) $platform_stats['attempts']; ?></strong>
                    <span>Completed Quizzes</span>
                </div>
            </div>
        </div>
    </section>

    <section class="features-section">
        <div class="container">
            <div class="section-header-row">
                <h2>Active Curriculum Tracks</h2>
                <span class="badge-pill badge-pill--success">Teacher-Vetted Content</span>
            </div>

            <?php if (!empty($subjects)): ?>
                <div class="card-grid-3">
                    <?php foreach ($subjects as $sub): ?>
                        <article class="feature-card">
                            <div class="icon-tile" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                                    <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                                </svg>
                            </div>
                            <h3><?php echo e($sub['subject_name']); ?></h3>
                            <p><?php echo e($sub['description'] ?: 'Aligned with ' . $sub['curriculum_level'] . ' syllabus objectives.'); ?></p>
                            <div class="curriculum-track-stats">
                                <span><?php echo (int) $sub['note_count']; ?> Notes</span>
                                <span>&middot;</span>
                                <span><?php echo (int) $sub['question_count']; ?> Questions</span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>No active curriculum tracks found in the database yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="contact-section">
        <div class="container contact-grid">
            <div>
                <span class="eyebrow">UTeM &middot; DITU3934 | DITM2123</span>
                <h2>Development &amp; Academic Team</h2>
                <p>
                    Engineered by Year 2 Diploma in Computer Science students at Universiti Teknikal
                    Malaysia Melaka (UTeM) under the supervision of Muhammad Irfan bin Azmin and Ts. Norazlin Binti Mohammed.
                </p>

                <div class="team-grid">
                    <div class="team-card">
                        <h4>Izz Syaddad Razin</h4>
                        <div class="team-role">Project Manager &amp; Security Lead</div>
                        <div class="team-id">D032510204</div>
                    </div>
                    <div class="team-card">
                        <h4>Ilman Danial bin Erhan</h4>
                        <div class="team-role">Full-Stack / Database Engineer</div>
                        <div class="team-id">D032510320</div>
                    </div>
                    <div class="team-card">
                        <h4>Lingeshevaran A/L Vejanthern</h4>
                        <div class="team-role">Lead Systems Analyst &amp; UI/UX</div>
                        <div class="team-id">D032510582</div>
                    </div>
                    <div class="team-card">
                        <h4>Muhammad Fariz Zafran</h4>
                        <div class="team-role">Assessment Engine &amp; Logic Dev</div>
                        <div class="team-id">D032510289</div>
                    </div>
                    <div class="team-card">
                        <h4>Muhammad Mukhriz</h4>
                        <div class="team-role">QA &amp; Reporting Engineer</div>
                        <div class="team-id">D032510428</div>
                    </div>
                </div>
            </div>

            <article class="contact-card" id="contact-form">
                <h3>Contact &amp; support</h3>

                <?php if ($inquiry_success !== ''): ?>
                    <div class="alert alert-success" role="status"><span><?php echo e($inquiry_success); ?></span></div>
                <?php endif; ?>

                <div id="inquiryErrorBox" class="alert alert-danger <?php echo $inquiry_error === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <span id="inquiryErrorText"><?php echo e($inquiry_error); ?></span>
                </div>

                <form id="inquiryForm" action="about.php#contact-form" method="POST" novalidate>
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