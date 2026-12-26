<?php

/**
 * FiMi (FitMind) - Hardened Session, CSRF, Audit & RBAC Middleware
 * Aligned with DITU3934 Lecture 10 (Slides 5, 7, 8, 10, 12, 14) & Lab 10 (SEC-01/SEC-02)
 */

date_default_timezone_set('Asia/Kuala_Lumpur');
require_once __DIR__ . '/functions.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (!defined('FIMI_SESSION_TIMEOUT')) {
    define('FIMI_SESSION_TIMEOUT', 1800); // 30 minutes idle timeout
}
if (!defined('FIMI_BCRYPT_COST')) {
    define('FIMI_BCRYPT_COST', 12); // Lecture 10 Slide 7-8 adaptive work factor
}
if (!defined('FIMI_MAX_LOGIN_FAILS')) {
    define('FIMI_MAX_LOGIN_FAILS', 5); // Lecture 10 Slide 14: 5 fails per 15 mins
}

if (session_status() === PHP_SESSION_NONE) {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == '443');

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function fimi_base_path(): string
{
    $current_dir = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    return in_array($current_dir, ['student', 'teacher', 'status', 'api'], true) ? '../' : './';
}

function fimi_current_user_id(): int
{
    return !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
}

function fimi_current_role(): string
{
    return $_SESSION['role'] ?? '';
}

function fimi_current_user_agent(): string
{
    return substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
}

function fimi_is_logged_in(): bool
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        return false;
    }
    if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > FIMI_SESSION_TIMEOUT) {
        return false;
    }
    if (isset($_SESSION['user_agent']) && $_SESSION['user_agent'] !== fimi_current_user_agent()) {
        return false;
    }
    return true;
}

function fimi_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function fimi_verify_csrf(?string $submitted_token): bool
{
    if ($submitted_token === null || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted_token);
}

