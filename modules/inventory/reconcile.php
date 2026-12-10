<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock Reconciliation & Auditing Tool
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$pageTitle = 'Stock Reconciliation & Audit';
$db = getDB();
$stockEngine = new StockEngine($db);

$driftFixed = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'fix_all') {
        $stockEngine->reconcileStock(null, true);
        logAudit('RECONCILE_STOCK', 'stock_balances', null, "Admin executed full stock balance reconciliation against ledger.");
        setFlashMessage('success', 'All stock balances have been re-synchronized with the auditable ledger successfully.');
        redirect(BASE_URL . 'modules/inventory/reconcile.php');
    }
}

// Perform live audit check
$report = $stockEngine->reconcileStock();
$discrepanciesCount = 0;
foreach ($report as $r) {
    if (!$r['is_reconciled']) {
        $discrepanciesCount++;
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock Ledger Reconciliation</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/inventory/index.php">Inventory</a></li>
                <li class="breadcrumb-item active">Reconciliation</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <?php if ($discrepanciesCount > 0): ?>
            <form method="POST" action="" onsubmit="return confirm('Re-synchronize stock balance snapshots to match ledger calculations?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="fix_all">
                <button type="submit" class="btn btn-warning btn-sm fw-bold">
                    <i class="bi bi-wrench-adjustable me-1"></i> Auto-Repair Drift (<?= $discrepanciesCount ?> items)
                </button>
            </form>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>modules/inventory/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Inventory
        </a>
    </div>
</div>

<!-- Audit Status Banner -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <?php if ($discrepanciesCount === 0): ?>
            <div class="alert alert-success d-flex align-items-center shadow-sm p-4 border-0 rounded-3">
                <i class="bi bi-patch-check-fill fs-1 me-3 text-success"></i>
                <div>
                    <h5 class="fw-bold mb-1">Inventory Integrity 100% Reconciled!</h5>
                    <p class="mb-0 small text-success-emphasis">
                        All <?= count($report) ?> registered products have exact matching balances between the live display balance (<code>stock_balances</code>) and the transaction ledger (<code>stock_transactions</code>). No drift detected.
                    </p>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-danger d-flex align-items-center shadow-sm p-4 border-0 rounded-3">
                <i class="bi bi-exclamation-octagon-fill fs-1 me-3 text-danger"></i>
                <div class="flex-grow-1">
                    <h5 class="fw-bold mb-1">Drift Detected in <?= $discrepanciesCount ?> Product(s)!</h5>
                    <p class="mb-0 small text-danger-emphasis">
                        Discrepancies found between live balance and ledger history. Click "Auto-Repair Drift" to re-sync snapshots.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Reconciliation Table -->
<div class="erp-card">
    <div class="erp-card-header">
        <h6 class="erp-card-title"><i class="bi bi-journal-check text-primary me-2"></i>Product Reconciliation Ledger Audit</h6>
        <span class="badge bg-light text-muted border"><?= count($report) ?> products audited</span>
    </div>
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table">
                <thead>
                    <tr>
                        <th>Product Details</th>
                        <th>SKU</th>
                        <th class="text-end">Recorded Balance</th>
                        <th class="text-end">Ledger Balance (Calculated)</th>
                        <th class="text-end">Difference (Drift)</th>
                        <th class="text-center">Integrity Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report as $r): ?>
                        <tr class="<?= !$r['is_reconciled'] ? 'table-warning' : '' ?>">
                            <td class="fw-bold text-dark"><?= e($r['product_name']) ?></td>
                            <td class="font-monospace small"><?= e($r['sku']) ?></td>
                            <td class="text-end fw-semibold"><?= (float)$r['recorded_balance'] ?></td>
                            <td class="text-end fw-bold text-primary"><?= (float)$r['ledger_balance'] ?></td>
                            <td class="text-end fw-bold text-<?= (abs($r['difference']) > 0) ? 'danger' : 'muted' ?>">
                                <?= (float)$r['difference'] ?>
                            </td>
                            <td class="text-center">
                                <?php if ($r['is_reconciled']): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-check-circle me-1"></i> MATCHED
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger text-white">
                                        <i class="bi bi-exclamation-triangle me-1"></i> DRIFT DETECTED
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
