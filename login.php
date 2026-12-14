<?php
require_once __DIR__ . '/includes/auth_guard.php';

// Prevent caching of the login form
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Redirect already authenticated users to their role-specific portal
if (fimi_is_logged_in()) {
    $dest = (fimi_current_role() === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php';
    header('Location: ' . $dest);
    exit;
}

// Initialize CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title  = 'Portal Sign In | FiMi (FitMind)';
$page_layout = 'auth';

$error_msg   = '';
$success_msg = '';
$warning_msg = '';
$email       = '';

// Contextual status messages from redirects
if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $success_msg = 'You have been signed out securely.';
} elseif (isset($_GET['registered']) && $_GET['registered'] === '1') {
    $success_msg = 'Account created successfully. Please sign in below.';
}

if (isset($_GET['error'])) {
    if ($_GET['error'] === 'auth_required') {
        $warning_msg = 'Please sign in to access that portal.';
    } elseif ($_GET['error'] === 'unauthorized') {
        $warning_msg = 'Access denied: your account role does not have permission for that page.';
    } elseif ($_GET['error'] === 'session_expired') {
        $warning_msg = 'Your session expired. Please sign in again.';
    }
}

/**
 * Record authentication events to the immutable audit_log table (SDD Table 3.2.7).
 */
function fimi_record_login_audit($db_handle, ?int $user_id, string $action_type, ?string $target_entity): void
{
    $ip_address = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);

    try {
        if ($db_handle instanceof PDO) {
            $log_stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (:uid, :action, :target, :ip)'
            );
            $log_stmt->execute([
                ':uid'    => $user_id,
                ':action' => $action_type,
                ':target' => $target_entity,
                ':ip'     => $ip_address,
            ]);
        } elseif ($db_handle instanceof mysqli) {
            $log_stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (?, ?, ?, ?)'
            );
            $log_stmt->bind_param('isss', $user_id, $action_type, $target_entity, $ip_address);
            $log_stmt->execute();
            $log_stmt->close();
        }
    } catch (Throwable $e) {
        // Fail silently if audit_log table is not yet migrated so login remains resilient
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_csrf = $_POST['csrf_token'] ?? '';
    $email          = trim($_POST['email'] ?? '');
    $password       = $_POST['password'] ?? '';

    $lockout_until = (int) ($_SESSION['login_lockout_until'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $submitted_csrf)) {
        $error_msg = '[!] Invalid security token. Please refresh the page and try again.';
    } elseif ($lockout_until > time()) {
        $remaining = $lockout_until - time();
        $error_msg = '[!] Too many failed login attempts. Please wait ' . $remaining . ' seconds before trying again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100 || $password === '') {
        $error_msg = '[!] Please enter a valid email address and your password.';
    } else {
        $db_config = __DIR__ . '/config/database.php';

        if (!file_exists($db_config)) {
            $error_msg = '[!] Database configuration file (config/database.php) is missing.';
        } else {
            require_once $db_config;
            $db_handle = $pdo ?? ($conn ?? null);

            try {
                $user_row = null;

                if ($db_handle instanceof PDO) {
                    $stmt = $db_handle->prepare(
                        'SELECT user_id, full_name, email, password_hash, role, is_active
                         FROM user
                         WHERE email = :email
                         LIMIT 1'
                    );
                    $stmt->execute([':email' => $email]);
                    $user_row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif ($db_handle instanceof mysqli) {
                    $stmt = $db_handle->prepare(
                        'SELECT user_id, full_name, email, password_hash, role, is_active
                         FROM user
                         WHERE email = ?
                         LIMIT 1'
                    );
                    $stmt->bind_param('s', $email);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $user_row = $res ? ($res->fetch_assoc() ?: null) : null;
                    $stmt->close();
                } else {
                    throw new RuntimeException('No valid PDO or MySQLi database handle found.');
                }

                if (!$user_row || !password_verify($password, $user_row['password_hash'])) {
                    // Track failed attempts for basic brute-force mitigation
                    $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
                    $_SESSION['login_attempts'] = $attempts;
                    if ($attempts >= 5) {
                        $_SESSION['login_lockout_until'] = time() + 60;
                        $_SESSION['login_attempts'] = 0;
                    }

                    $target = mb_substr('email:' . $email, 0, 50);
                    fimi_record_login_audit($db_handle, null, 'LOGIN_FAIL', $target);

                    $error_msg = '[!] Invalid email address or password.';
                } elseif ((int) $user_row['is_active'] !== 1) {
                    fimi_record_login_audit(
                        $db_handle,
                        (int) $user_row['user_id'],
                        'LOGIN_FAIL',
                        'user:' . (int) $user_row['user_id']
                    );
                    $error_msg = '[!] This account is deactivated. Please contact your teacher or administrator.';
                } else {
                    // Upgrade Bcrypt cost automatically if PHP defaults change
                    if (password_needs_rehash($user_row['password_hash'], PASSWORD_BCRYPT)) {
                        $new_hash = password_hash($password, PASSWORD_BCRYPT);
                        if ($db_handle instanceof PDO) {
                            $upd = $db_handle->prepare('UPDATE user SET password_hash = :hash WHERE user_id = :id');
                            $upd->execute([':hash' => $new_hash, ':id' => (int) $user_row['user_id']]);
                        } elseif ($db_handle instanceof mysqli) {
                            $upd = $db_handle->prepare('UPDATE user SET password_hash = ? WHERE user_id = ?');
                            $uid = (int) $user_row['user_id'];
                            $upd->bind_param('si', $new_hash, $uid);
                            $upd->execute();
                            $upd->close();
                        }
                    }

                    // Regenerate session ID to prevent session fixation (NFR-01)
                    session_regenerate_id(true);
                    unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until']);

                    $_SESSION['user_id']      = (int) $user_row['user_id'];
                    $_SESSION['full_name']    = $user_row['full_name'];
                    $_SESSION['email']        = $user_row['email'];
                    $_SESSION['role']         = $user_row['role'];
                    $_SESSION['logged_in_at'] = time();
                    $_SESSION['csrf_token']   = bin2hex(random_bytes(32));

                    fimi_record_login_audit(
                        $db_handle,
                        (int) $user_row['user_id'],
                        'LOGIN_SUCCESS',
                        'user:' . (int) $user_row['user_id']
                    );

                    $dest = ($user_row['role'] === 'Teacher')
                        ? 'teacher/dashboard.php'
                        : 'student/dashboard.php';
                    header('Location: ' . $dest);
                    exit;
                }
            } catch (Throwable $e) {
                $error_msg = '[!] Authentication service error. Please verify the database connection.';
            }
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
            <p class="auth-subtitle">Sign in with your registered FiMi student or teacher account.</p>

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
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label for="login_email" class="form-label">Email Address</label>
                    <input
                        type="email"
                        id="login_email"
                        name="email"
                        class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                        placeholder="user@internationalsch.edu"
                        maxlength="100"
                        autocomplete="email"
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
                            autocomplete="current-password"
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