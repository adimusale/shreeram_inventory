<?php
/**
 * ShreeRamSoft Inventory ERP
 * Add New Product Master
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Add New Product';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$categories = $db->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$brands = $db->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$units = $db->query("SELECT id, name, short_name, is_base_unit FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

$nextCode = generateCode('PRD-', 'products', 'product_code');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $code = sanitizeInput($_POST['product_code'] ?? $nextCode);
    $name = sanitizeInput($_POST['name'] ?? '');
    $sku = strtoupper(sanitizeInput($_POST['sku'] ?? ''));
    $barcode = sanitizeInput($_POST['barcode'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $brandId = !empty($_POST['brand_id']) ? (int)$_POST['brand_id'] : null;
    $modelNo = sanitizeInput($_POST['model_number'] ?? '');
    $baseUnitId = (int)($_POST['base_unit_id'] ?? 0);
    $purchasePrice = (float)($_POST['purchase_price'] ?? 0.00);
    $sellingPrice = (float)($_POST['selling_price'] ?? 0.00);
    $minStock = (float)($_POST['min_stock_level'] ?? 5.00);
    $openingStock = (float)($_POST['opening_stock'] ?? 0.00);
    $desc = sanitizeInput($_POST['description'] ?? '');
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    // Secondary unit conversion
    $convUnitId = !empty($_POST['conv_unit_id']) ? (int)$_POST['conv_unit_id'] : null;
    $convFactor = !empty($_POST['conv_factor']) ? (float)$_POST['conv_factor'] : 0.0;

    // Validation
    if (empty($name)) {
        $errors[] = 'Product name is required.';
    }
    if (empty($sku)) {
        $errors[] = 'Product SKU is required.';
    } else {
        $stmtSku = $db->prepare("SELECT id FROM products WHERE sku = ?");
        $stmtSku->execute([$sku]);
        if ($stmtSku->fetch()) {
            $errors[] = "A product with SKU '{$sku}' already exists. SKU must be unique.";
        }
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid category.';
    }
    if ($baseUnitId <= 0) {
        $errors[] = 'Please select a valid base unit.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO products (
                    product_code, name, sku, barcode, category_id, brand_id, 
                    model_number, description, base_unit_id, purchase_price, 
                    selling_price, min_stock_level, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $code, $name, $sku, $barcode, $categoryId, $brandId,
                $modelNo, $desc, $baseUnitId, $purchasePrice,
                $sellingPrice, $minStock, $status
            ]);
            $productId = (int)$db->lastInsertId();

            // Initialize stock_balances
            $stmtInitBal = $db->prepare("
                INSERT INTO stock_balances (product_id, current_stock, damaged_stock, total_in, total_out)
                VALUES (?, 0.00, 0.00, 0.00, 0.00)
            ");
            $stmtInitBal->execute([$productId]);

            // Save secondary unit conversion if provided
            if ($convUnitId && $convUnitId !== $baseUnitId && $convFactor > 0) {
                $stmtConv = $db->prepare("
                    INSERT INTO product_unit_conversions (product_id, unit_id, conversion_factor)
                    VALUES (?, ?, ?)
                ");
                $stmtConv->execute([$productId, $convUnitId, $convFactor]);
            }

            // Handle Opening Stock via StockEngine (if specified)
            if ($openingStock > 0) {
                $stockEngine->recordStockIn([
                    'product_id'       => $productId,
                    'unit_id'          => $baseUnitId,
                    'quantity'         => $openingStock,
                    'movement_type'    => MOVE_OPENING,
                    'reference_type'   => 'stock_adjustments',
                    'reference_id'     => null,
                    'reference_no'     => 'OPENING-SETUP',
                    'unit_price'       => $purchasePrice,
                    'total_amount'     => ($purchasePrice * $openingStock),
                    'engineer_id'      => null,
                    'user_id'          => $currentUser['id'],
                    'remarks'          => 'Initial Opening Stock Setup',
                    'transaction_date' => date('Y-m-d H:i:s')
                ]);
            }

            $db->commit();
            logAudit('CREATE_PRODUCT', 'products', $productId, "Created product: {$name} (SKU: {$sku}), Opening Stock: {$openingStock}");
            setFlashMessage('success', "Product '{$name}' created successfully with SKU {$sku}.");
            redirect(BASE_URL . 'modules/products/view.php?id=' . $productId);
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Failed to save product: " . $e->getMessage();
        }
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Create New Product</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/products/index.php">Products</a></li>
                <li class="breadcrumb-item active">New Product</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/products/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Products
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Please fix the following errors:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="" class="no-double-submit">
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- Main Product Information -->
        <div class="col-lg-8">
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-info-circle text-primary me-2"></i>General Information</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Logitech K120 USB Keyboard" value="<?= e($_POST['name'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Product Code</label>
                            <input type="text" name="product_code" class="form-control font-monospace" value="<?= e($_POST['product_code'] ?? $nextCode) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">SKU (Stock Keeping Unit) <span class="text-danger">*</span></label>
                            <input type="text" name="sku" class="form-control font-monospace text-uppercase" placeholder="e.g. LOG-K120-BLK" value="<?= e($_POST['sku'] ?? '') ?>" required>
                            <span class="text-muted" style="font-size: 0.75rem;">Must be strictly unique.</span>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Barcode / EAN</label>
                            <input type="text" name="barcode" class="form-control font-monospace" placeholder="Scan or enter barcode" value="<?= e($_POST['barcode'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
                            <select name="category_id" class="form-select" required>
                                <option value="">Select Category...</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= (isset($_POST['category_id']) && (int)$_POST['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Brand / Manufacturer</label>
                            <select name="brand_id" class="form-select">
                                <option value="">Select Brand (Optional)...</option>
                                <?php foreach ($brands as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= (isset($_POST['brand_id']) && (int)$_POST['brand_id'] === (int)$b['id']) ? 'selected' : '' ?>>
                                        <?= e($b['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Model Number</label>
                            <input type="text" name="model_number" class="form-control" placeholder="e.g. K120 / CT8G4DFRA32A" value="<?= e($_POST['model_number'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Base Inventory Unit <span class="text-danger">*</span></label>
                            <select name="base_unit_id" class="form-select" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= (isset($_POST['base_unit_id']) && (int)$_POST['base_unit_id'] === (int)$u['id']) ? 'selected' : ($u['is_base_unit'] ? 'selected' : '') ?>>
                                        <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="text-muted" style="font-size: 0.75rem;">All stock transactions will calculate against this unit.</span>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Technical Specifications &amp; Notes</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="Specifications, warranty info, compatibility notes..."><?= e($_POST['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Multi-Unit Management & Packaging -->
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-box-seam text-secondary me-2"></i>Packaging &amp; Unit Conversion (Optional)</h6>
                </div>
                <div class="erp-card-body">
                    <p class="text-muted small">If this product is purchased or issued in secondary units (e.g. 1 Box contains 10 Keyboards), define it below:</p>
                    <div class="row g-3 align-items-center">
                        <div class="col-auto">
                            <span class="fw-bold small">1 Unit of:</span>
                        </div>
                        <div class="col-md-4">
                            <select name="conv_unit_id" class="form-select form-select-sm">
                                <option value="">None (Standard Base Unit Only)</option>
                                <?php foreach ($units as $u): ?>
                                    <?php if (!$u['is_base_unit']): ?>
                                        <option value="<?= $u['id'] ?>" <?= (isset($_POST['conv_unit_id']) && (int)$_POST['conv_unit_id'] === (int)$u['id']) ? 'selected' : '' ?>>
                                            <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-auto">
                            <span class="fw-bold small">=</span>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.0001" min="0" name="conv_factor" class="form-control form-control-sm" placeholder="e.g. 10" value="<?= e($_POST['conv_factor'] ?? '') ?>">
                        </div>
                        <div class="col-auto">
                            <span class="text-muted small">Base Units (e.g. Pieces)</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pricing, Initial Stock & Status -->
        <div class="col-lg-4">
            <!-- Pricing Card -->
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-currency-rupee text-success me-2"></i>Pricing &amp; Margins</h6>
                </div>
                <div class="erp-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Purchase / Cost Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="purchase_price" class="form-control" placeholder="0.00" value="<?= e($_POST['purchase_price'] ?? '0.00') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Selling / Retail Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="selling_price" class="form-control fw-bold text-success" placeholder="0.00" value="<?= e($_POST['selling_price'] ?? '0.00') ?>" required>
                    </div>
                </div>
            </div>

            <!-- Inventory Policy & Opening Stock -->
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-sliders text-primary me-2"></i>Stock Policy</h6>
                </div>
                <div class="erp-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Minimum Stock Alert Level</label>
                        <input type="number" step="1" min="0" name="min_stock_level" class="form-control" value="<?= e($_POST['min_stock_level'] ?? '5') ?>" required>
                        <span class="text-muted" style="font-size: 0.75rem;">Dashboard alert triggers when stock reaches or drops below this count.</span>
                    </div>

                    <div class="mb-3 p-3 bg-light rounded border">
                        <label class="form-label small fw-semibold text-primary">
                            <i class="bi bi-arrow-down-left-square me-1"></i> Initial Opening Stock
                        </label>
                        <input type="number" step="0.01" min="0" name="opening_stock" class="form-control" placeholder="0.00" value="<?= e($_POST['opening_stock'] ?? '0.00') ?>">
                        <span class="text-muted" style="font-size: 0.75rem;">Will automatically create a ledger opening entry.</span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product Status</label>
                        <select name="status" class="form-select">
                            <option value="active" <?= (($_POST['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= (($_POST['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-check-lg me-1"></i> Save Product
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
