<?php
/**
 * ShreeRamSoft Inventory ERP
 * Returns Register (Customer, Supplier, Office)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Product Returns';
$db = getDB();

// Filters
$returnType = sanitizeInput($_GET['return_type'] ?? '');
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');

$sql = "
    SELECT 
        r.*, 
        c.name as customer_name, 
        s.name as supplier_name, 
        o.name as office_name,
        e.name as engineer_name,
        usr.username as recorded_by_username
    FROM returns r
    LEFT JOIN customers c ON c.id = r.customer_id
    LEFT JOIN suppliers s ON s.id = r.supplier_id
    LEFT JOIN offices o ON o.id = r.office_id
    LEFT JOIN engineers e ON e.id = r.engineer_id
    JOIN users usr ON usr.id = r.user_id
    WHERE 1=1
";

$params = [];

if (!empty($returnType)) {
    $sql .= " AND r.return_type = ?";
    $params[] = $returnType;
}
if (!empty($fromDate)) {
    $sql .= " AND r.return_date >= ?";
    $params[] = $fromDate;
}
if (!empty($toDate)) {
    $sql .= " AND r.return_date <= ?";
    $params[] = $toDate;
}

$sql .= " ORDER BY r.return_date DESC, r.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$returns = $stmt->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Returns Management</h4>
        <p class="text-muted small mb-0">Record and audit customer returns, supplier returns, and office device returns</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/returns/create.php" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-arrow-return-left me-1"></i> Record New Return
        </a>
    </div>
</div>

<!-- Returns Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table">
                <thead>
                    <tr>
                        <th>Return #</th>
                        <th>Date</th>
                        <th>Return Type</th>
                        <th>Party (Customer / Supplier / Office)</th>
                        <th>Original Ref #</th>
                        <th class="text-end">Refund Value (₹)</th>
                        <th>Recorded By</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($returns)): ?>
                        <tr><td colspan="8" class="text-center py-5 text-muted">No return transactions recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($returns as $ret): ?>
                            <?php 
                                $party = e($ret['customer_name'] ?? $ret['supplier_name'] ?? $ret['office_name'] ?? '-');
                                $badgeColor = match($ret['return_type']) {
                                    'CUSTOMER_SALE_RETURN' => 'primary',
                                    'SUPPLIER_PURCHASE_RETURN' => 'warning text-dark',
                                    default => 'info'
                                };
                            ?>
                            <tr>
                                <td><span class="font-monospace fw-bold text-dark"><?= e($ret['return_no']) ?></span></td>
                                <td class="small text-muted"><?= formatDate($ret['return_date']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border">
                                        <?= e(str_replace('_', ' ', $ret['return_type'])) ?>
                                    </span>
                                </td>
                                <td class="fw-semibold text-dark"><?= $party ?></td>
                                <td class="font-monospace small"><?= e($ret['reference_no'] ?? '-') ?></td>
                                <td class="text-end fw-bold text-dark"><?= formatCurrency($ret['total_refund']) ?></td>
                                <td class="small text-muted"><?= e($ret['recorded_by_username']) ?></td>
                                <td class="small text-muted"><?= e($ret['reason'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
