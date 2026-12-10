<?php
/**
 * ShreeRamSoft Inventory ERP
 * Audit Logs & Security Trails
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$pageTitle = 'Audit Logs';
$db = getDB();

$moduleFilter = sanitizeInput($_GET['module'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        al.*, 
        u.username,
        u.full_name
    FROM audit_logs al
    LEFT JOIN users u ON u.id = al.user_id
    WHERE 1=1
";

$params = [];

if (!empty($moduleFilter)) {
    $sql .= " AND al.module = ?";
    $params[] = $moduleFilter;
}
if (!empty($search)) {
    $sql .= " AND (al.action LIKE ? OR al.details LIKE ? OR u.username LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY al.created_at DESC, al.id DESC LIMIT 100";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $db->query("SELECT DISTINCT module FROM audit_logs WHERE module IS NOT NULL ORDER BY module ASC")->fetchAll(PDO::FETCH_COLUMN);

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">System Audit Logs</h4>
        <p class="text-muted small mb-0">Immutable chronological record of logins, transactions, adjustments, and settings updates</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/settings/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-gear me-1"></i> Settings
        </a>
    </div>
</div>

<!-- Filters -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search action, username, details..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-4">
                <select name="module" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Modules</option>
                    <?php foreach ($modules as $m): ?>
                        <option value="<?= e($m) ?>" <?= ($moduleFilter === $m) ? 'selected' : '' ?>><?= ucfirst(e($m)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if (!empty($moduleFilter) || !empty($search)): ?>
                    <a href="<?= BASE_URL ?>modules/settings/audit_logs.php" class="btn btn-sm btn-outline-danger" title="Clear"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table mb-0">
                <thead>
                    <tr>
                        <th>Date &amp; Time (IST)</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Module</th>
                        <th>Details</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="6" class="text-center py-5 text-muted">No audit logs recorded matching filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= formatDateTime($log['created_at']) ?></td>
                                <td>
                                    <?php if (!empty($log['username'])): ?>
                                        <span class="fw-bold text-dark font-monospace">@<?= e($log['username']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">System</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace">
                                        <?= e($log['action']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-secondary-subtle text-secondary">
                                        <?= ucfirst(e($log['module'])) ?>
                                    </span>
                                </td>
                                <td class="small text-secondary"><?= e($log['details'] ?? '-') ?></td>
                                <td class="small text-muted font-monospace"><?= e($log['ip_address'] ?? '127.0.0.1') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
