<?php
/**
 * ShreeRamSoft Inventory ERP
 * Edit Product Master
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

$stmt = $db->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('danger', 'Product not found.');
    redirect(BASE_URL . 'modules/products/index.php');
}

$pageTitle = 'Edit Product: ' . $product['name'];

$categories = $db->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$brands = $db->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$units = $db->query("SELECT id, name, short_name, is_base_unit FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

// Existing unit conversion
$stmtConv = $db->prepare("SELECT * FROM product_unit_conversions WHERE product_id = ? LIMIT 1");
$stmtConv->execute([$productId]);
$existingConv = $stmtConv->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name = sanitizeInput($_POST['name'] ?? '');
    $sku = strtoupper(sanitizeInput($_POST['sku'] ?? ''));
    $barcode = sanitizeInput($_POST['barcode'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $brandId = !empty($_POST['brand_id']) ? (int)$_POST['brand_id'] : null;
    $modelNo = sanitizeInput($_POST['model_number'] ?? '');
    $baseUnitId = (int)($_POST['base_unit_id'] ?? $product['base_unit_id']);
    $purchasePrice = (float)($_POST['purchase_price'] ?? 0.00);
    $sellingPrice = (float)($_POST['selling_price'] ?? 0.00);
    $minStock = (float)($_POST['min_stock_level'] ?? 5.00);
    $desc = sanitizeInput($_POST['description'] ?? '');
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    // Unit conversion
    $convUnitId = !empty($_POST['conv_unit_id']) ? (int)$_POST['conv_unit_id'] : null;
    $convFactor = !empty($_POST['conv_factor']) ? (float)$_POST['conv_factor'] : 0.0;

    if (empty($name)) {
        $errors[] = 'Product name is required.';
    }
    if (empty($sku)) {
        $errors[] = 'Product SKU is required.';
    } else {
        $stmtChk = $db->prepare("SELECT id FROM products WHERE sku = ? AND id != ?");
        $stmtChk->execute([$sku, $productId]);
        if ($stmtChk->fetch()) {
            $errors[] = "A product with SKU '{$sku}' already exists.";
        }
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid category.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $stmtUpdate = $db->prepare("
                UPDATE products SET
                    name = ?, sku = ?, barcode = ?, category_id = ?, brand_id = ?,
                    model_number = ?, description = ?, base_unit_id = ?, purchase_price = ?,
                    selling_price = ?, min_stock_level = ?, status = ?
                WHERE id = ?
            ");
            $stmtUpdate->execute([
                $name, $sku, $barcode, $categoryId, $brandId,
                $modelNo, $desc, $baseUnitId, $purchasePrice,
                $sellingPrice, $minStock, $status, $productId
            ]);

            // Update or delete unit conversion
            $stmtDelConv = $db->prepare("DELETE FROM product_unit_conversions WHERE product_id = ?");
            $stmtDelConv->execute([$productId]);

            if ($convUnitId && $convUnitId !== $baseUnitId && $convFactor > 0) {
                $stmtInsConv = $db->prepare("
                    INSERT INTO product_unit_conversions (product_id, unit_id, conversion_factor)
                    VALUES (?, ?, ?)
                ");
                $stmtInsConv->execute([$productId, $convUnitId, $convFactor]);
            }

            $db->commit();
            logAudit('UPDATE_PRODUCT', 'products', $productId, "Updated product: {$name} (SKU: {$sku})");
            setFlashMessage('success', "Product '{$name}' updated successfully.");
            redirect(BASE_URL . 'modules/products/view.php?id=' . $productId);
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Failed to update product: " . $e->getMessage();
        }
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Edit Product: <?= e($product['name']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/products/index.php">Products</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $product['id'] ?>"><?= e($product['sku']) ?></a></li>
                <li class="breadcrumb-item active">Edit</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/products/view.php?id=<?= $product['id'] ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Cancel &amp; View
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
        <div class="col-lg-8">
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-pencil text-primary me-2"></i>Product Details</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?= e($_POST['name'] ?? $product['name']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Product Code</label>
                            <input type="text" class="form-control font-monospace bg-light" value="<?= e($product['product_code']) ?>" readonly>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">SKU <span class="text-danger">*</span></label>
                            <input type="text" name="sku" class="form-control font-monospace text-uppercase" value="<?= e($_POST['sku'] ?? $product['sku']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Barcode / EAN</label>
                            <input type="text" name="barcode" class="form-control font-monospace" value="<?= e($_POST['barcode'] ?? $product['barcode']) ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
                            <select name="category_id" class="form-select" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= ((int)($_POST['category_id'] ?? $product['category_id']) === (int)$cat['id']) ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Brand</label>
                            <select name="brand_id" class="form-select">
                                <option value="">Select Brand (Optional)...</option>
                                <?php foreach ($brands as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= ((int)($_POST['brand_id'] ?? $product['brand_id']) === (int)$b['id']) ? 'selected' : '' ?>>
                                        <?= e($b['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Model Number</label>
                            <input type="text" name="model_number" class="form-control" value="<?= e($_POST['model_number'] ?? $product['model_number']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Base Unit <span class="text-danger">*</span></label>
                            <select name="base_unit_id" class="form-select" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= ((int)($_POST['base_unit_id'] ?? $product['base_unit_id']) === (int)$u['id']) ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Description</label>
                            <textarea name="description" class="form-control" rows="3"><?= e($_POST['description'] ?? $product['description']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Packaging Conversions -->
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-box-seam text-secondary me-2"></i>Packaging &amp; Unit Conversion</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3 align-items-center">
                        <div class="col-auto"><span class="fw-bold small">1 Unit of:</span></div>
                        <div class="col-md-4">
                            <select name="conv_unit_id" class="form-select form-select-sm">
                                <option value="">None (Standard Base Unit Only)</option>
                                <?php foreach ($units as $u): ?>
                                    <?php if (!$u['is_base_unit']): ?>
                                        <option value="<?= $u['id'] ?>" <?= ((int)($_POST['conv_unit_id'] ?? ($existingConv['unit_id'] ?? 0)) === (int)$u['id']) ? 'selected' : '' ?>>
                                            <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-auto"><span class="fw-bold small">=</span></div>
                        <div class="col-md-3">
                            <input type="number" step="0.0001" min="0" name="conv_factor" class="form-control form-control-sm" placeholder="Factor" value="<?= e((string)($_POST['conv_factor'] ?? ($existingConv['conversion_factor'] ?? ''))) ?>">
                        </div>
                        <div class="col-auto"><span class="text-muted small">Base Units</span></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-currency-rupee text-success me-2"></i>Pricing</h6>
                </div>
                <div class="erp-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Purchase Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="purchase_price" class="form-control" value="<?= e((string)($_POST['purchase_price'] ?? $product['purchase_price'])) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Selling Price (₹)</label>
                        <input type="number" step="0.01" min="0" name="selling_price" class="form-control fw-bold text-success" value="<?= e((string)($_POST['selling_price'] ?? $product['selling_price'])) ?>" required>
                    </div>
                </div>
            </div>

            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-gear text-primary me-2"></i>Settings &amp; Policy</h6>
                </div>
                <div class="erp-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Minimum Stock Alert Level</label>
                        <input type="number" step="1" min="0" name="min_stock_level" class="form-control" value="<?= e((string)($_POST['min_stock_level'] ?? $product['min_stock_level'])) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product Status</label>
                        <select name="status" class="form-select">
                            <option value="active" <?= (($_POST['status'] ?? $product['status']) === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= (($_POST['status'] ?? $product['status']) === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-check-lg me-1"></i> Update Product
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
