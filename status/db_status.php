<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../database/seed.php';

$is_local_env = isset($is_local)
    ? (bool) $is_local
    : in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

$has_users = false;
if ($pdo instanceof PDO) {
    try {
        $has_users = ((int) $pdo->query('SELECT COUNT(*) FROM user')->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $has_users = false;
    }
}

// Restrict diagnostics & seeding strictly to Admin role once accounts exist or outside localhost.
// Teachers and Students receive HTTP 403 Forbidden.
if ($has_users || !$is_local_env) {
    fimi_require_auth('Admin');
}

$csrf_token = fimi_csrf_token();
$page_title = 'Database Health & Schema Status | FiMi (FitMind)';
$page_layout = (fimi_current_role() === 'Admin') ? 'admin' : 'public';
$active_nav = 'diagnostics';

$seed_message = '';
$seed_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_seed'])) {
    if (!fimi_verify_csrf($_POST['csrf_token'] ?? null)) {
        $seed_error = 'Invalid security token. Please refresh and try again.';
    } elseif (!($pdo instanceof PDO)) {
        $seed_error = 'Cannot run seeder: database connection is offline.';
    } else {
        try {
            $counts = fimi_run_seed($pdo);
            fimi_audit_log($pdo, fimi_current_user_id() > 0 ? fimi_current_user_id() : null, 'DB_SEED', 'database:' . $db_name);
            $seed_message = sprintf(
                'Seed complete — Added %d user(s), %d subject(s), %d note(s), %d question(s), %d attempt(s), %d inquiry.',
                $counts['users'],
                $counts['subjects'],
                $counts['notes'],
                $counts['questions'],
                $counts['attempts'],
                $counts['inquiries']
            );
            $has_users = true;
        } catch (Throwable $e) {
            error_log('[FiMi Seed Error] ' . $e->getMessage());
            $seed_error = 'Seed failed: ensure database/fimi_db.sql has been imported first.';
        }
    }
}

$expected_tables = [
    'user',
    'subject',
    'revision_note',
    'quiz_question',
    'quiz_attempt',
    'inquiry',
    'audit_log',
];

$server_version = 'Unavailable';
$table_statuses = [];

if ($pdo instanceof PDO) {
    try {
        $server_version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

        foreach ($expected_tables as $tbl) {
            try {
                $row_count = (int) $pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
                $table_statuses[] = ['name' => $tbl, 'exists' => true, 'count' => $row_count];
            } catch (Throwable $e) {
                $table_statuses[] = ['name' => $tbl, 'exists' => false, 'count' => 0];
            }
        }
    } catch (Throwable $e) {
        $db_error = 'Connected, but unable to inspect database tables.';
    }
}

$present = count(array_filter($table_statuses, static fn(array $t): bool => $t['exists']));
$total_tbls = count($expected_tables);
$health_pct = $total_tbls > 0 ? round(($present / $total_tbls) * 100) : 0;
$ring_circ = 238.76;
$ring_offset = round($ring_circ * (1 - $health_pct / 100), 2);
$ring_tone = ($health_pct >= 100) ? 'm3e-ring-fill--success' : ($health_pct > 0 ? 'm3e-ring-fill--warning' : 'm3e-ring-fill--danger');

