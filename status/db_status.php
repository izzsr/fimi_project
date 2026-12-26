<?php
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../database/seed.php';

$has_users = false;
if ($pdo instanceof PDO) {
    try {
        $has_users = ((int) $pdo->query('SELECT COUNT(*) FROM user')->fetchColumn()) > 0;
    } catch (Throwable $e) {
        $has_users = false;
    }
}

// Restrict diagnostics & seeding to Teacher role once accounts exist or outside localhost
if ($has_users || !$is_local) {
    fimi_require_auth('Teacher');
}

$csrf_token = fimi_csrf_token();
$page_title = 'Database Health & Schema Status | FiMi (FitMind)';
$page_layout = (fimi_current_role() === 'Teacher') ? 'teacher' : 'public';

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
                $table_statuses[] = [
                    'name' => $tbl,
                    'exists' => true,
                    'count' => $row_count,
                ];
            } catch (Throwable $e) {
                $table_statuses[] = [
                    'name' => $tbl,
                    'exists' => false,
                    'count' => 0,
                ];
            }
        }
    } catch (Throwable $e) {
        $db_error = 'Connected, but unable to inspect database tables.';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="portal-main">
    <div class="container">
        <section class="portal-page-header">
            <span class="eyebrow">System Diagnostics &middot; NFR-03</span>
            <h1>3NF Database Connection &amp; Schema Status</h1>
            <p>Live verification of the FiMi InnoDB relational schema and seeded records.</p>
        </section>

        <?php if ($seed_message !== ''): ?>
            <div class="alert alert-success" role="status">
                <span><?php echo e($seed_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($seed_error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <span><?php echo e($seed_error); ?></span>
            </div>
        <?php endif; ?>

        <section class="kpi-grid-4">
            <article class="kpi-box <?php echo ($pdo instanceof PDO) ? 'kpi-box--success' : 'kpi-box--danger'; ?>">
                <span class="kpi-label">PDO Connection</span>
                <div class="kpi-value"><?php echo ($pdo instanceof PDO) ? 'ONLINE' : 'OFFLINE'; ?></div>
                <span class="kpi-sub"><?php echo e($db_error ?: 'ERRMODE_EXCEPTION active'); ?></span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Target Database</span>
                <div class="kpi-value kpi-value--compact"><?php echo e($db_name); ?></div>
                <span class="kpi-sub">Charset: utf8mb4</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">DBMS Engine</span>
                <div class="kpi-value kpi-value--compact"><?php echo e($server_version); ?></div>
                <span class="kpi-sub">InnoDB Referential Integrity</span>
            </article>

            <article class="kpi-box kpi-box--surface">
                <span class="kpi-label">Verified 3NF Tables</span>
                <?php
                $present = count(array_filter($table_statuses, fn($t) => $t['exists']));
                ?>
                <div class="kpi-value"><?php echo (int) $present; ?> / <?php echo count($expected_tables); ?></div>
                <span class="kpi-sub">SDD Appendix A.2 Schema</span>
            </article>
        </section>

        <section class="inventory-card">
            <div class="inventory-card-head">
                <h2>Live Table Inspection</h2>
                <form action="db_status.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                    <button type="submit" name="run_seed" value="1" class="btn btn-primary" <?php echo !($pdo instanceof PDO) ? 'disabled' : ''; ?>>
                        Initialize / Seed Sample Data
                    </button>
                </form>
            </div>

            <?php if (!empty($table_statuses)): ?>
                <div class="table-responsive">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Table Name</th>
                                <th>Schema Status</th>
                                <th>Live Row Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($table_statuses as $tbl): ?>
                                <tr>
                                    <td data-label="Table Name"><code><?php echo e($tbl['name']); ?></code></td>
                                    <td data-label="Schema Status">
                                        <?php if ($tbl['exists']): ?>
                                            <span class="badge-pill badge-pill--success">Present (InnoDB)</span>
                                        <?php else: ?>
                                            <span class="badge-pill badge-pill--danger">Missing</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Live Row Count"><strong><?php echo (int) $tbl['count']; ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state-box">
                    <p>Database connection offline. Start MySQL/MariaDB in XAMPP or Laragon and import <code>database/fimi_db.sql</code>.</p>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>