function fimi_clear_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function fimi_audit_log($db_handle, ?int $user_id, string $action_type, ?string $target_entity = null): void
{
    if (!$db_handle) {
        $db_handle = $GLOBALS['pdo'] ?? ($GLOBALS['conn'] ?? null);
    }
    if (!$db_handle) {
        return;
    }

    $ip_address = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    $action = substr($action_type, 0, 60);
    $target = $target_entity !== null ? substr($target_entity, 0, 50) : null;

    try {
        if ($db_handle instanceof PDO) {
            $stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (:uid, :action, :target, :ip)'
            );
            $stmt->execute([
                ':uid' => $user_id,
                ':action' => $action,
                ':target' => $target,
                ':ip' => $ip_address,
            ]);
        } elseif ($db_handle instanceof mysqli) {
            $stmt = $db_handle->prepare(
                'INSERT INTO audit_log (user_id, action_type, target_entity, ip_address)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('isss', $user_id, $action, $target, $ip_address);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        error_log('[FiMi Audit Log Error] ' . $e->getMessage());
    }
}

/**
 * DB-backed 15-minute brute-force check using immutable audit_log (Lecture 10 Slide 14).
 */
function fimi_is_login_locked($db_handle, string $email): bool
{
    if (!($db_handle instanceof PDO)) {
        return false;
    }

    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    $target = substr('email:' . strtolower($email), 0, 50);

    try {
        $stmt = $db_handle->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN target_entity = :target THEN 1 ELSE 0 END), 0) AS email_fails,
                COALESCE(SUM(CASE WHEN ip_address = :ip THEN 1 ELSE 0 END), 0) AS ip_fails
             FROM audit_log
             WHERE action_type = 'LOGIN_FAIL'
               AND created_at >= (NOW() - INTERVAL 15 MINUTE)"
        );
        $stmt->execute([':target' => $target, ':ip' => $ip]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $email_fails = (int) ($row['email_fails'] ?? 0);
        $ip_fails = (int) ($row['ip_fails'] ?? 0);

        return ($email_fails >= FIMI_MAX_LOGIN_FAILS || $ip_fails >= (FIMI_MAX_LOGIN_FAILS * 2));
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Render an HTTP 403 Forbidden page for cross-role ACL denials (Lecture 10 Slide 12 & Lab 10 SEC-02).
 */
function fimi_render_forbidden(string $base): void
{
    http_response_code(403);
    $own_dash = (fimi_current_role() === 'Teacher')
        ? $base . 'teacher/dashboard.php'
        : $base . 'student/dashboard.php';

    $page_title = '403 Forbidden | FiMi (FitMind)';
    $page_layout = (fimi_current_role() === 'Teacher') ? 'teacher' : 'student';
    require_once __DIR__ . '/header.php';
?>
    <main class="auth-page-section">
        <div class="container" style="display:flex; justify-content:center;">
            <article class="auth-card" style="text-align:center;">
                <span class="badge-pill badge-pill--danger badge-pill--uppercase" style="margin-bottom:1rem;">HTTP 403 &middot; Forbidden</span>
                <h1 class="auth-card-title">Access Denied</h1>
                <div class="auth-title-bar" style="margin-left:auto; margin-right:auto;"></div>
                <p class="auth-subtitle">
                    Your account role (<strong><?php echo e(fimi_current_role()); ?></strong>) does not have
                    permission to access this resource. This attempt has been recorded in the security audit log.
                </p>
                <a href="<?php echo e($own_dash); ?>" class="btn btn-primary btn-lg btn-block">Return to My Dashboard</a>
            </article>
        </div>
    </main>
<?php
    require_once __DIR__ . '/footer.php';
    exit;
}

/**
 * Enforce AuthN (302 -> login.php) and AuthZ/RBAC (403 Forbidden + audit_log).
 */
function fimi_require_auth(string $required_role = '', bool $expect_json = false): void
{
    $base = fimi_base_path();

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    // Gate 1: Authenticate
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        if ($expect_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Authentication required.']);
            exit;
        }
        header('Location: ' . $base . 'login.php?error=auth_required');
        exit;
    }

    // Idle timeout check
    if (!empty($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > FIMI_SESSION_TIMEOUT) {
        fimi_clear_session();
        if ($expect_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Session expired.']);
            exit;
        }
        header('Location: ' . $base . 'login.php?error=session_expired');
        exit;
    }

    // User-Agent hijack mitigation (Lecture 10 Slide 10)
    if (isset($_SESSION['user_agent']) && $_SESSION['user_agent'] !== fimi_current_user_agent()) {
        $db_handle = $GLOBALS['pdo'] ?? ($GLOBALS['conn'] ?? null);
        fimi_audit_log($db_handle, (int) $_SESSION['user_id'], 'SESSION_UA_MISMATCH', 'user:' . (int) $_SESSION['user_id']);
        fimi_clear_session();
        if ($expect_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Session invalidated.']);
            exit;
        }
        header('Location: ' . $base . 'login.php?error=session_expired');
        exit;
    }

    // Live DB account check
    $uid = (int) $_SESSION['user_id'];
    $db_handle = $GLOBALS['pdo'] ?? ($GLOBALS['conn'] ?? null);

    if ($db_handle instanceof PDO) {
        try {
            $stmt = $db_handle->prepare('SELECT role, full_name, is_active FROM user WHERE user_id = :uid LIMIT 1');
            $stmt->execute([':uid' => $uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || (int) $row['is_active'] !== 1) {
                fimi_audit_log($db_handle, $uid, 'SESSION_REVOKED', 'user:' . $uid);
                fimi_clear_session();
                if ($expect_json) {
                    http_response_code(401);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['error' => 'Account inactive.']);
                    exit;
                }
                header('Location: ' . $base . 'login.php?error=auth_required');
                exit;
            }

            $_SESSION['role'] = $row['role'];
            $_SESSION['full_name'] = $row['full_name'];
        } catch (Throwable $e) {
            error_log('[FiMi Auth Check Error] ' . $e->getMessage());
        }
    }

    // Gate 2: Authorize Role (ACL)
    if ($required_role !== '' && fimi_current_role() !== $required_role) {
        $script_name = basename($_SERVER['SCRIPT_NAME'] ?? 'unknown');
        fimi_audit_log($db_handle, $uid, 'RBAC_DENIED', substr('page:' . $script_name, 0, 50));

        if ($expect_json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Forbidden: insufficient role permissions.']);
            exit;
        }
        fimi_render_forbidden($base);
    }

    $_SESSION['last_activity'] = time();
}