require_once __DIR__ . '/../includes/header.php';
?>
<main id="main-content" tabindex="-1" class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <div class="portal-header-copy">
                <span class="eyebrow">Admin System Diagnostics &middot; NFR-03</span>
                <h1>3NF Database Connection &amp; Schema Status</h1>
                <p>Live verification of the FiMi InnoDB relational schema and seeded records.</p>
            </div>
            <div class="portal-header-aside">
                <div class="m3e-ring-wrap" role="img" aria-label="Schema health <?php echo (int) $health_pct; ?> percent">
                    <svg class="m3e-ring-svg" viewBox="0 0 96 96" aria-hidden="true">
                        <circle class="m3e-ring-track" cx="48" cy="48" r="38" />
                        <circle class="m3e-ring-fill <?php echo $ring_tone; ?>" cx="48" cy="48" r="38"
                            stroke-dasharray="<?php echo $ring_circ; ?>"
                            stroke-dashoffset="<?php echo $ring_circ; ?>"
                            data-target-offset="<?php echo $ring_offset; ?>" />
                    </svg>
                    <div class="m3e-ring-center" aria-hidden="true">
                        <span class="m3e-ring-value"><?php echo (int) $health_pct; ?>%</span>
                        <span class="m3e-ring-sub">Schema</span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($seed_message !== ''): ?>
            <div class="alert alert-success" role="status" aria-live="polite"><span><?php echo e($seed_message); ?></span></div>
        <?php endif; ?>
        <?php if ($seed_error !== ''): ?>
            <div class="alert alert-danger" role="alert"><span><?php echo e($seed_error); ?></span></div>
        <?php endif; ?>
        <?php if (!$has_users && $is_local_env): ?>
            <div class="alert alert-warning" role="status">
                <span><strong>First-Time Local Setup:</strong> No accounts exist yet. After seeding sample records below, this page is automatically locked to <strong>Admin</strong> accounts only.</span>
            </div>
        <?php endif; ?>

        <section class="kpi-grid-4" aria-label="Database status summary">
            <article class="kpi-box <?php echo ($pdo instanceof PDO) ? 'kpi-box--success' : 'kpi-box--danger'; ?>">
                <div class="kpi-copy">
                    <span class="kpi-label">PDO Connection</span>
                    <div class="kpi-value"><?php echo ($pdo instanceof PDO) ? 'ONLINE' : 'OFFLINE'; ?></div>
                    <span class="kpi-sub"><?php echo e($db_error ?: 'ERRMODE_EXCEPTION active'); ?></span>
                </div>
                <span class="kpi-icon-shape" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <ellipse cx="12" cy="5" rx="9" ry="3" />
                        <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3" />
                        <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5" />
                    </svg>
                </span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <div class="kpi-copy">
                    <span class="kpi-label">Target Database</span>
                    <div class="kpi-value kpi-value--sm"><?php echo e($db_name); ?></div>
                    <span class="kpi-sub">Charset: utf8mb4</span>
                </div>
            </article>

            <article class="kpi-box kpi-box--surface">
                <div class="kpi-copy">
                    <span class="kpi-label">DBMS Engine</span>
                    <div class="kpi-value kpi-value--sm"><?php echo e($server_version); ?></div>
                    <span class="kpi-sub">InnoDB Referential Integrity</span>
                </div>
            </article>

            <article class="kpi-box kpi-box--tertiary">
                <div class="kpi-copy">
                    <span class="kpi-label">Verified 3NF Tables</span>
                    <div class="kpi-value"><?php echo (int) $present; ?> / <?php echo $total_tbls; ?></div>
                    <span class="kpi-sub">SDD Appendix A.2 Schema</span>
                </div>
            </article>
        </section>

        <section class="panel-card" aria-labelledby="liveTableHeading">
            <div class="panel-card-header">
                <h2 id="liveTableHeading">Live Table Inspection</h2>
                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center;">
                    <?php if (fimi_current_role() === 'Admin'): ?>
                        <a href="../admin/dashboard.php" class="btn btn-outline btn-pill">&larr; Admin Overview</a>
                    <?php endif; ?>
                    <form action="db_status.php" method="POST" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                        <button type="submit" name="run_seed" value="1" class="btn btn-primary btn-pill"
                            data-loader-label="Seeding database…"
                            <?php echo !($pdo instanceof PDO) ? 'disabled' : ''; ?>>
                            Initialize / Seed Sample Data
                        </button>
                    </form>
                </div>
            </div>

            <?php if (!empty($table_statuses)): ?>
                <div class="table-scroll" role="region" aria-label="Live database table inspection" tabindex="0">
                    <table class="data-table">
                        <caption class="sr-only">Database schema table presence and live row counts</caption>
                        <thead>
                            <tr>
                                <th scope="col">Table Name</th>
                                <th scope="col">Schema Status</th>
                                <th scope="col">Live Row Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($table_statuses as $tbl): ?>
                                <tr>
                                    <td class="col-title"><code><?php echo e($tbl['name']); ?></code></td>
                                    <td>
                                        <?php if ($tbl['exists']): ?>
                                            <span class="badge-pill badge-pill--success">Present (InnoDB)</span>
                                        <?php else: ?>
                                            <span class="badge-pill badge-pill--danger">Missing</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-title tabular-nums"><?php echo (int) $tbl['count']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <p>Database connection offline. Start MySQL/MariaDB in XAMPP or Laragon and import <code>database/fimi_db.sql</code>.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>