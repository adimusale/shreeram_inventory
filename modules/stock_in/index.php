<?php
/**
 * ShreeRamSoft Inventory ERP
 * Dedicated Stock In Module & Receipts Ledger
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Stock In Management';
$db = getDB();

// Filters
$productId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null;
$movementType = sanitizeInput($_GET['movement_type'] ?? '');
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');

$sql = "
    SELECT 
        st.*, 
        p.name as product_name, 
        p.sku, 
        u.short_name as unit_short,
        usr.username as recorded_by_username
    FROM stock_transactions st
    JOIN products p ON p.id = st.product_id
    JOIN units u ON u.id = st.unit_id
    JOIN users usr ON usr.id = st.user_id
    WHERE st.qty_in > 0
";

$params = [];

if ($productId) {
    $sql .= " AND st.product_id = ?";
    $params[] = $productId;
}
if (!empty($movementType)) {
    $sql .= " AND st.movement_type = ?";
    $params[] = $movementType;
}
if (!empty($fromDate)) {
    $sql .= " AND DATE(st.transaction_date) >= ?";
    $params[] = $fromDate;
}
if (!empty($toDate)) {
    $sql .= " AND DATE(st.transaction_date) <= ?";
    $params[] = $toDate;
}

$sql .= " ORDER BY st.transaction_date DESC, st.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$stockInEntries = $stmt->fetchAll();

// Product list for filter
$products = $db->query("SELECT id, name, sku FROM products ORDER BY name ASC")->fetchAll();

// Total quantities and values in
$totalQtyIn = 0.0;
$totalValueIn = 0.0;
foreach ($stockInEntries as $entry) {
    $totalQtyIn += (float)$entry['qty_in'];
    $totalValueIn += (float)$entry['total_amount'];
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock In Management</h4>
        <p class="text-muted small mb-0">Record deliveries, incoming supplier purchases, and receipt ledger</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/purchases/create.php" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-cart-plus me-1"></i> New Purchase Entry (Stock In)
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-title">Total Incoming Quantity</div>
            <div class="stat-value text-success"><?= number_format($totalQtyIn, 2) ?> <span class="fs-6 text-muted fw-normal">units</span></div>
            <div class="small text-muted mt-1"><?= count($stockInEntries) ?> entries matched</div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="stat-card">
            <div class="stat-title">Total Incoming Value</div>
            <div class="stat-value text-dark"><?= formatCurrency($totalValueIn) ?></div>
            <div class="small text-muted mt-1">Cost valuation</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-4">
                <select name="product_id" class="form-select form-select-sm">
                    <option value="">All Products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= ($productId === (int)$p['id']) ? 'selected' : '' ?>>
                            <?= e($p['name']) ?> (<?= e($p['sku']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="movement_type" class="form-select form-select-sm">
                    <option value="">All Stock In Types</option>
                    <option value="PURCHASE" <?= ($movementType === 'PURCHASE') ? 'selected' : '' ?>>Purchase Order</option>
                    <option value="OPENING" <?= ($movementType === 'OPENING') ? 'selected' : '' ?>>Opening Stock</option>
                    <option value="CUSTOMER_RETURN" <?= ($movementType === 'CUSTOMER_RETURN') ? 'selected' : '' ?>>Customer Return</option>
                    <option value="OFFICE_RETURN" <?= ($movementType === 'OFFICE_RETURN') ? 'selected' : '' ?>>Office Return</option>
                    <option value="ADJUSTMENT_ADD" <?= ($movementType === 'ADJUSTMENT_ADD') ? 'selected' : '' ?>>Positive Adjustment</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($fromDate) ?>" title="From Date">
            </div>
            <div class="col-md-2">
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($toDate) ?>" title="To Date">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<!-- Stock In Ledger Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>Type</th>
                        <th>Reference / PO #</th>
                        <th>Product Details</th>
                        <th class="text-end">Prev Stock</th>
                        <th class="text-center">Quantity In</th>
                        <th class="text-end">New Stock</th>
                        <th class="text-end">Cost (₹)</th>
                        <th>Recorded By</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($stockInEntries)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No Stock In records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stockInEntries as $entry): ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= formatDateTime($entry['transaction_date']) ?></td>
                                <td>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <?= e(str_replace('_', ' ', $entry['movement_type'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($entry['reference_no'])): ?>
                                        <?php if ($entry['reference_type'] === 'purchases' && !empty($entry['reference_id'])): ?>
                                            <a href="<?= BASE_URL ?>modules/purchases/view.php?id=<?= $entry['reference_id'] ?>" class="font-monospace fw-semibold text-decoration-none">
                                                <?= e($entry['reference_no']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="font-monospace small"><?= e($entry['reference_no']) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $entry['product_id'] ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($entry['product_name']) ?>
                                    </a>
                                    <span class="text-muted small d-block"><?= e($entry['sku']) ?></span>
                                </td>
                                <td class="text-end text-muted small"><?= (float)$entry['previous_stock'] ?></td>
                                <td class="text-center">
                                    <span class="badge bg-success text-white fw-bold">
                                        +<?= (float)$entry['qty_in'] ?> <?= e($entry['unit_short']) ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-dark"><?= (float)$entry['new_stock'] ?></td>
                                <td class="text-end text-muted small"><?= formatCurrency($entry['total_amount']) ?></td>
                                <td class="small text-muted"><?= e($entry['recorded_by_username']) ?></td>
                                <td class="small text-muted"><?= e($entry['remarks'] ?? '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
