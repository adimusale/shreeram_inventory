<?php
/**
 * ShreeRamSoft Inventory ERP
 * Record Product Return (Customer, Supplier, Office)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Record Product Return';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$products = $db->query("
    SELECT p.id, p.name, p.sku, p.selling_price, p.purchase_price, p.base_unit_id, u.name as unit_name, u.short_name as unit_short
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();

$customers = $db->query("SELECT id, name, phone FROM customers ORDER BY name ASC")->fetchAll();
$suppliers = $db->query("SELECT id, name, company_name FROM suppliers ORDER BY name ASC")->fetchAll();
$offices = $db->query("SELECT id, name, contact_person FROM offices WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$engineers = $db->query("SELECT id, name FROM engineers WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$units = $db->query("SELECT id, name, short_name FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

$nextReturnNo = generateCode('RET-', 'returns', 'return_no');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $returnNo = sanitizeInput($_POST['return_no'] ?? $nextReturnNo);
    $returnDate = sanitizeInput($_POST['return_date'] ?? date('Y-m-d'));
    $returnType = sanitizeInput($_POST['return_type'] ?? 'CUSTOMER_SALE_RETURN');
    $productId = (int)($_POST['product_id'] ?? 0);
    $unitId = (int)($_POST['unit_id'] ?? 0);
    $quantity = (float)($_POST['quantity'] ?? 0.0);
    $unitPrice = (float)($_POST['unit_price'] ?? 0.0);
    $condition = in_array($_POST['condition_type'] ?? 'reusable', ['reusable', 'damaged'], true) ? $_POST['condition_type'] : 'reusable';
    $reason = sanitizeInput($_POST['reason'] ?? '');
    $refNo = sanitizeInput($_POST['reference_no'] ?? '');

    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $officeId = !empty($_POST['office_id']) ? (int)$_POST['office_id'] : null;
    $engineerId = !empty($_POST['engineer_id']) ? (int)$_POST['engineer_id'] : null;

    if ($productId <= 0) {
        $errors[] = 'Please select a valid product.';
    }
    if ($quantity <= 0) {
        $errors[] = 'Return quantity must be greater than zero.';
    }
    if (empty($reason)) {
        $errors[] = 'Return reason is required.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $totalRefund = round($quantity * $unitPrice, 2);

            // 1. Insert return master
            $stmtRet = $db->prepare("
                INSERT INTO returns (
                    return_no, return_date, return_type, customer_id, 
                    supplier_id, office_id, engineer_id, reference_no, 
                    total_refund, reason, user_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtRet->execute([
                $returnNo, $returnDate, $returnType, $customerId,
                $supplierId, $officeId, $engineerId, $refNo,
                $totalRefund, $reason, $currentUser['id']
            ]);
            $returnId = (int)$db->lastInsertId();

            // 2. Resolve base quantity
            $resConv = $stockEngine->resolveBaseQuantity($productId, $unitId, $quantity);
            $baseQty = $resConv['base_qty'];

            // 3. Insert return item
            $stmtItem = $db->prepare("
                INSERT INTO return_items (
                    return_id, product_id, unit_id, quantity, 
                    base_quantity, unit_price, condition_type, remarks
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtItem->execute([
                $returnId, $productId, $unitId, $quantity,
                $baseQty, $unitPrice, $condition, $reason
            ]);

            // 4. Update Stock based on Condition & Return Type
            if ($condition === 'reusable') {
                // Reusable return
                if ($returnType === 'CUSTOMER_SALE_RETURN') {
                    // Increases available stock
                    $stockEngine->recordStockIn([
                        'product_id'       => $productId,
                        'unit_id'          => $unitId,
                        'quantity'         => $quantity,
                        'movement_type'    => MOVE_CUSTOMER_RETURN,
                        'reference_type'   => 'returns',
                        'reference_id'     => $returnId,
                        'reference_no'     => $returnNo,
                        'unit_price'       => $unitPrice,
                        'total_amount'     => $totalRefund,
                        'engineer_id'      => $engineerId,
                        'user_id'          => $currentUser['id'],
                        'remarks'          => "Customer Sales Return ({$condition}): {$reason}",
                        'transaction_date' => $returnDate . ' ' . date('H:i:s')
                    ]);
                } elseif ($returnType === 'OFFICE_RETURN') {
                    // Increases available stock
                    $stockEngine->recordStockIn([
                        'product_id'       => $productId,
                        'unit_id'          => $unitId,
                        'quantity'         => $quantity,
                        'movement_type'    => MOVE_OFFICE_RETURN,
                        'reference_type'   => 'returns',
                        'reference_id'     => $returnId,
                        'reference_no'     => $returnNo,
                        'unit_price'       => $unitPrice,
                        'total_amount'     => $totalRefund,
                        'engineer_id'      => $engineerId,
                        'user_id'          => $currentUser['id'],
                        'remarks'          => "Office Return ({$condition}): {$reason}",
                        'transaction_date' => $returnDate . ' ' . date('H:i:s')
                    ]);
                } elseif ($returnType === 'SUPPLIER_PURCHASE_RETURN') {
                    // Decreases available stock (we returned it back to supplier)
                    $stockEngine->recordStockOut([
                        'product_id'       => $productId,
                        'unit_id'          => $unitId,
                        'quantity'         => $quantity,
                        'movement_type'    => MOVE_SUPPLIER_RETURN,
                        'reference_type'   => 'returns',
                        'reference_id'     => $returnId,
                        'reference_no'     => $returnNo,
                        'unit_price'       => $unitPrice,
                        'total_amount'     => $totalRefund,
                        'engineer_id'      => $engineerId,
                        'user_id'          => $currentUser['id'],
                        'remarks'          => "Supplier Purchase Return: {$reason}",
                        'transaction_date' => $returnDate . ' ' . date('H:i:s')
                    ]);
                }
            } else {
                // DAMAGED CONDITION: Strict requirement: "Damaged returns must be recorded separately. Only physically reusable products should return to available stock."
                // Update damaged_stock bucket in stock_balances without increasing current_stock!
                $stmtDam = $db->prepare("
                    UPDATE stock_balances 
                    SET damaged_stock = damaged_stock + ?, last_updated = NOW() 
                    WHERE product_id = ?
                ");
                $stmtDam->execute([$baseQty, $productId]);

                // Record in audit log & notifications
                createNotification(
                    "Damaged Product Return Recorded",
                    "Returned product (ID: {$productId}, Qty: {$baseQty}) was marked DAMAGED and quarantined from available inventory.",
                    'warning',
                    'modules/products/view.php?id=' . $productId
                );
            }

            $db->commit();
            logAudit('PRODUCT_RETURN', 'returns', $returnId, "Recorded return {$returnNo} ({$returnType}, condition: {$condition})");
            setFlashMessage('success', "Return {$returnNo} recorded successfully (Condition: " . strtoupper($condition) . ").");
            redirect(BASE_URL . 'modules/returns/index.php');
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Failed to record return: " . $e->getMessage();
        }
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Record Product Return</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/returns/index.php">Returns</a></li>
                <li class="breadcrumb-item active">New Return</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/returns/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Returns
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Return Processing Error:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="erp-card">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-arrow-return-left text-primary me-2"></i>Product Return Specifications</h6>
                <span class="badge bg-light text-dark border font-monospace"><?= e($nextReturnNo) ?></span>
            </div>
            <div class="erp-card-body">
                <form method="POST" action="" class="no-double-submit">
                    <?= csrf_field() ?>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Return Reference #</label>
                            <input type="text" name="return_no" class="form-control font-monospace bg-light" value="<?= e($nextReturnNo) ?>" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Return Date <span class="text-danger">*</span></label>
                            <input type="date" name="return_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Return Type <span class="text-danger">*</span></label>
                            <select name="return_type" id="returnType" class="form-select fw-semibold" required onchange="handleReturnTypeChange()">
                                <option value="CUSTOMER_SALE_RETURN">Customer Sales Return</option>
                                <option value="OFFICE_RETURN">Office / Client Return</option>
                                <option value="SUPPLIER_PURCHASE_RETURN">Supplier Purchase Return</option>
                            </select>
                        </div>

                        <!-- Parties -->
                        <div class="col-md-6" id="retCustWrap">
                            <label class="form-label small fw-semibold">Customer</label>
                            <select name="customer_id" class="form-select">
                                <option value="">Select Customer...</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['phone']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6 d-none" id="retSuppWrap">
                            <label class="form-label small fw-semibold">Supplier</label>
                            <select name="supplier_id" class="form-select">
                                <option value="">Select Supplier...</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= e($s['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6 d-none" id="retOffWrap">
                            <label class="form-label small fw-semibold">Office / Client</label>
                            <select name="office_id" class="form-select">
                                <option value="">Select Office...</option>
                                <?php foreach ($offices as $o): ?>
                                    <option value="<?= $o['id'] ?>"><?= e($o['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Attributed Engineer</label>
                            <select name="engineer_id" class="form-select">
                                <option value="">Select Engineer (If Applicable)...</option>
                                <?php foreach ($engineers as $eng): ?>
                                    <option value="<?= $eng['id'] ?>"><?= e($eng['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Original Invoice / DC Ref #</label>
                            <input type="text" name="reference_no" class="form-control" placeholder="e.g. INV-0001 or DC-8812">
                        </div>

                        <!-- Product & Quantity -->
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Product <span class="text-danger">*</span></label>
                            <select name="product_id" id="retProduct" class="form-select" required onchange="onRetProdChange()">
                                <option value="">Select Product...</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= $p['id'] ?>" data-price="<?= (float)$p['selling_price'] ?>" data-unit="<?= $p['base_unit_id'] ?>">
                                        <?= e($p['name']) ?> (<?= e($p['sku']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Return Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="quantity" class="form-control" value="1" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Unit</label>
                            <select name="unit_id" id="retUnit" class="form-select">
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>"><?= e($u['name']) ?> (<?= e($u['short_name']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Refund / Valuation Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="unit_price" id="retPrice" class="form-control" value="0.00">
                        </div>

                        <!-- Physical Condition (Strict Business Rule) -->
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Physical Condition <span class="text-danger">*</span></label>
                            <select name="condition_type" class="form-select fw-bold" required>
                                <option value="reusable" class="text-success">Reusable (Working — Re-enters Sellable Stock)</option>
                                <option value="damaged" class="text-danger">Damaged / Defective (Quarantined in Damaged Stock)</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Reason for Return <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control" rows="2" placeholder="e.g. Client purchased incorrect specification; sealed box returned..." required></textarea>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Process Return
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function handleReturnTypeChange() {
    const type = document.getElementById('returnType').value;
    const cust = document.getElementById('retCustWrap');
    const supp = document.getElementById('retSuppWrap');
    const off = document.getElementById('retOffWrap');

    cust.classList.add('d-none');
    supp.classList.add('d-none');
    off.classList.add('d-none');

    if (type === 'CUSTOMER_SALE_RETURN') {
        cust.classList.remove('d-none');
    } else if (type === 'SUPPLIER_PURCHASE_RETURN') {
        supp.classList.remove('d-none');
    } else {
        off.classList.remove('d-none');
    }
}

function onRetProdChange() {
    const sel = document.getElementById('retProduct');
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        document.getElementById('retPrice').value = opt.getAttribute('data-price') || '0.00';
        document.getElementById('retUnit').value = opt.getAttribute('data-unit');
    }
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
