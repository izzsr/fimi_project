<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    session_start();
}

$page_title  = 'About FiMi (FitMind) | Quality Education & Project Team';
$page_layout = 'public';
$active_nav  = 'about';

$inquiry_success  = '';
$inquiry_error    = '';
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

                $inquiry_success = 'Thank you! Your inquiry has been logged for our team.';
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

require_once __DIR__ . '/includes/header.php';
?>

<main>
    <!-- About Banner -->
    <section class="page-banner">
        <div class="container">
            <span class="badge-pill badge-pill--uppercase">About FitMind &middot; UN SDG 4.1</span>
            <h1>Accessible Academic Revision for Cambridge Year 9</h1>
            <p>
                FiMi (FitMind) is an interactive e-learning and revision platform built in collaboration
                with subject teacher <strong>Ranjenii Subramaniam</strong> (International School) for
                Cambridge Lower Secondary Year 9 Business &amp; Commerce students.
            </p>
        </div>
    </section>

    <!-- Curriculum Tracks & Pedagogical Focus -->
    <section class="features-section">
        <div class="container">
            <div class="section-header-row">
                <h2>Curriculum Scope &amp; Learning Pillars</h2>
                <span class="badge-pill badge-pill--success">Teacher-Vetted Content</span>
            </div>

            <div class="card-grid-3">
                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect>
                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path>
                        </svg>
                    </div>
                    <h3>Cambridge Business Studies</h3>
                    <p>Covers enterprise, business factor inputs, primary and secondary market research, and decision-making fundamentals.</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="21" r="1"></circle>
                            <circle cx="20" cy="21" r="1"></circle>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                        </svg>
                    </div>
                    <h3>Cambridge Commerce</h3>
                    <p>Explores production and trade chains, tertiary sector services, retail distribution, and commercial institutions.</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        </svg>
                    </div>
                    <h3>Auditable Mastery Tracking</h3>
                    <p>Every quiz attempt is scored server-side with itemized teacher rationales and downloadable FPDF progress dossiers.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- Project Team & Support Form -->
    <section class="contact-section">
        <div class="container contact-grid">
            <div>
                <span class="eyebrow">Group B2-7 &middot; UTeM DITU3934</span>
                <h2>Development &amp; Academic Team</h2>
                <p>
                    Engineered by Year 2 Diploma in Computer Science students at Universiti Teknikal
                    Malaysia Melaka (UTeM) under the supervision of Ts. Azlianor binti Abdul Aziz.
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
                    <div class="alert alert-success" role="status">
                        <span><?php echo htmlspecialchars($inquiry_success, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <div id="inquiryErrorBox" class="alert alert-danger <?php echo $inquiry_error === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <span id="inquiryErrorText"><?php echo htmlspecialchars($inquiry_error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <form id="inquiryForm" action="about.php#contact-form" method="POST" novalidate>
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