<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title  = 'FiMi (FitMind) | Cambridge Year 9 Revision in Business & Commerce';
$page_layout = 'public';
$active_nav  = 'home';

$is_logged_in = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$user_role    = $_SESSION['role'] ?? '';

$inquiry_success  = (isset($_GET['inquiry']) && $_GET['inquiry'] === 'sent')
    ? 'Thank you! Your inquiry has been received by the FiMi team.'
    : '';
$inquiry_error    = '';
$old_sender_name  = $is_logged_in ? ($_SESSION['full_name'] ?? '') : '';
$old_sender_email = $is_logged_in ? ($_SESSION['email'] ?? '') : '';
$old_message      = '';

$subjects        = [];
$total_notes     = 0;
$total_questions = 0;

$db_config = __DIR__ . '/config/database.php';
$db_handle = null;

if (file_exists($db_config)) {
    require_once $db_config;
    $db_handle = $pdo ?? ($conn ?? null);
}

// Handle Inquiry Submission (FR-14)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_inquiry'])) {
    $submitted_csrf   = $_POST['csrf_token'] ?? '';
    $old_sender_name  = trim($_POST['sender_name'] ?? '');
    $old_sender_email = trim($_POST['sender_email'] ?? '');
    $old_message      = trim($_POST['message'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $submitted_csrf)) {
        $inquiry_error = 'Invalid security token. Please refresh the page and try again.';
    } elseif ($old_sender_name === '' || mb_strlen($old_sender_name) > 100) {
        $inquiry_error = 'Please enter your full name (max 100 characters).';
    } elseif (!filter_var($old_sender_email, FILTER_VALIDATE_EMAIL) || mb_strlen($old_sender_email) > 100) {
        $inquiry_error = 'Please provide a valid email address.';
    } elseif (mb_strlen($old_message) < 5) {
        $inquiry_error = 'Please enter an inquiry message (at least 5 characters).';
    } elseif (!$db_handle) {
        $inquiry_error = 'Database connection is unavailable. Please try again later.';
    } else {
        $session_uid = $is_logged_in ? (int) $_SESSION['user_id'] : null;
        $ip_address  = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);

        try {
            $new_inquiry_id = 0;

            if ($db_handle instanceof PDO) {
                $stmt = $db_handle->prepare(
                    'INSERT INTO inquiry (user_id, sender_name, sender_email, message)
                     VALUES (:uid, :name, :email, :msg)'
                );
                $stmt->execute([
                    ':uid'   => $session_uid,
                    ':name'  => $old_sender_name,
                    ':email' => $old_sender_email,
                    ':msg'   => $old_message,
                ]);
                $new_inquiry_id = (int) $db_handle->lastInsertId();

                $log_stmt = $db_handle->prepare(
                    'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                     VALUES (:uid, :action, :target, :ip)'
                );
                $log_stmt->execute([
                    ':uid'    => $session_uid,
                    ':action' => 'INQUIRY_SUBMIT',
                    ':target' => 'inquiry:' . $new_inquiry_id,
                    ':ip'     => $ip_address,
                ]);
            } elseif ($db_handle instanceof mysqli) {
                $stmt = $db_handle->prepare(
                    'INSERT INTO inquiry (user_id, sender_name, sender_email, message) VALUES (?, ?, ?, ?)'
                );
                $stmt->bind_param('isss', $session_uid, $old_sender_name, $old_sender_email, $old_message);
                $stmt->execute();
                $new_inquiry_id = (int) $db_handle->insert_id;
                $stmt->close();

                $action   = 'INQUIRY_SUBMIT';
                $target   = 'inquiry:' . $new_inquiry_id;
                $log_stmt = $db_handle->prepare(
                    'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address) VALUES (?, ?, ?, ?)'
                );
                $log_stmt->bind_param('isss', $session_uid, $action, $target, $ip_address);
                $log_stmt->execute();
                $log_stmt->close();
            }

            header('Location: index.php?inquiry=sent#contact');
            exit;
        } catch (Throwable $e) {
            $inquiry_error = 'Unable to submit your inquiry right now. Please try again shortly.';
        }
    }
}

