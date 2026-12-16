<?php
require_once __DIR__ . '/includes/auth_guard.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (fimi_is_logged_in()) {
    $dest = (fimi_current_role() === 'Teacher') ? 'teacher/dashboard.php' : 'student/dashboard.php';
    header('Location: ' . $dest);
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page_title  = 'Account Registration | FiMi (FitMind)';
$page_layout = 'auth';

$error_msg = '';
$full_name = '';
$email     = '';
$role      = 'Student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_csrf   = $_POST['csrf_token'] ?? '';
    $full_name        = trim($_POST['full_name'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $role             = $_POST['role'] ?? 'Student';
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $submitted_csrf)) {
        $error_msg = '[!] Invalid security token. Please refresh the page and try again.';
    } elseif ($full_name === '' || mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
        $error_msg = '[!] Please enter your full name (2 to 100 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        $error_msg = '[!] Please enter a valid email address.';
    } elseif (!in_array($role, ['Student', 'Teacher'], true)) {
        $error_msg = '[!] Please select a valid account role.';
    } elseif (strlen($password) < 8 || $password !== $confirm_password) {
        $error_msg = '[!] Password must be >= 8 characters and match confirmation.';
    } else {
        $db_config = __DIR__ . '/config/database.php';

        if (!file_exists($db_config)) {
            $error_msg = '[!] Database configuration (config/database.php) is missing.';
        } else {
            require_once $db_config;
            $db_handle     = $pdo ?? ($conn ?? null);
            $password_hash = password_hash($password, PASSWORD_BCRYPT);
            $ip_address    = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);

            try {
                if ($db_handle instanceof PDO) {
                    $check = $db_handle->prepare('SELECT user_id FROM user WHERE email = :email LIMIT 1');
                    $check->execute([':email' => $email]);

                    if ($check->fetch()) {
                        $error_msg = '[!] An account with this email address already exists.';
                    } else {
                        $ins = $db_handle->prepare(
                            'INSERT INTO user (full_name, email, password_hash, role, is_active)
                             VALUES (:name, :email, :hash, :role, 1)'
                        );
                        $ins->execute([
                            ':name'  => $full_name,
                            ':email' => $email,
                            ':hash'  => $password_hash,
                            ':role'  => $role,
                        ]);

                        $new_uid = (int) $db_handle->lastInsertId();
                        $log     = $db_handle->prepare(
                            'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                             VALUES (:uid, :action, :target, :ip)'
                        );
                        $log->execute([
                            ':uid'    => $new_uid,
                            ':action' => 'USER_REGISTER',
                            ':target' => 'user:' . $new_uid,
                            ':ip'     => $ip_address,
                        ]);

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        header('Location: login.php?registered=1');
                        exit;
                    }
                } elseif ($db_handle instanceof mysqli) {
                    $check = $db_handle->prepare('SELECT user_id FROM user WHERE email = ? LIMIT 1');
                    $check->bind_param('s', $email);
                    $check->execute();
                    $check->store_result();

                    if ($check->num_rows > 0) {
                        $error_msg = '[!] An account with this email address already exists.';
                        $check->close();
                    } else {
                        $check->close();
                        $ins = $db_handle->prepare(
                            'INSERT INTO user (full_name, email, password_hash, role, is_active)
                             VALUES (?, ?, ?, ?, 1)'
                        );
                        $ins->bind_param('ssss', $full_name, $email, $password_hash, $role);
                        $ins->execute();
                        $new_uid = (int) $db_handle->insert_id;
                        $ins->close();

                        $action = 'USER_REGISTER';
                        $target = 'user:' . $new_uid;
                        $log    = $db_handle->prepare(
                            'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address) VALUES (?, ?, ?, ?)'
                        );
                        $log->bind_param('isss', $new_uid, $action, $target, $ip_address);
                        $log->execute();
                        $log->close();

                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        header('Location: login.php?registered=1');
                        exit;
                    }
                } else {
                    $error_msg = '[!] Database connection handle is unavailable.';
                }
            } catch (Throwable $e) {
                $error_msg = '[!] Registration could not be completed. Please try again.';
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
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="4"></circle>
                    <line x1="20" y1="8" x2="20" y2="14"></line>
                    <line x1="23" y1="11" x2="17" y2="11"></line>
                </svg>
            </div>

            <h1 class="auth-card-title">Account Registration</h1>
            <div class="auth-title-bar" aria-hidden="true"></div>
            <p class="auth-subtitle">Your next chapter of learning starts here.</p>

            <form id="registerForm" action="register.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label for="full_name" class="form-label">Full Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        class="form-control"
                        placeholder="e.g. Lingeshevaran A/L Vejanthern"
                        maxlength="100"
                        autocomplete="name"
                        value="<?php echo htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8'); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="student@internationalsch.edu"
                        maxlength="100"
                        autocomplete="email"
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <span class="form-label">Account Role</span>
                    <div class="role-selector-grid">
                        <label class="role-option">
                            <input type="radio" name="role" value="Student" <?php echo $role === 'Student' ? 'checked' : ''; ?>>
                            <span class="role-card">
                                <span class="role-radio-dot" aria-hidden="true"></span>
                                <span>Student</span>
                            </span>
                        </label>
                        <label class="role-option">
                            <input type="radio" name="role" value="Teacher" <?php echo $role === 'Teacher' ? 'checked' : ''; ?>>
                            <span class="role-card">
                                <span class="role-radio-dot" aria-hidden="true"></span>
                                <span>Teacher</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-icon-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                            placeholder="Minimum 8 characters"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="toggle-password" data-target="#password" aria-label="Toggle password visibility">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                        placeholder="Re-enter password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div id="registerErrorBox" class="alert alert-danger <?php echo $error_msg === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span id="registerErrorText"><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Create Account</button>
            </form>

            <p class="auth-footer-link">
                <a href="login.php">Already registered? Login Here</a>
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