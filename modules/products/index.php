<?php
/**
 * ShreeRamSoft Inventory ERP
 * Product Master List & Stock Status
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Product Master';
$db = getDB();

// Filters
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$stockFilter = sanitizeInput($_GET['stock_filter'] ?? 'all');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        p.*, 
        c.name as category_name, 
        b.name as brand_name, 
        u.name as unit_name, 
        u.short_name as unit_short,
        COALESCE(sb.current_stock, 0.00) as current_stock,
        COALESCE(sb.damaged_stock, 0.00) as damaged_stock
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
    $sql .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR p.model_number LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($stockFilter === 'low') {
    $sql .= " AND sb.current_stock > 0 AND sb.current_stock <= p.min_stock_level";
} elseif ($stockFilter === 'out') {
    $sql .= " AND sb.current_stock <= 0";
} elseif ($stockFilter === 'in_stock') {
    $sql .= " AND sb.current_stock > p.min_stock_level";
}

$sql .= " ORDER BY p.name ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Categories for filter dropdown
$categories = $db->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Product Master Directory</h4>
        <p class="text-muted small mb-0">Manage hardware catalog, pricing, SKUs, and monitor live stock balances</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/products/create.php" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-plus-lg me-1"></i> Add New Product
        </a>
    </div>
</div>

<!-- Filters Bar -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search by name, SKU, barcode..." value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-md-3">
                <select name="category_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="stock_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= $stockFilter === 'all' ? 'selected' : '' ?>>All Stock Levels</option>
                    <option value="in_stock" <?= $stockFilter === 'in_stock' ? 'selected' : '' ?>>In Stock (Healthy)</option>
                    <option value="low" <?= $stockFilter === 'low' ? 'selected' : '' ?>>Low Stock (Reorder)</option>
                    <option value="out" <?= $stockFilter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if ($categoryId || !empty($search) || $stockFilter !== 'all'): ?>
                    <a href="<?= BASE_URL ?>modules/products/index.php" class="btn btn-sm btn-outline-danger" title="Reset Filters"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="products-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Product Details</th>
                        <th>Category &amp; Brand</th>
                        <th class="text-end">Cost Price</th>
                        <th class="text-end">Selling Price</th>
                        <th class="text-center">Available Stock</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No products matched your criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $p): ?>
                            <?php 
                                $stock = (float)$p['current_stock'];
                                $minStock = (float)$p['min_stock_level'];
                                
                                if ($stock <= 0) {
                                    $stockBadge = '<span class="badge bg-danger">OUT OF STOCK</span>';
                                } elseif ($stock <= $minStock) {
                                    $stockBadge = '<span class="badge bg-warning text-dark">' . $stock . ' ' . e($p['unit_short']) . ' (Low)</span>';
                                } else {
                                    $stockBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">' . $stock . ' ' . e($p['unit_short']) . '</span>';
                                }
                            ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace"><?= e($p['product_code']) ?></span>
                                </td>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $p['id'] ?>" class="fw-bold text-decoration-none text-dark d-block">
                                        <?= e($p['name']) ?>
                                    </a>
                                    <span class="text-muted small">
                                        SKU: <strong class="text-secondary"><?= e($p['sku']) ?></strong>
                                        <?php if (!empty($p['barcode'])): ?>
                                            | Barcode: <?= e($p['barcode']) ?>
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="text-dark small fw-medium"><?= e($p['category_name']) ?></div>
                                    <span class="text-muted small"><?= e($p['brand_name'] ?? 'Generic') ?></span>
                                </td>
                                <td class="text-end text-muted small"><?= formatCurrency($p['purchase_price']) ?></td>
                                <td class="text-end fw-semibold text-dark"><?= formatCurrency($p['selling_price']) ?></td>
                                <td class="text-center"><?= $stockBadge ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $p['status'] === 'active' ? 'success' : 'secondary' ?>-subtle text-<?= $p['status'] === 'active' ? 'success' : 'secondary' ?>">
                                        <?= ucfirst(e($p['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $p['id'] ?>" class="btn btn-outline-primary btn-action-icon" title="View Details & Ledger">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?= BASE_URL ?>modules/products/edit.php?id=<?= $p['id'] ?>" class="btn btn-outline-secondary btn-action-icon" title="Edit Product">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <button type="button" class="btn btn-outline-danger btn-action-icon" onclick="confirmAction('Archive product <?= addslashes(e($p['name'])) ?>?', '<?= BASE_URL ?>modules/products/delete.php?id=<?= $p['id'] ?>')" title="Archive Product">
                                            <i class="bi bi-archive"></i>
                                        </button>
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
