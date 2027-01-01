<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Admin');

$admin_id = fimi_current_user_id();
$allowed_roles = ['Student', 'Teacher', 'Admin'];

$flash_success = '';
$flash_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $target_id = (int) ($_POST['user_id'] ?? 0);

    if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
        $flash_error = 'Security token validation failed. Please refresh and try again.';
    } elseif ($target_id <= 0 || !$pdo instanceof PDO) {
        $flash_error = 'Invalid account selected.';
    } else {
        try {
            $u_stmt = $pdo->prepare(
                'SELECT user_id, full_name, role, is_active FROM user WHERE user_id = :uid LIMIT 1'
            );
            $u_stmt->execute([':uid' => $target_id]);
            $target_user = $u_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$target_user) {
                $flash_error = 'User account not found.';
            } elseif ($action === 'update_role') {
                $new_role = trim((string) ($_POST['new_role'] ?? ''));

                if (!in_array($new_role, $allowed_roles, true)) {
                    $flash_error = 'Invalid role selected.';
                } elseif ($target_id === $admin_id && $new_role !== 'Admin') {
                    $flash_error = 'You cannot remove your own Admin role while signed in.';
                } else {
                    $active_admins = (int) $pdo->query(
                        "SELECT COUNT(*) FROM user WHERE role = 'Admin' AND is_active = 1"
                    )->fetchColumn();

                    if ($target_user['role'] === 'Admin' && (int) $target_user['is_active'] === 1 && $new_role !== 'Admin' && $active_admins <= 1) {
                        $flash_error = 'Cannot demote the last active Administrator account.';
                    } elseif ($target_user['role'] === $new_role) {
                        $flash_success = e($target_user['full_name']) . ' already has the ' . $new_role . ' role.';
                    } else {
                        $upd = $pdo->prepare('UPDATE user SET role = :role WHERE user_id = :uid');
                        $upd->execute([':role' => $new_role, ':uid' => $target_id]);
                        fimi_audit_log($pdo, $admin_id, 'USER_ROLE_UPDATE', 'user:' . $target_id . '->' . $new_role);
                        $flash_success = 'Updated ' . $target_user['full_name'] . ' from ' . $target_user['role'] . ' to ' . $new_role . '.';
                    }
                }
            } elseif ($action === 'toggle_status') {
                $new_status = ((int) $target_user['is_active'] === 1) ? 0 : 1;

                if ($target_id === $admin_id && $new_status === 0) {
                    $flash_error = 'You cannot deactivate your own active Admin account.';
                } else {
                    $active_admins = (int) $pdo->query(
                        "SELECT COUNT(*) FROM user WHERE role = 'Admin' AND is_active = 1"
                    )->fetchColumn();

                    if ($target_user['role'] === 'Admin' && $new_status === 0 && $active_admins <= 1) {
                        $flash_error = 'Cannot deactivate the last active Administrator account.';
                    } else {
                        $upd = $pdo->prepare('UPDATE user SET is_active = :st WHERE user_id = :uid');
                        $upd->execute([':st' => $new_status, ':uid' => $target_id]);
                        $state_label = $new_status === 1 ? 'ACTIVE' : 'INACTIVE';
                        fimi_audit_log($pdo, $admin_id, 'USER_STATUS_UPDATE', 'user:' . $target_id . '->' . $state_label);
                        $flash_success = $target_user['full_name'] . ' is now ' . ($new_status === 1 ? 'Active' : 'Inactive') . '.';
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[FiMi Admin Manage Users Error] ' . $e->getMessage());
            $flash_error = 'Unable to update user account right now.';
        }
    }
}

$role_filter = $_GET['role'] ?? 'all';
if (!in_array($role_filter, ['all', 'Student', 'Teacher', 'Admin'], true)) {
    $role_filter = 'all';
}
$keyword = trim($_GET['q'] ?? '');
$requested_page = max(1, (int) ($_GET['page'] ?? 1));

$total_rows = 0;
$users = [];
$pagination = fimi_paginate(0, 15, 1);

if ($pdo instanceof PDO) {
    try {
        $total_rows = fimi_count_users_list($pdo, $role_filter, $keyword);
        $pagination = fimi_paginate($total_rows, 15, $requested_page);
        $users = fimi_get_users_list($pdo, $role_filter, $keyword, $pagination['per_page'], $pagination['offset']);
    } catch (Throwable $e) {
        error_log('[FiMi Admin Users Query Error] ' . $e->getMessage());
    }
}

$page_title = 'Manage Users & Roles | FiMi (FitMind)';
$page_layout = 'admin';
$active_nav = 'users';
$csrf_token = fimi_csrf_token();
require_once __DIR__ . '/../includes/header.php';
?>

<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <div class="portal-page-header">
            <div>
                <span class="section-eyebrow">Admin Workstation</span>
                <h1>Manage Users &amp; Roles</h1>
                <p>Promote accounts to Teacher or Admin, or deactivate inactive accounts securely. Every change is logged.</p>
            </div>
            <a href="dashboard.php" class="btn btn-outline">Back to Overview</a>
        </div>

        <?php if ($flash_success !== ''): ?>
            <div class="alert alert-success" role="status" aria-live="polite"><?php echo e($flash_success); ?></div>
        <?php endif; ?>
        <?php if ($flash_error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?php echo e($flash_error); ?></div>
        <?php endif; ?>

        <section class="panel-card" aria-labelledby="userDirectoryHeading">
            <form method="GET" action="manage_users.php" class="filter-bar" role="search" aria-label="Filter users">
                <div class="form-group">
                    <label for="userSearch" class="form-label">Search Name or Email</label>
                    <input type="search" id="userSearch" name="q" class="form-control" placeholder="e.g. Ranjenii or student@..." value="<?php echo e($keyword); ?>">
                </div>
                <div class="form-group">
                    <label for="roleFilter" class="form-label">Filter by Role</label>
                    <select id="roleFilter" name="role" class="form-control">
                        <option value="all" <?php echo $role_filter === 'all' ? 'selected' : ''; ?>>All Roles</option>
                        <option value="Student" <?php echo $role_filter === 'Student' ? 'selected' : ''; ?>>Student</option>
                        <option value="Teacher" <?php echo $role_filter === 'Teacher' ? 'selected' : ''; ?>>Teacher</option>
                        <option value="Admin" <?php echo $role_filter === 'Admin' ? 'selected' : ''; ?>>Admin</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
                <?php if ($keyword !== '' || $role_filter !== 'all'): ?>
                    <a href="manage_users.php" class="btn btn-outline btn-sm">Reset</a>
                <?php endif; ?>
            </form>

            <div class="panel-header">
                <h2 id="userDirectoryHeading" class="panel-title">Account Directory</h2>
                <span class="badge-pill"><?php echo (int) $total_rows; ?> account(s)</span>
            </div>

            <?php if (!empty($users)): ?>
                <div class="table-scroll" role="region" aria-label="User accounts directory" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Registered user accounts with role assignment and activation controls</caption>
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Name &amp; Email</th>
                                <th scope="col">Current Role</th>
                                <th scope="col">Status</th>
                                <th scope="col">Change Role</th>
                                <th scope="col">Account Access</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u):
                                $uid = (int) $u['user_id'];
                                $u_code = fimi_format_code(fimi_role_prefix($u['role']), $uid);
                                $is_self = ($uid === $admin_id);
                                $is_active = ((int) $u['is_active'] === 1);
                                $role_badge = match ($u['role']) {
                                    'Admin' => 'badge-pill--warning',
                                    'Teacher' => 'badge-pill--teal',
                                    default => '',
                                };
                            ?>
                                <tr>
                                    <td class="td-mono"><?php echo e($u_code); ?></td>
                                    <td>
                                        <strong><?php echo e($u['full_name']); ?></strong>
                                        <?php if ($is_self): ?>
                                            <span class="badge-pill badge-pill--success" style="margin-left:0.35rem;">You</span>
                                        <?php endif; ?>
                                        <div class="td-muted"><?php echo e($u['email']); ?></div>
                                    </td>
                                    <td><span class="badge-pill <?php echo e($role_badge); ?>"><?php echo e($u['role']); ?></span></td>
                                    <td>
                                        <?php if ($is_active): ?>
                                            <span class="badge-pill badge-pill--success">Active</span>
                                        <?php else: ?>
                                            <span class="badge-pill badge-pill--danger">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" action="manage_users.php" class="role-inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                            <input type="hidden" name="action" value="update_role">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <label for="roleSelect-<?php echo $uid; ?>" class="sr-only">Role for <?php echo e($u['full_name']); ?></label>
                                            <select
                                                id="roleSelect-<?php echo $uid; ?>"
                                                name="new_role"
                                                class="form-control role-select"
                                                <?php echo $is_self ? 'disabled aria-disabled="true"' : ''; ?>>
                                                <?php foreach ($allowed_roles as $r): ?>
                                                    <option value="<?php echo e($r); ?>" <?php echo $u['role'] === $r ? 'selected' : ''; ?>><?php echo e($r); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button
                                                type="submit"
                                                class="btn btn-primary btn-xs"
                                                aria-label="Save role for <?php echo e($u['full_name']); ?>"
                                                <?php echo $is_self ? 'disabled' : ''; ?>>
                                                Save
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" action="manage_users.php" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                            <button
                                                type="submit"
                                                class="btn btn-outline btn-xs"
                                                aria-label="<?php echo $is_active ? 'Deactivate' : 'Reactivate'; ?> <?php echo e($u['full_name']); ?>"
                                                <?php echo $is_self ? 'disabled' : ''; ?>>
                                                <?php echo $is_active ? 'Deactivate' : 'Reactivate'; ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pagination['pages'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Users pagination">
                        <?php for ($p = 1; $p <= $pagination['pages']; $p++):
                            $qs = http_build_query(['role' => $role_filter, 'q' => $keyword, 'page' => $p]);
                        ?>
                            <a href="manage_users.php?<?php echo e($qs); ?>" class="btn <?php echo $p === $pagination['page'] ? 'btn-primary' : 'btn-outline'; ?> btn-sm" <?php echo $p === $pagination['page'] ? 'aria-current="page"' : ''; ?>>
                                <?php echo $p; ?>
                            </a>
                        <?php endfor; ?>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <p>No accounts match your current search criteria.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>