// Fetch live subjects and content counts from database
if ($db_handle) {
    $sql = 'SELECT s.subject_id, s.subject_name, s.curriculum_level, s.description,
                   COUNT(DISTINCT CASE WHEN rn.is_active = 1 THEN rn.note_id END) AS note_count,
                   COUNT(DISTINCT CASE WHEN qq.is_active = 1 THEN qq.question_id END) AS question_count
            FROM subject s
            LEFT JOIN revision_note rn ON rn.subject_id = s.subject_id
            LEFT JOIN quiz_question qq ON qq.subject_id = s.subject_id
            WHERE s.is_active = 1
            GROUP BY s.subject_id, s.subject_name, s.curriculum_level, s.description
            ORDER BY s.subject_id ASC';

    try {
        if ($db_handle instanceof PDO) {
            $stmt     = $db_handle->query($sql);
            $subjects = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } elseif ($db_handle instanceof mysqli) {
            $res = $db_handle->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $subjects[] = $row;
                }
                $res->free();
            }
        }

        foreach ($subjects as $sub) {
            $total_notes     += (int) $sub['note_count'];
            $total_questions += (int) $sub['question_count'];
        }
    } catch (Throwable $e) {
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
                    <a href="<?php echo htmlspecialchars($primary_cta_href, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-lg">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                            <polyline points="12 5 19 12 12 19"></polyline>
                        </svg>
                        <span><?php echo htmlspecialchars($primary_cta_label, ENT_QUOTES, 'UTF-8'); ?></span>
                    </a>
                    <a href="<?php echo htmlspecialchars($notes_target, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline btn-lg">
                        View Syllabus Notes
                    </a>
                </div>
            </div>

            <div class="hero-visual-frame" aria-label="Platform revision workflow highlight">
                <div class="hero-visual-card">
                    <div class="hero-visual-top">
                        <span class="badge-pill">
                            <?php echo htmlspecialchars($featured_subject['subject_name'] ?? 'Business & Commerce', ENT_QUOTES, 'UTF-8'); ?>
                        </span>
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
                            <span>Read (<?php echo (int) $total_notes; ?>)</span>
                        </div>
                        <div class="mini-pillar">
                            <span class="mini-pillar-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <polyline points="9 12 11 14 15 10"></polyline>
                                </svg>
                            </span>
                            <span>Practise (<?php echo (int) $total_questions; ?>)</span>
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
                    <p>Equal access to high-standard, teacher-vetted revision notes (<?php echo (int) $total_notes; ?> published units).</p>
                </article>

                <article class="feature-card">
                    <div class="icon-tile" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                    </div>
                    <h3>Real-time PHP Feedback</h3>
                    <p>Sub-second scoring across <?php echo (int) $total_questions; ?> MCQ items with conceptual rationales.</p>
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
                    <p>Downloadable Laporan Kemajuan Ulang Kaji progress dossiers powered by FPDF.</p>
                </article>
            </div>

            <!-- Live Active Curriculum Tracks from MySQL `subject` table -->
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
                                    <span class="badge-pill"><?php echo htmlspecialchars($sub['curriculum_level'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="curriculum-track-id">SB<?php echo str_pad((string) (int) $sub['subject_id'], 7, '0', STR_PAD_LEFT); ?></span>
                                </div>
                                <h3><?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                <p><?php echo htmlspecialchars($sub['description'] ?: 'Cambridge Lower Secondary Year 9 revision track.', ENT_QUOTES, 'UTF-8'); ?></p>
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
                        <p>No active curriculum subjects are published yet. Teachers can seed or activate subjects in the database.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- About & Contact Section -->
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
                    <div class="alert alert-success" role="status">
                        <span><?php echo htmlspecialchars($inquiry_success, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <div id="inquiryErrorBox" class="alert alert-danger <?php echo $inquiry_error === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <span id="inquiryErrorText"><?php echo htmlspecialchars($inquiry_error, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <form id="inquiryForm" action="index.php#contact" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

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