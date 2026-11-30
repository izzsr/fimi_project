<?php
require_once __DIR__ . '/includes/auth_guard.php';

// Redirect already authenticated users to their respective dashboard
if (fimi_is_logged_in()) {
    $dest = (fimi_current_role() === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php';
    header('Location: ' . $dest);
    exit;
}

$page_title  = 'Account Login | FiMi (FitMind)';
$page_layout = 'auth';

$error_msg   = '';
$success_msg = '';
$warning_msg = '';
$email       = '';

// Contextual feedback banners from logout.php or auth_guard.php
if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $success_msg = 'You have been logged out securely.';
} elseif (isset($_GET['error'])) {
    if ($_GET['error'] === 'auth_required') {
        $warning_msg = 'Please sign in to access that portal.';
    } elseif ($_GET['error'] === 'unauthorized') {
        $warning_msg = 'Access denied: your account role cannot view that page.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error_msg = '[!] Please enter a valid email address and your password.';
    } else {
        $db_config = __DIR__ . '/config/database.php';
        if (file_exists($db_config)) {
            require_once $db_config;

            try {
                $user_row = null;

                if (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare(
                        'SELECT user_id, full_name, email, password_hash, role
                         FROM user
                         WHERE email = :email AND is_active = 1
                         LIMIT 1'
                    );
                    $stmt->execute([':email' => $email]);
                    $user_row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif (isset($conn) && $conn instanceof mysqli) {
                    $stmt = $conn->prepare(
                        'SELECT user_id, full_name, email, password_hash, role
                         FROM user
                         WHERE email = ? AND is_active = 1
                         LIMIT 1'
                    );
                    $stmt->bind_param('s', $email);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $user_row = $res ? ($res->fetch_assoc() ?: null) : null;
                    $stmt->close();
                }

                if ($user_row && password_verify($password, $user_row['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = (int) $user_row['user_id'];
                    $_SESSION['full_name'] = $user_row['full_name'];
                    $_SESSION['email']     = $user_row['email'];
                    $_SESSION['role']      = $user_row['role'];

                    $dest = ($user_row['role'] === 'Teacher')
                        ? 'teacher/dashboard.php'
                        : 'student/dashboard.php';
                    header('Location: ' . $dest);
                    exit;
                } else {
                    $error_msg = '[!] Invalid email address or password.';
                }
            } catch (Throwable $e) {
                $error_msg = '[!] Unable to sign in right now. Please try again.';
            }
        } else {
            $error_msg = '[!] Database connection not configured yet (config/database.php). Use the demo links below.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-page-section">
    <div class="container" style="display:flex; flex-direction:column; align-items:center;">
        <article class="auth-card">
            <div class="icon-tile" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                    <polyline points="10 17 15 12 10 7"></polyline>
                    <line x1="15" y1="12" x2="3" y2="12"></line>
                </svg>
            </div>

            <h1 class="auth-card-title">Portal Sign In</h1>
            <div class="auth-title-bar" aria-hidden="true"></div>
            <p class="auth-subtitle">Access your Cambridge Year 9 Business &amp; Commerce workspace.</p>

            <?php if ($success_msg !== ''): ?>
                <div class="alert alert-success" role="status">
                    <span><?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($warning_msg !== ''): ?>
                <div class="alert alert-warning" role="alert">
                    <span><?php echo htmlspecialchars($warning_msg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <form id="loginForm" action="login.php" method="POST" novalidate>
                <div class="form-group">
                    <label for="login_email" class="form-label">Email Address</label>
                    <input
                        type="email"
                        id="login_email"
                        name="email"
                        class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                        placeholder="user@internationalsch.edu"
                        maxlength="100"
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                        required>
                </div>

                <div class="form-group">
                    <label for="login_password" class="form-label">Password</label>
                    <div class="input-icon-wrap">
                        <input
                            type="password"
                            id="login_password"
                            name="password"
                            class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                            placeholder="Enter your password"
                            required>
                        <button type="button" class="toggle-password" data-target="#login_password" aria-label="Toggle password visibility">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <div id="loginErrorBox" class="alert alert-danger <?php echo $error_msg === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span id="loginErrorText"><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Sign In</button>
            </form>

            <!-- Demo Quick Access (Week 10 Pitch Click-Through) -->
            <div class="demo-access-box">
                <span class="demo-access-label">Demo Quick Access (UI Walkthrough)</span>
                <div class="demo-btn-grid">
                    <a href="student/dashboard.php" class="btn btn-outline">
                        <span>Student Dashboard</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="teacher/dashboard.php" class="btn btn-outline">
                        <span>Teacher Dashboard</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            <p class="auth-footer-link">
                <a href="register.php">New to FiMi? Create an Account</a>
            </p>
        </article>

        <div class="auth-tagline">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                <polyline points="9 12 11 14 15 10"></polyline>
            </svg>
            <span>Focused revision. Meaningful progress.</span>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>