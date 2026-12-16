<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title  = 'About FiMi (FitMind) | Quality Education & Project Team';
$page_layout = 'public';
$active_nav  = 'about';

$is_logged_in = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);

$inquiry_success  = (isset($_GET['inquiry']) && $_GET['inquiry'] === 'sent')
    ? 'Thank you! Your inquiry has been logged for our team.'
    : '';
$inquiry_error    = '';
$old_sender_name  = $is_logged_in ? ($_SESSION['full_name'] ?? '') : '';
$old_sender_email = $is_logged_in ? ($_SESSION['email'] ?? '') : '';
$old_message      = '';

$subjects       = [];
$platform_stats = [
    'students'  => 0,
    'notes'     => 0,
    'questions' => 0,
    'attempts'  => 0,
];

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

            header('Location: about.php?inquiry=sent#contact-form');
            exit;
        } catch (Throwable $e) {
            $inquiry_error = 'Unable to submit your inquiry right now. Please try again shortly.';
        }
    }
}

// Fetch live curriculum tracks and platform totals
if ($db_handle) {
    $subj_sql = 'SELECT s.subject_id, s.subject_name, s.curriculum_level, s.description,
                        COUNT(DISTINCT CASE WHEN rn.is_active = 1 THEN rn.note_id END) AS note_count,
                        COUNT(DISTINCT CASE WHEN qq.is_active = 1 THEN qq.question_id END) AS question_count
                 FROM subject s
                 LEFT JOIN revision_note rn ON rn.subject_id = s.subject_id
                 LEFT JOIN quiz_question qq ON qq.subject_id = s.subject_id
                 WHERE s.is_active = 1
                 GROUP BY s.subject_id, s.subject_name, s.curriculum_level, s.description
                 ORDER BY s.subject_id ASC';

    $stat_sql = "SELECT
                    (SELECT COUNT(*) FROM user WHERE role = 'Student' AND is_active = 1) AS total_students,
                    (SELECT COUNT(*) FROM revision_note WHERE is_active = 1) AS total_notes,
                    (SELECT COUNT(*) FROM quiz_question WHERE is_active = 1) AS total_questions,
                    (SELECT COUNT(*) FROM quiz_attempt) AS total_attempts";

    try {
        if ($db_handle instanceof PDO) {
            $s_stmt   = $db_handle->query($subj_sql);
            $subjects = $s_stmt ? $s_stmt->fetchAll(PDO::FETCH_ASSOC) : [];

            $st_stmt = $db_handle->query($stat_sql);
            $st_row  = $st_stmt ? $st_stmt->fetch(PDO::FETCH_ASSOC) : null;
            if ($st_row) {
                $platform_stats = [
                    'students'  => (int) $st_row['total_students'],
                    'notes'     => (int) $st_row['total_notes'],
                    'questions' => (int) $st_row['total_questions'],
                    'attempts'  => (int) $st_row['total_attempts'],
                ];
            }
        } elseif ($db_handle instanceof mysqli) {
            if ($s_res = $db_handle->query($subj_sql)) {
                while ($row = $s_res->fetch_assoc()) {
                    $subjects[] = $row;
                }
                $s_res->free();
            }
            if ($st_res = $db_handle->query($stat_sql)) {
                if ($st_row = $st_res->fetch_assoc()) {
                    $platform_stats = [
                        'students'  => (int) $st_row['total_students'],
                        'notes'     => (int) $st_row['total_notes'],
                        'questions' => (int) $st_row['total_questions'],
                        'attempts'  => (int) $st_row['total_attempts'],
                    ];
                }
                $st_res->free();
            }
        }
    } catch (Throwable $e) {
        $subjects = [];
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

            <!-- Live Platform Footprint Strip -->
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

    <!-- Dynamic Curriculum Scope from Database -->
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
                            <h3><?php echo htmlspecialchars($sub['subject_name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p><?php echo htmlspecialchars($sub['description'] ?: 'Aligned with ' . $sub['curriculum_level'] . ' syllabus objectives.', ENT_QUOTES, 'UTF-8'); ?></p>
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