<?php
require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/config/database.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (fimi_is_logged_in()) {
    header('Location: ' . (fimi_current_role() === 'Teacher' ? 'teacher/dashboard.php' : 'student/dashboard.php'));
    exit;
}

$csrf_token = fimi_csrf_token();
$page_title = 'Account Registration | FiMi (FitMind)';
$page_layout = 'auth';

$errors = [];
$full_name = '';
$email = '';
$role = 'Student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? 'Student';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $db_handle = $pdo ?? ($conn ?? null);

    if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = '[!] Invalid security token. Please refresh the page and try again.';
    } elseif ($full_name === '' || mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
        $errors[] = '[!] Please enter your full name (2 to 100 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        $errors[] = '[!] Please enter a valid email address.';
    } elseif (!in_array($role, ['Student', 'Teacher'], true)) {
        $errors[] = '[!] Please select a valid account role.';
    } elseif (strlen($password) < 8 || $password !== $confirm_password) {
        $errors[] = '[!] Password must be >= 8 characters and match confirmation.';
    } elseif (!$db_handle) {
        $errors[] = '[!] ' . ($db_error ?? 'Database connection handle is unavailable.');
    } else {
        $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => FIMI_BCRYPT_COST]);

        try {
            if ($db_handle instanceof PDO) {
                $ins = $db_handle->prepare(
                    'INSERT INTO user (full_name, email, password_hash, role, is_active)
                     VALUES (:name, :email, :hash, :role, 1)'
                );
                $ins->execute([
                    ':name' => $full_name,
                    ':email' => $email,
                    ':hash' => $password_hash,
                    ':role' => $role,
                ]);
                $new_uid = (int) $db_handle->lastInsertId();
            } elseif ($db_handle instanceof mysqli) {
                $ins = $db_handle->prepare(
                    'INSERT INTO user (full_name, email, password_hash, role, is_active)
                     VALUES (?, ?, ?, ?, 1)'
                );
                $ins->bind_param('ssss', $full_name, $email, $password_hash, $role);
                $ins->execute();
                $new_uid = (int) $db_handle->insert_id;
                $ins->close();
            } else {
                throw new RuntimeException($db_error ?? 'No valid database handle.');
            }

            fimi_audit_log($db_handle, $new_uid, 'USER_REGISTER', 'user:' . $new_uid);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException | mysqli_sql_exception $e) {
            $dup_code = ($e instanceof PDOException) ? (int) ($e->errorInfo[1] ?? 0) : (int) $e->getCode();
            if ($dup_code === 1062) {
                $errors[] = '[!] An account with this email address already exists.';
            } else {
                error_log('[FiMi Register Error] ' . $e->getMessage());
                $errors[] = '[!] Registration could not be completed. Please try again.';
            }
        } catch (Throwable $e) {
            error_log('[FiMi Register Error] ' . $e->getMessage());
            $errors[] = '[!] Registration could not be completed. Please try again.';
        }
    }
}

$error_msg = implode(' ', $errors);
require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-page-section">
    <div class="container auth-container-center">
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
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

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
                        value="<?php echo e($full_name); ?>"
                        required>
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
                        value="<?php echo e($email); ?>"
                        required>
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
                            required>
                        <button type="button" class="toggle-password" data-target="#password" aria-label="Show password" aria-pressed="false">
                            <svg class="icon-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                            <svg class="icon-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <div class="input-icon-wrap">
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            class="form-control <?php echo $error_msg !== '' ? 'is-invalid' : ''; ?>"
                            placeholder="Re-enter password"
                            minlength="8"
                            autocomplete="new-password"
                            required>
                        <button type="button" class="toggle-password" data-target="#confirm_password" aria-label="Show confirm password" aria-pressed="false">
                            <svg class="icon-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                            <svg class="icon-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <div id="registerErrorBox" class="alert alert-danger <?php echo $error_msg === '' ? 'is-hidden' : ''; ?>" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span id="registerErrorText"><?php echo e($error_msg); ?></span>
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