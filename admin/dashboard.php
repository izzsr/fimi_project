<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/services.php';

fimi_require_auth('Admin');

$admin_id = fimi_current_user_id();
$admin_name = $_SESSION['full_name'] ?? 'Administrator';
$admin_code = fimi_format_code('AD', $admin_id);

$metrics = [
    'total_users' => 0,
    'active_users' => 0,
    'students' => 0,
    'teachers' => 0,
    'admins' => 0,
    'audit_events' => 0,
];
$recent_audits = [];

if ($pdo instanceof PDO) {
    try {
        $metrics = fimi_get_admin_metrics($pdo);
        $recent_audits = fimi_get_recent_audit_logs($pdo, 12);
    } catch (Throwable $e) {
        error_log('[FiMi Admin Dashboard Error] ' . $e->getMessage());
    }
}

$page_title = 'Admin Dashboard | FiMi (FitMind)';
$page_layout = 'admin';
$active_nav = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <div class="portal-page-header">
            <div>
                <span class="section-eyebrow">Admin Workstation</span>
                <h1>Welcome, <?php echo e($admin_name); ?></h1>
                <p>Manage user roles, account access, audit oversight, and database diagnostics.</p>
            </div>
            <span class="badge-pill"><?php echo e($admin_code); ?></span>
        </div>

        <section class="kpi-grid-4" style="margin-bottom:1.5rem;" aria-label="System account metrics">
            <div class="kpi-card">
                <div class="kpi-label">Active Users</div>
                <div class="kpi-value text-primary"><?php echo (int) $metrics['active_users']; ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Students</div>
                <div class="kpi-value"><?php echo (int) $metrics['students']; ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Teachers</div>
                <div class="kpi-value text-success"><?php echo (int) $metrics['teachers']; ?></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Admins</div>
                <div class="kpi-value"><?php echo (int) $metrics['admins']; ?></div>
            </div>
        </section>

        <section class="panel-card" style="margin-bottom:1.5rem;" aria-labelledby="adminQuickActions">
            <div class="panel-header">
                <h2 id="adminQuickActions" class="panel-title">Administrative Actions</h2>
            </div>
            <div class="quick-tile-grid">
                <a href="manage_users.php" class="quick-tile">
                    <span class="icon-tile icon-tile--soft-blue" style="margin-bottom:0;" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                    </span>
                    <div>
                        <span class="quick-tile-title">Manage Users &amp; Roles</span>
                        <span class="quick-tile-sub">Grant Teacher/Admin access or deactivate accounts</span>
                    </div>
                </a>

                <a href="../status/db_status.php" class="quick-tile">
                    <span class="icon-tile icon-tile--soft-teal" style="margin-bottom:0;" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <ellipse cx="12" cy="5" rx="9" ry="3" />
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                        </svg>
                    </span>
                    <div>
                        <span class="quick-tile-title">DB Diagnostics</span>
                        <span class="quick-tile-sub">Admin-only schema health &amp; sample seed utility</span>
                    </div>
                </a>
            </div>
        </section>

        <section class="panel-card" aria-labelledby="recentAuditHeading">
            <div class="panel-header">
                <h2 id="recentAuditHeading" class="panel-title">Recent Security Audit Log</h2>
                <span class="badge-pill"><?php echo (int) $metrics['audit_events']; ?> total event(s)</span>
            </div>

            <?php if (!empty($recent_audits)): ?>
                <div class="table-scroll" role="region" aria-label="Recent security audit log" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Most recent security and activity audit log entries</caption>
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Action</th>
                                <th scope="col">Actor</th>
                                <th scope="col">Target</th>
                                <th scope="col">IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_audits as $log):
                                $action = (string) $log['action_type'];
                                $badge_cls = match (true) {
                                    str_contains($action, 'DENIED'), str_contains($action, 'FAIL'), str_contains($action, 'LOCKOUT') => 'badge-pill--danger',
                                    str_contains($action, 'ROLE_UPDATE'), str_contains($action, 'STATUS_UPDATE'), str_contains($action, 'DB_SEED') => 'badge-pill--warning',
                                    str_contains($action, 'SUCCESS'), str_contains($action, 'REGISTER') => 'badge-pill--success',
                                    default => '',
                                };
                            ?>
                                <tr>
                                    <td class="td-muted"><?php echo e(date('d M Y, H:i', strtotime($log['created_at']))); ?></td>
                                    <td><span class="badge-pill <?php echo e($badge_cls); ?>"><?php echo e($action); ?></span></td>
                                    <td>
                                        <?php if (!empty($log['actor_name'])): ?>
                                            <strong><?php echo e($log['actor_name']); ?></strong>
                                            <span class="td-muted">(<?php echo e($log['actor_role']); ?>)</span>
                                        <?php else: ?>
                                            <span class="td-muted">System / Guest</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="td-mono"><?php echo e($log['target_entity'] ?? '-'); ?></td>
                                    <td class="td-mono"><?php echo e($log['ip_address']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>No audit events recorded yet.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>