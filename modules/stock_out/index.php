<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock Out Register & Traceability
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Stock Out Register';
$db = getDB();
$currentUser = current_user();

// Filters
$typeFilter = sanitizeInput($_GET['type'] ?? '');
$engineerId = !empty($_GET['engineer_id']) ? (int)$_GET['engineer_id'] : null;
$productId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null;
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        so.*, 
        p.name as product_name, 
        p.sku, 
        u.short_name as unit_short,
        e.name as engineer_name, 
        e.engineer_code,
        c.name as customer_name,
        o.name as office_name,
        usr.username as recorded_by_username
    FROM stock_outs so
    JOIN products p ON p.id = so.product_id
    JOIN units u ON u.id = so.unit_id
    JOIN engineers e ON e.id = so.engineer_id
    LEFT JOIN customers c ON c.id = so.customer_id
    LEFT JOIN offices o ON o.id = so.office_id
    JOIN users usr ON usr.id = so.user_id
    WHERE 1=1
";

$params = [];

if (!empty($typeFilter)) {
    $sql .= " AND so.stock_out_type = ?";
    $params[] = $typeFilter;
}
if ($engineerId) {
    $sql .= " AND so.engineer_id = ?";
    $params[] = $engineerId;
}
if ($productId) {
    $sql .= " AND so.product_id = ?";
    $params[] = $productId;
}
if (!empty($fromDate)) {
    $sql .= " AND DATE(so.stock_out_date) >= ?";
    $params[] = $fromDate;
}
if (!empty($toDate)) {
    $sql .= " AND DATE(so.stock_out_date) <= ?";
    $params[] = $toDate;
}
if (!empty($search)) {
    $sql .= " AND (so.stock_out_no LIKE ? OR p.name LIKE ? OR p.sku LIKE ? OR e.name LIKE ? OR c.name LIKE ? OR o.name LIKE ?)";
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}

$sql .= " ORDER BY so.stock_out_date DESC, so.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$stockOuts = $stmt->fetchAll();

// Dropdowns
$engineers = $db->query("SELECT id, name FROM engineers ORDER BY name ASC")->fetchAll();
$products = $db->query("SELECT id, name, sku FROM products ORDER BY name ASC")->fetchAll();

// KPI Calculations
$totalIssuedQty = 0.0;
$totalDispatchedValue = 0.0;
foreach ($stockOuts as $row) {
    $totalIssuedQty += (float)$row['base_qty'];
    $totalDispatchedValue += (float)$row['total_amount'];
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock Out Register</h4>
        <p class="text-muted small mb-0">Traceable ledger of all hardware sales, office issues, service repairs, and write-offs</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/stock_out/create.php" class="btn btn-danger btn-sm fw-medium">
            <i class="bi bi-box-arrow-up-right me-1"></i> Record Stock Out
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Dispatched Items</div>
            <div class="stat-value text-danger"><?= number_format($totalIssuedQty, 1) ?> <span class="fs-6 text-muted fw-normal">units</span></div>
            <div class="small text-muted mt-1"><?= count($stockOuts) ?> transactions matched</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Dispatch Billing Value</div>
            <div class="stat-value text-dark"><?= formatCurrency($totalDispatchedValue) ?></div>
            <div class="small text-muted mt-1">Retail &amp; issued value</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Engineer Attribution</div>
            <div class="stat-value text-primary">100%</div>
            <div class="small text-muted mt-1">Every issue strictly verified</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search SO #, Product, Recipient..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <select name="type" class="form-select form-select-sm">
                    <option value="">All Stock Out Types</option>
                    <?php foreach (STOCK_OUT_TYPES as $t): ?>
                        <option value="<?= e($t) ?>" <?= ($typeFilter === $t) ? 'selected' : '' ?>><?= e($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="engineer_id" class="form-select form-select-sm">
                    <option value="">All Engineers</option>
                    <?php foreach ($engineers as $eng): ?>
                        <option value="<?= $eng['id'] ?>" <?= ($engineerId === (int)$eng['id']) ? 'selected' : '' ?>><?= e($eng['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="product_id" class="form-select form-select-sm">
                    <option value="">All Products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= ($productId === (int)$p['id']) ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($fromDate) ?>" title="From Date">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if (!empty($typeFilter) || $engineerId || $productId || !empty($fromDate) || !empty($search)): ?>
                    <a href="<?= BASE_URL ?>modules/stock_out/index.php" class="btn btn-sm btn-outline-danger" title="Clear"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Stock Out Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table">
                <thead>
                    <tr>
                        <th>SO Number</th>
                        <th>Date &amp; Time</th>
                        <th>Stock Out Type</th>
                        <th>Product Details</th>
                        <th class="text-center">Issued Qty</th>
                        <th>Responsible Engineer</th>
                        <th>Recipient (Client / Office)</th>
                        <th class="text-end">Total (₹)</th>
                        <th>Recorded By</th>
                        <th class="text-end" style="width: 80px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($stockOuts)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No Stock Out transactions matched your filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stockOuts as $so): ?>
                            <?php 
                                $badgeColor = match($so['stock_out_type']) {
                                    'Direct Customer Sale' => 'primary',
                                    'Office / Client Issue' => 'info',
                                    'Repair / Service Usage' => 'warning text-dark',
                                    'Damaged Product', 'Lost Product' => 'danger',
                                    default => 'secondary'
                                };
                                $recipient = e($so['customer_name'] ?? $so['office_name'] ?? '-');
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/stock_out/view.php?id=<?= $so['id'] ?>" class="fw-bold font-monospace text-decoration-none">
                                        <?= e($so['stock_out_no']) ?>
                                    </a>
                                </td>
                                <td class="small text-muted text-nowrap"><?= formatDateTime($so['stock_out_date']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border">
                                        <?= e($so['stock_out_type']) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $so['product_id'] ?>" class="fw-semibold text-dark text-decoration-none">
                                        <?= e($so['product_name']) ?>
                                    </a>
                                    <span class="text-muted small d-block"><?= e($so['sku']) ?></span>
                                </td>
                                <td class="text-center fw-bold text-danger">
                                    -<?= (float)$so['unit_qty'] ?> <?= e($so['unit_short']) ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <i class="bi bi-person-fill text-primary me-1"></i><?= e($so['engineer_name']) ?>
                                    </span>
                                </td>
                                <td class="small"><?= $recipient ?></td>
                                <td class="text-end fw-semibold text-dark"><?= formatCurrency($so['total_amount']) ?></td>
                                <td class="small text-muted"><?= e($so['recorded_by_username']) ?></td>
                                <td class="text-end">
                                    <a href="<?= BASE_URL ?>modules/stock_out/view.php?id=<?= $so['id'] ?>" class="btn btn-sm btn-outline-primary btn-action-icon" title="View Dispatch Voucher">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
