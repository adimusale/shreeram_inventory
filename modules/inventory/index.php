<?php
/**
 * ShreeRamSoft Inventory ERP
 * Real-time Current Inventory & Stock Balances
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Current Inventory Balances';
$db = getDB();

// Filters
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$stockFilter = sanitizeInput($_GET['stock_status'] ?? 'all');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        p.id, 
        p.product_code, 
        p.name as product_name, 
        p.sku, 
        p.barcode, 
        p.purchase_price, 
        p.selling_price, 
        p.min_stock_level, 
        c.name as category_name, 
        b.name as brand_name, 
        u.name as unit_name, 
        u.short_name as unit_short,
        COALESCE(sb.current_stock, 0.00) as current_stock,
        COALESCE(sb.damaged_stock, 0.00) as damaged_stock,
        COALESCE(sb.total_in, 0.00) as total_in,
        COALESCE(sb.total_out, 0.00) as total_out,
        sb.last_updated
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.status != 'archived'
";

$params = [];

if ($categoryId) {
    $sql .= " AND p.category_id = ?";
    $params[] = $categoryId;
}
if (!empty($search)) {
    $sql .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($stockFilter === 'low') {
    $sql .= " AND sb.current_stock > 0 AND sb.current_stock <= p.min_stock_level";
} elseif ($stockFilter === 'out') {
    $sql .= " AND sb.current_stock <= 0";
} elseif ($stockFilter === 'healthy') {
    $sql .= " AND sb.current_stock > p.min_stock_level";
}

$sql .= " ORDER BY p.name ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$inventory = $stmt->fetchAll();

// Categories
$categories = $db->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();

// KPI Totals
$totalAvailableUnits = 0.0;
$totalDamagedUnits = 0.0;
$totalInventoryValue = 0.0;
$lowCount = 0;
$outCount = 0;

foreach ($inventory as $row) {
    $stk = (float)$row['current_stock'];
    $min = (float)$row['min_stock_level'];
    $cost = (float)$row['purchase_price'];

    $totalAvailableUnits += $stk;
    $totalDamagedUnits += (float)$row['damaged_stock'];
    $totalInventoryValue += ($stk * $cost);

    if ($stk <= 0) {
        $outCount++;
    } elseif ($stk <= $min) {
        $lowCount++;
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Current Inventory Balances</h4>
        <p class="text-muted small mb-0">Live stock snapshot calculated from the verified stock ledger</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (is_admin()): ?>
            <a href="<?= BASE_URL ?>modules/inventory/reconcile.php" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-shield-check me-1"></i> Audit &amp; Reconcile
            </a>
            <a href="<?= BASE_URL ?>modules/inventory/adjustments.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-sliders me-1"></i> Stock Adjustments
            </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>modules/stock_out/create.php" class="btn btn-danger btn-sm fw-medium">
            <i class="bi bi-box-arrow-up-right me-1"></i> Issue Product
        </a>
    </div>
</div>

<!-- Stock KPI Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">Total Units Available</div>
            <div class="stat-value text-primary"><?= number_format($totalAvailableUnits, 1) ?></div>
            <div class="small text-muted mt-1"><?= count($inventory) ?> products monitored</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">Total Inventory Valuation</div>
            <div class="stat-value text-success"><?= formatCurrency($totalInventoryValue) ?></div>
            <div class="small text-muted mt-1">Based on purchase costs</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card <?= $lowCount > 0 ? 'border-warning' : '' ?>">
            <div class="stat-title">Low Stock Alert</div>
            <div class="stat-value text-warning"><?= $lowCount ?></div>
            <div class="small text-muted mt-1">Products below minimum level</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card <?= $outCount > 0 ? 'border-danger' : '' ?>">
            <div class="stat-title">Out of Stock</div>
            <div class="stat-value text-danger"><?= $outCount ?></div>
            <div class="small text-muted mt-1">Zero inventory remaining</div>
        </div>
    </div>
</div>

<!-- Filters Bar -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search product name, SKU, barcode..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= ($categoryId === (int)$cat['id']) ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="stock_status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= ($stockFilter === 'all') ? 'selected' : '' ?>>All Inventory Levels</option>
                    <option value="healthy" <?= ($stockFilter === 'healthy') ? 'selected' : '' ?>>Healthy Stock</option>
                    <option value="low" <?= ($stockFilter === 'low') ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out" <?= ($stockFilter === 'out') ? 'selected' : '' ?>>Out of Stock</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if ($categoryId || !empty($search) || $stockFilter !== 'all'): ?>
                    <a href="<?= BASE_URL ?>modules/inventory/index.php" class="btn btn-sm btn-outline-danger" title="Reset"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Inventory Balances Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="inventory-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Product &amp; SKU</th>
                        <th>Category</th>
                        <th class="text-center">Min Level</th>
                        <th class="text-center">Available Stock</th>
                        <th class="text-center">Damaged</th>
                        <th class="text-end">Cost / Unit</th>
                        <th class="text-end">Stock Value</th>
                        <th class="text-center">Health</th>
                        <th class="text-end" style="width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inventory)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No products found matching filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($inventory as $row): ?>
                            <?php 
                                $stk = (float)$row['current_stock'];
                                $min = (float)$row['min_stock_level'];
                                $val = $stk * (float)$row['purchase_price'];

                                if ($stk <= 0) {
                                    $healthBadge = '<span class="badge bg-danger">OUT OF STOCK</span>';
                                } elseif ($stk <= $min) {
                                    $healthBadge = '<span class="badge bg-warning text-dark">LOW STOCK</span>';
                                } else {
                                    $healthBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle">HEALTHY</span>';
                                }
                            ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= e($row['product_code']) ?></span></td>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $row['id'] ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($row['product_name']) ?>
                                    </a>
                                    <span class="text-muted small d-block font-monospace">SKU: <?= e($row['sku']) ?></span>
                                </td>
                                <td>
                                    <div class="small fw-medium text-dark"><?= e($row['category_name']) ?></div>
                                    <span class="text-muted small"><?= e($row['brand_name'] ?? 'Generic') ?></span>
                                </td>
                                <td class="text-center text-muted small"><?= $min ?> <?= e($row['unit_short']) ?></td>
                                <td class="text-center">
                                    <span class="fs-6 fw-bold text-<?= ($stk <= 0) ? 'danger' : (($stk <= $min) ? 'warning' : 'success') ?>">
                                        <?= $stk ?>
                                    </span>
                                    <span class="text-muted small"><?= e($row['unit_short']) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($row['damaged_stock'] > 0): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= (float)$row['damaged_stock'] ?> <?= e($row['unit_short']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-muted small"><?= formatCurrency($row['purchase_price']) ?></td>
                                <td class="text-end fw-bold text-dark"><?= formatCurrency($val) ?></td>
                                <td class="text-center"><?= $healthBadge ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $row['id'] ?>" class="btn btn-outline-primary btn-action-icon" title="View Ledger">
                                            <i class="bi bi-journal-text"></i>
                                        </a>
                                        <a href="<?= BASE_URL ?>modules/stock_out/create.php?product_id=<?= $row['id'] ?>" class="btn btn-outline-danger btn-action-icon" title="Stock Out">
                                            <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        <?php if (is_admin()): ?>
                                            <a href="<?= BASE_URL ?>modules/inventory/adjustments.php?product_id=<?= $row['id'] ?>" class="btn btn-outline-secondary btn-action-icon" title="Adjust Stock">
                                                <i class="bi bi-sliders"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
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
