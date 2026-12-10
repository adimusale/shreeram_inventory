<?php
/**
 * ShreeRamSoft Inventory ERP
 * Product Details & Complete Auditable Stock Ledger
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$productId = (int)($_GET['id'] ?? 0);
if ($productId <= 0) {
    setFlashMessage('danger', 'Invalid product ID specified.');
    redirect(BASE_URL . 'modules/products/index.php');
}

$db = getDB();

// Fetch product master
$stmt = $db->prepare("
    SELECT 
        p.*, 
        c.name as category_name, 
        b.name as brand_name, 
        u.name as unit_name, 
        u.short_name as unit_short,
        COALESCE(sb.current_stock, 0.00) as current_stock,
        COALESCE(sb.damaged_stock, 0.00) as damaged_stock,
        COALESCE(sb.total_in, 0.00) as total_in,
        COALESCE(sb.total_out, 0.00) as total_out,
        sb.last_updated as balance_last_updated
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.id = ?
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('danger', 'Product not found.');
    redirect(BASE_URL . 'modules/products/index.php');
}

$pageTitle = 'Product: ' . $product['name'];

// Fetch unit conversions
$stmtConv = $db->prepare("
    SELECT puc.*, u.name as unit_name, u.short_name as unit_short
    FROM product_unit_conversions puc
    JOIN units u ON u.id = puc.unit_id
    WHERE puc.product_id = ?
");
$stmtConv->execute([$productId]);
$conversions = $stmtConv->fetchAll();

// Fetch complete stock transactions ledger for this product
$stmtLedger = $db->prepare("
    SELECT 
        st.*, 
        u.short_name as trans_unit_short,
        e.name as engineer_name, 
        usr.username as recorded_by_user
    FROM stock_transactions st
    JOIN units u ON u.id = st.unit_id
    LEFT JOIN engineers e ON e.id = st.engineer_id
    JOIN users usr ON usr.id = st.user_id
    WHERE st.product_id = ?
    ORDER BY st.id DESC
");
$stmtLedger->execute([$productId]);
$ledgerEntries = $stmtLedger->fetchAll();

$currentStock = (float)$product['current_stock'];
$minStock = (float)$product['min_stock_level'];
$stockValuation = $currentStock * (float)$product['purchase_price'];

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= e($product['name']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/products/index.php">Products</a></li>
                <li class="breadcrumb-item active"><?= e($product['sku']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/stock_out/create.php?product_id=<?= $product['id'] ?>" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-box-arrow-up-right me-1"></i> Stock Out
        </a>
        <a href="<?= BASE_URL ?>modules/purchases/create.php?product_id=<?= $product['id'] ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-cart-plus me-1"></i> Purchase More
        </a>
        <a href="<?= BASE_URL ?>modules/products/edit.php?id=<?= $product['id'] ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit Product
        </a>
    </div>
</div>

<!-- Stock KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Current Available Stock</div>
                    <div class="stat-value text-<?= ($currentStock <= 0) ? 'danger' : (($currentStock <= $minStock) ? 'warning' : 'success') ?>">
                        <?= $currentStock ?> <span class="fs-6 text-muted fw-normal"><?= e($product['unit_short']) ?></span>
                    </div>
                </div>
                <div class="stat-icon-wrapper bg-primary-subtle text-primary">
                    <i class="bi bi-box-seam"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Min threshold: <strong><?= $minStock ?> <?= e($product['unit_short']) ?></strong>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Inventory Valuation</div>
                    <div class="stat-value text-dark"><?= formatCurrency($stockValuation) ?></div>
                </div>
                <div class="stat-icon-wrapper bg-success-subtle text-success">
                    <i class="bi bi-currency-rupee"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                @ <?= formatCurrency($product['purchase_price']) ?> cost / unit
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Lifetime Stock In</div>
                    <div class="stat-value text-info"><?= (float)$product['total_in'] ?> <span class="fs-6 text-muted fw-normal"><?= e($product['unit_short']) ?></span></div>
                </div>
                <div class="stat-icon-wrapper bg-info-subtle text-info">
                    <i class="bi bi-arrow-down-left-square"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Purchases, opening, returns
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Lifetime Stock Out</div>
                    <div class="stat-value text-secondary"><?= (float)$product['total_out'] ?> <span class="fs-6 text-muted fw-normal"><?= e($product['unit_short']) ?></span></div>
                </div>
                <div class="stat-icon-wrapper bg-secondary-subtle text-secondary">
                    <i class="bi bi-arrow-up-right-square"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Sales, office issues, repairs
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Product Master Specs -->
    <div class="col-lg-4">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-info-circle text-primary me-2"></i>Product Details</h6>
                <span class="badge bg-<?= $product['status'] === 'active' ? 'success' : 'secondary' ?>"><?= ucfirst(e($product['status'])) ?></span>
            </div>
            <div class="erp-card-body p-0">
                <table class="table table-sm erp-table mb-0">
                    <tbody>
                        <tr><th class="ps-3 text-muted">Product Code</th><td class="pe-3 fw-bold font-monospace"><?= e($product['product_code']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">SKU</th><td class="pe-3 fw-bold text-primary font-monospace"><?= e($product['sku']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Barcode</th><td class="pe-3 font-monospace"><?= e($product['barcode'] ?? '-') ?></td></tr>
                        <tr><th class="ps-3 text-muted">Category</th><td class="pe-3"><?= e($product['category_name']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Brand</th><td class="pe-3"><?= e($product['brand_name'] ?? 'Generic') ?></td></tr>
                        <tr><th class="ps-3 text-muted">Model Number</th><td class="pe-3"><?= e($product['model_number'] ?? '-') ?></td></tr>
                        <tr><th class="ps-3 text-muted">Base Unit</th><td class="pe-3"><?= e($product['unit_name']) ?> (<?= e($product['unit_short']) ?>)</td></tr>
                        <tr><th class="ps-3 text-muted">Cost Price</th><td class="pe-3"><?= formatCurrency($product['purchase_price']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Selling Price</th><td class="pe-3 fw-bold text-success"><?= formatCurrency($product['selling_price']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Damaged Stock</th><td class="pe-3 text-danger"><?= (float)$product['damaged_stock'] ?> <?= e($product['unit_short']) ?></td></tr>
                    </tbody>
                </table>
                <?php if (!empty($product['description'])): ?>
                    <div class="p-3 border-top bg-light">
                        <div class="small fw-semibold text-secondary mb-1">Notes / Description:</div>
                        <div class="small text-muted"><?= nl2br(e($product['description'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($conversions)): ?>
                    <div class="p-3 border-top">
                        <div class="small fw-semibold text-secondary mb-2">Packaging Conversions:</div>
                        <ul class="list-unstyled mb-0 small">
                            <?php foreach ($conversions as $c): ?>
                                <li class="text-dark">
                                    <i class="bi bi-box-seam me-1 text-primary"></i> 1 <?= e($c['unit_name']) ?> = <strong><?= (float)$c['conversion_factor'] ?></strong> <?= e($product['unit_short']) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Auditable Stock Ledger Table for Product -->
    <div class="col-lg-8">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-journal-text text-primary me-2"></i>Auditable Stock Ledger (Traceability)</h6>
                <span class="badge bg-light text-muted border"><?= count($ledgerEntries) ?> transactions</span>
            </div>
            <div class="erp-card-body p-0">
                <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
                    <table class="table erp-table">
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Type</th>
                                <th class="text-end">Prev</th>
                                <th class="text-center">Movement</th>
                                <th class="text-end">New Stock</th>
                                <th>Engineer</th>
                                <th>User</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ledgerEntries)): ?>
                                <tr><td colspan="8" class="text-center py-5 text-muted">No stock movements recorded for this product yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($ledgerEntries as $entry): ?>
                                    <?php 
                                        $isIn = ($entry['qty_in'] > 0);
                                        $badgeColor = match($entry['movement_type']) {
                                            'PURCHASE', 'OPENING', 'CUSTOMER_RETURN', 'ADJUSTMENT_ADD' => 'success',
                                            'SALE' => 'primary',
                                            'OFFICE_ISSUE' => 'info',
                                            'DAMAGED', 'LOST', 'ADJUSTMENT_SUB' => 'danger',
                                            default => 'secondary'
                                        };
                                    ?>
                                    <tr>
                                        <td class="text-nowrap small text-muted"><?= formatDateTime($entry['transaction_date']) ?></td>
                                        <td>
                                            <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border border-<?= $badgeColor ?>-subtle">
                                                <?= e(str_replace('_', ' ', $entry['movement_type'])) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-muted small"><?= (float)$entry['previous_stock'] ?></td>
                                        <td class="text-center">
                                            <?php if ($isIn): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">+<?= (float)$entry['qty_in'] ?> <?= e($entry['trans_unit_short']) ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold">-<?= (float)$entry['qty_out'] ?> <?= e($entry['trans_unit_short']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark"><?= (float)$entry['new_stock'] ?></td>
                                        <td class="small"><?= e($entry['engineer_name'] ?? '-') ?></td>
                                        <td class="small text-muted"><?= e($entry['recorded_by_user']) ?></td>
                                        <td class="small text-muted"><?= e($entry['remarks'] ?? $entry['reference_no'] ?? '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
