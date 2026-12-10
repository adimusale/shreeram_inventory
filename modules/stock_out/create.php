<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock Out Transaction Entry
 * 
 * Enforces:
 * - Mandatory Engineer attribution
 * - Available stock verification & negative stock prevention
 * - Row locking and atomic deduction via StockEngine
 * - Customer / Office linking
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Record Stock Out';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$engineers = $db->query("SELECT id, engineer_code, name FROM engineers WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$products = $db->query("
    SELECT p.id, p.name, p.sku, p.selling_price, p.base_unit_id, u.name as unit_name, u.short_name as unit_short, COALESCE(sb.current_stock, 0.00) as current_stock
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();
$customers = $db->query("SELECT id, customer_code, name, phone FROM customers ORDER BY name ASC")->fetchAll();
$offices = $db->query("SELECT id, office_code, name, contact_person FROM offices WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$units = $db->query("SELECT id, name, short_name, is_base_unit FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

$nextStockOutNo = generateCode('SO-', 'stock_outs', 'stock_out_no');
$selectedProductId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$selectedEngineerId = !empty($_GET['engineer_id']) ? (int)$_GET['engineer_id'] : ($currentUser['engineer_id'] ?? 0);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $stockOutNo = sanitizeInput($_POST['stock_out_no'] ?? $nextStockOutNo);
    $stockOutDate = sanitizeInput($_POST['stock_out_date'] ?? date('Y-m-d H:i:s'));
    $stockOutType = sanitizeInput($_POST['stock_out_type'] ?? '');
    $engineerId = (int)($_POST['engineer_id'] ?? 0);
    $productId = (int)($_POST['product_id'] ?? 0);
    $unitId = (int)($_POST['unit_id'] ?? 0);
    $quantity = (float)($_POST['quantity'] ?? 0.0);
    $unitPrice = (float)($_POST['unit_price'] ?? 0.0);
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $officeId = !empty($_POST['office_id']) ? (int)$_POST['office_id'] : null;
    $paymentStatus = sanitizeInput($_POST['payment_status'] ?? 'N/A');
    $remarks = sanitizeInput($_POST['remarks'] ?? '');

    // 1. Mandatory Engineer check
    if ($engineerId <= 0) {
        $errors[] = 'CRITICAL REQUIREMENT: An Engineer must be selected for every stock-out transaction.';
    }

    // 2. Product and Quantity checks
    if ($productId <= 0) {
        $errors[] = 'Please select a valid product.';
    }
    if ($unitId <= 0) {
        $errors[] = 'Please select a transaction unit.';
    }
    if ($quantity <= 0) {
        $errors[] = 'Issue Quantity must be greater than zero.';
    }
    if (!in_array($stockOutType, STOCK_OUT_TYPES, true)) {
        $errors[] = 'Please choose a valid Stock Out Type.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Check for duplicate transaction number
            $stmtChk = $db->prepare("SELECT id FROM stock_outs WHERE stock_out_no = ?");
            $stmtChk->execute([$stockOutNo]);
            if ($stmtChk->fetch()) {
                $stockOutNo = generateCode('SO-', 'stock_outs', 'stock_out_no');
            }

            // Map Stock Out Type to Stock Movement Type
            $movementType = match($stockOutType) {
                'Direct Customer Sale'    => MOVE_SALE,
                'Office / Client Issue'   => MOVE_OFFICE_ISSUE,
                'Repair / Service Usage'  => MOVE_REPAIR_USAGE,
                'Internal Shop Usage'     => MOVE_SHOP_USAGE,
                'Damaged Product'         => MOVE_DAMAGED,
                'Lost Product'            => MOVE_LOST,
                default                   => MOVE_OTHER_ISSUE
            };

            $totalAmount = round($quantity * $unitPrice, 2);

            // Calculate base quantity
            $convRes = $stockEngine->resolveBaseQuantity($productId, $unitId, $quantity);
            $baseQty = $convRes['base_qty'];

            // 1. Insert into stock_outs master
            $stmtSO = $db->prepare("
                INSERT INTO stock_outs (
                    stock_out_no, stock_out_date, stock_out_type, engineer_id, 
                    customer_id, office_id, product_id, unit_id, unit_qty, 
                    base_qty, unit_price, total_amount, payment_status, user_id, remarks
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtSO->execute([
                $stockOutNo, $stockOutDate, $stockOutType, $engineerId,
                $customerId, $officeId, $productId, $unitId, $quantity,
                $baseQty, $unitPrice, $totalAmount, $paymentStatus, $currentUser['id'], $remarks
            ]);
            $stockOutId = (int)$db->lastInsertId();

            // 2. Call StockEngine to perform atomic row-level locked stock deduction & ledger insertion
            // This strictly checks available stock and throws UnderflowException if balance would become negative!
            $stockEngine->recordStockOut([
                'product_id'       => $productId,
                'unit_id'          => $unitId,
                'quantity'         => $quantity,
                'movement_type'    => $movementType,
                'reference_type'   => 'stock_outs',
                'reference_id'     => $stockOutId,
                'reference_no'     => $stockOutNo,
                'unit_price'       => $unitPrice,
                'total_amount'     => $totalAmount,
                'engineer_id'      => $engineerId,
                'user_id'          => $currentUser['id'],
                'remarks'          => "{$stockOutType}: {$remarks}",
                'transaction_date' => $stockOutDate
            ]);

            $db->commit();

            logAudit(
                'STOCK_OUT', 
                'stock_outs', 
                $stockOutId, 
                "Recorded Stock Out {$stockOutNo} ({$stockOutType}): {$quantity} units by Engineer ID #{$engineerId}"
            );

            setFlashMessage('success', "Stock Out {$stockOutNo} recorded successfully! Inventory balances updated.");
            redirect(BASE_URL . 'modules/stock_out/view.php?id=' . $stockOutId);
        } catch (UnderflowException $ue) {
            $db->rollBack();
            $errors[] = $ue->getMessage();
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Stock Out transaction failed: " . $e->getMessage();
        }
    }
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Record Stock Out Transaction</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/stock_out/index.php">Stock Out</a></li>
                <li class="breadcrumb-item active">New Issue</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/stock_out/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Stock Out Register
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Stock Out Error:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="" class="no-double-submit" id="stockOutForm">
    <?= csrf_field() ?>

    <div class="row g-4">
        <!-- Stock Out Transaction Details -->
        <div class="col-lg-8">
            <div class="erp-card mb-4">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-arrow-up-right-square text-danger me-2"></i>Issue &amp; Product Specification</h6>
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle font-monospace"><?= e($nextStockOutNo) ?></span>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Transaction ID</label>
                            <input type="text" name="stock_out_no" class="form-control font-monospace bg-light" value="<?= e($_POST['stock_out_no'] ?? $nextStockOutNo) ?>" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Date &amp; Time <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="stock_out_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Stock Out Type <span class="text-danger">*</span></label>
                            <select name="stock_out_type" id="stockOutType" class="form-select fw-semibold" required onchange="handleTypeChange()">
                                <?php foreach (STOCK_OUT_TYPES as $type): ?>
                                    <option value="<?= e($type) ?>" <?= (($_POST['stock_out_type'] ?? '') === $type) ? 'selected' : '' ?>>
                                        <?= e($type) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Product Selection & Live Stock -->
                        <div class="col-md-12">
                            <label class="form-label small fw-semibold">Product Name <span class="text-danger">*</span></label>
                            <select name="product_id" id="productId" class="form-select select2" required onchange="loadProductStock(this.value)">
                                <option value="">Select Product...</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= $p['id'] ?>" <?= ($selectedProductId === (int)$p['id']) ? 'selected' : '' ?>>
                                        <?= e($p['name']) ?> (SKU: <?= e($p['sku']) ?>) — Available: <?= (float)$p['current_stock'] ?> <?= e($p['unit_short']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Real-time stock display alert box -->
                        <div class="col-12" id="stockAlertBox" style="display: none;">
                            <div class="p-3 bg-light rounded border d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="text-secondary small d-block">Current Available Shop Stock:</span>
                                    <h4 class="mb-0 fw-bold" id="liveStockDisplay">0</h4>
                                </div>
                                <div class="text-end">
                                    <span class="text-secondary small d-block">Default Selling Price:</span>
                                    <div class="fs-5 fw-bold text-success" id="livePriceDisplay">₹0.00</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Issue Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="quantity" id="issueQty" class="form-control fw-bold" placeholder="0.00" value="<?= e($_POST['quantity'] ?? '1') ?>" required oninput="calculateTotal()">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Unit <span class="text-danger">*</span></label>
                            <select name="unit_id" id="unitId" class="form-select" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= $u['is_base_unit'] ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?> (<?= e($u['short_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Unit Selling Price (₹)</label>
                            <input type="number" step="0.01" min="0" name="unit_price" id="unitPrice" class="form-control" placeholder="0.00" value="<?= e($_POST['unit_price'] ?? '0.00') ?>" oninput="calculateTotal()">
                        </div>

                        <!-- Client or Office Dropdown (Dynamic based on Type) -->
                        <div class="col-md-6" id="customerWrapper">
                            <label class="form-label small fw-semibold">Customer (For Sales)</label>
                            <select name="customer_id" class="form-select">
                                <option value="">Walk-in / Cash Customer</option>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['phone']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6" id="officeWrapper">
                            <label class="form-label small fw-semibold">Office / Client (For Office Issue)</label>
                            <select name="office_id" class="form-select">
                                <option value="">Select Office / Client...</option>
                                <?php foreach ($offices as $o): ?>
                                    <option value="<?= $o['id'] ?>"><?= e($o['name']) ?> (Contact: <?= e($o['contact_person']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Remarks &amp; Reason</label>
                            <textarea name="remarks" class="form-control" rows="2" placeholder="Service ticket number, client requirement, breakdown reason..."><?= e($_POST['remarks'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attribution & Execution Sidebar -->
        <div class="col-lg-4">
            <!-- Mandatory Engineer Attribution Card -->
            <div class="erp-card mb-4 border-primary">
                <div class="erp-card-header bg-primary-subtle">
                    <h6 class="erp-card-title text-primary"><i class="bi bi-person-check-fill me-2"></i>Responsible Engineer <span class="text-danger">*</span></h6>
                </div>
                <div class="erp-card-body">
                    <p class="text-muted small mb-2">
                        <strong>Mandatory Policy:</strong> Every stock dispatch must be tied to an authorized engineer who takes responsibility for the hardware.
                    </p>
                    <div class="mb-3">
                        <select name="engineer_id" id="engineerId" class="form-select fw-bold" required>
                            <option value="">-- Choose Responsible Engineer --</option>
                            <?php foreach ($engineers as $eng): ?>
                                <option value="<?= $eng['id'] ?>" <?= ($selectedEngineerId === (int)$eng['id']) ? 'selected' : '' ?>>
                                    <?= e($eng['name']) ?> (<?= e($eng['engineer_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="small text-muted p-2 bg-light rounded">
                        Entered By (User): <strong><?= e($currentUser['full_name']) ?> (@<?= e($currentUser['username']) ?>)</strong>
                    </div>
                </div>
            </div>

            <!-- Financial Card -->
            <div class="erp-card">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-cash text-success me-2"></i>Billing &amp; Payment</h6>
                </div>
                <div class="erp-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Total Transaction Amount (₹)</label>
                        <input type="text" id="totalAmountDisp" class="form-control fw-bold text-success fs-5" value="₹0.00" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Payment Status</label>
                        <select name="payment_status" class="form-select">
                            <option value="Paid">Paid</option>
                            <option value="Unpaid / Due">Unpaid / Due</option>
                            <option value="Covered under AMC">Covered under AMC</option>
                            <option value="Internal Expense">Internal Expense</option>
                            <option value="N/A">Not Applicable</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 py-3 fw-bold fs-6">
                        <i class="bi bi-check2-circle me-1"></i> Authorize &amp; Deduct Stock
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
let currentProductAvailableStock = 0;

function loadProductStock(productId) {
    if (!productId) {
        document.getElementById('stockAlertBox').style.display = 'none';
        return;
    }

    fetch('<?= BASE_URL ?>api/get_product_stock.php?product_id=' + productId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const p = data.product;
                currentProductAvailableStock = p.current_stock;
                
                document.getElementById('stockAlertBox').style.display = 'block';
                const stockDisplay = document.getElementById('liveStockDisplay');
                stockDisplay.textContent = p.current_stock + ' ' + p.base_unit_short;
                
                if (p.current_stock <= 0) {
                    stockDisplay.className = 'mb-0 fw-bold text-danger';
                } else if (p.current_stock <= p.min_stock_level) {
                    stockDisplay.className = 'mb-0 fw-bold text-warning';
                } else {
                    stockDisplay.className = 'mb-0 fw-bold text-success';
                }

                document.getElementById('livePriceDisplay').textContent = '₹' + p.selling_price.toLocaleString('en-IN', {minimumFractionDigits: 2});
                document.getElementById('unitPrice').value = p.selling_price.toFixed(2);
                document.getElementById('unitId').value = p.base_unit_id;
                
                calculateTotal();
            }
        })
        .catch(err => console.error('Stock fetch error:', err));
}

function calculateTotal() {
    const qty = parseFloat(document.getElementById('issueQty').value) || 0;
    const price = parseFloat(document.getElementById('unitPrice').value) || 0;
    const total = qty * price;
    document.getElementById('totalAmountDisp').value = '₹' + total.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function handleTypeChange() {
    const type = document.getElementById('stockOutType').value;
    const custWrap = document.getElementById('customerWrapper');
    const offWrap = document.getElementById('officeWrapper');

    if (type === 'Direct Customer Sale') {
        custWrap.style.display = 'block';
        offWrap.style.display = 'none';
    } else if (type === 'Office / Client Issue') {
        custWrap.style.display = 'none';
        offWrap.style.display = 'block';
    } else {
        custWrap.style.display = 'block';
        offWrap.style.display = 'block';
    }
}

// Client-side negative stock validation guard
document.getElementById('stockOutForm').addEventListener('submit', function(e) {
    const qty = parseFloat(document.getElementById('issueQty').value) || 0;
    if (currentProductAvailableStock !== null && qty > currentProductAvailableStock) {
        if (!confirm(`Warning: Requested quantity (${qty}) exceeds currently available stock (${currentProductAvailableStock}). Negative stock will be rejected by the server. Do you still wish to submit?`)) {
            e.preventDefault();
            this.dataset.submitted = 'false';
            const btn = this.querySelector('button[type="submit"]');
            if (btn) btn.disabled = false;
        }
    }
});

document.addEventListener('DOMContentLoaded', function() {
    handleTypeChange();
    const initProdId = document.getElementById('productId').value;
    if (initProdId) {
        loadProductStock(initProdId);
    }
});
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
