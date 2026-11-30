<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    session_start();
}

$page_title  = 'FiMi (FitMind) | Cambridge Year 9 Revision in Business & Commerce';
$page_layout = 'public';
$active_nav  = 'home';

$inquiry_success = '';
$inquiry_error   = '';
$old_sender_name  = '';
$old_sender_email = '';
$old_message      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_inquiry'])) {
    $old_sender_name  = trim($_POST['sender_name'] ?? '');
    $old_sender_email = trim($_POST['sender_email'] ?? '');
    $old_message      = trim($_POST['message'] ?? '');

    if ($old_sender_name === '' || !filter_var($old_sender_email, FILTER_VALIDATE_EMAIL) || $old_message === '') {
        $inquiry_error = 'Please provide your full name, a valid email address, and your inquiry message.';
    } else {
        $db_config = __DIR__ . '/config/database.php';
        if (file_exists($db_config)) {
            require_once $db_config;
            $session_uid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

            try {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare(
                        'INSERT INTO inquiry (user_id, sender_name, sender_email, message)
                         VALUES (:uid, :name, :email, :msg)'
                    );
                    $stmt->execute([
                        ':uid'   => $session_uid,
                        ':name'  => $old_sender_name,
                        ':email' => $old_sender_email,
                        ':msg'   => $old_message,
                    ]);
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stmt = $conn->prepare(
                        'INSERT INTO inquiry (user_id, sender_name, sender_email, message) VALUES (?, ?, ?, ?)'
                    );
                    $stmt->bind_param('isss', $session_uid, $old_sender_name, $old_sender_email, $old_message);
                    $stmt->execute();
                    $stmt->close();
                }

                $inquiry_success = 'Thank you! Your inquiry has been received by the FiMi team.';
                $old_sender_name = $old_sender_email = $old_message = '';
            } catch (Throwable $e) {
                $inquiry_error = 'Unable to submit your inquiry right now. Please try again shortly.';
            }
        } else {
            $inquiry_success = 'Thank you! Your inquiry has been validated.';
            $old_sender_name = $old_sender_email = $old_message = '';
        }
    }
}

$notes_target = (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'Student')
    ? 'student/view_notes.php'
    : 'index.php#curriculum';

require_once __DIR__ . '/includes/header.php';
?>

<main>
    <!-- Hero Section -->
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
                    <a href="register.php" class="btn btn-primary btn-lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span>Get Started as Student</span>
                    </a>
                    <a href="<?php echo htmlspecialchars($notes_target, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline btn-lg">
                        View Syllabus Notes
                    </a>
                </div>
            </div>

            <div class="hero-visual-frame" aria-label="Platform revision workflow highlight">
                <div class="hero-visual-card">
                    <div class="hero-visual-top">
                        <span class="badge-pill">Business Studies</span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1d63ed" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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
                            <span>Read</span>
                        </div>
                        <div class="mini-pillar">
                            <span class="mini-pillar-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <polyline points="9 12 11 14 15 10"></polyline>
                                </svg>
                            </span>
                            <span>Practise</span>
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

    <!-- Curriculum & SDG 4 Section -->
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
                    <p>Equal access to high-standard, teacher-vetted revision notes.</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                    </div>
                    <h3>Real-time PHP Feedback</h3>
                    <p>Sub-second scoring with conceptual rationales and explanations.</p>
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
                    <p>Downloadable Laporan Kemajuan Ulang Kaji progress dossiers.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- About & Support Contact Section -->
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
                    <span>Questions? Contact our project team.</span>
                </a>
            </div>

            <article class="contact-card">
                <h3>Contact &amp; support</h3>

                <?php if ($inquiry_success !== ''): ?>
                    <div class="alert alert-success" role="status">
                        <span><?php echo htmlspecialchars($inquiry_success, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <div id="inquiryErrorBox" class="alert alert-danger <?php echo $inquiry_error === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <span id="inquiryErrorText"><?php echo htmlspecialchars($inquiry_error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <form id="inquiryForm" action="index.php#contact" method="POST" novalidate>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="sender_name" class="form-label">Full Name</label>
                            <input
                                type="text"
                                id="sender_name"
                                name="sender_name"
                                class="form-control"
                                placeholder="Your full name"
                                maxlength="100"
                                value="<?php echo htmlspecialchars($old_sender_name, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>
                        <div class="form-group">
                            <label for="sender_email" class="form-label">Email Address</label>
                            <input
                                type="email"
                                id="sender_email"
                                name="sender_email"
                                class="form-control"
                                placeholder="you@school.edu"
                                maxlength="100"
                                value="<?php echo htmlspecialchars($old_sender_email, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="message" class="form-label">Message</label>
                        <textarea
                            id="message"
                            name="message"
                            class="form-control"
                            placeholder="How can we help?"
                            required
                        ><?php echo htmlspecialchars($old_message, ENT_QUOTES, 'UTF-8'); ?></textarea>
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