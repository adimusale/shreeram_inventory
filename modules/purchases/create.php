<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock In — Multi-Product Purchase Invoice Entry
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Stock In — Purchase Entry';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$suppliers = $db->query("SELECT id, name, company_name, phone FROM suppliers WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$products = $db->query("
    SELECT p.id, p.name, p.sku, p.purchase_price, p.base_unit_id, u.name as base_unit_name, u.short_name as base_unit_short
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();
$units = $db->query("SELECT id, name, short_name, is_base_unit FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

$nextPurchaseNo = generateCode('PUR-', 'purchases', 'purchase_no');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $purchaseNo = sanitizeInput($_POST['purchase_no'] ?? $nextPurchaseNo);
    $purchaseDate = sanitizeInput($_POST['purchase_date'] ?? date('Y-m-d'));
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $invoiceNo = sanitizeInput($_POST['invoice_no'] ?? '');
    $paymentStatus = in_array($_POST['payment_status'] ?? 'paid', ['paid', 'partial', 'unpaid'], true) ? $_POST['payment_status'] : 'paid';
    $paymentMethod = sanitizeInput($_POST['payment_method'] ?? 'Cash');
    $paidAmount = (float)($_POST['paid_amount'] ?? 0.00);
    $remarks = sanitizeInput($_POST['remarks'] ?? '');

    $itemProducts = $_POST['item_product_id'] ?? [];
    $itemUnits = $_POST['item_unit_id'] ?? [];
    $itemQuantities = $_POST['item_quantity'] ?? [];
    $itemPrices = $_POST['item_price'] ?? [];
    $itemTaxes = $_POST['item_tax'] ?? [];
    $itemDiscounts = $_POST['item_discount'] ?? [];

    if ($supplierId <= 0) {
        $errors[] = 'Please select a valid supplier.';
    }
    if (empty($invoiceNo)) {
        $errors[] = 'Supplier Invoice Number is required.';
    }
    if (empty($itemProducts) || count($itemProducts) === 0) {
        $errors[] = 'Please add at least one product to the purchase entry.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Check for duplicate purchase number
            $stmtChk = $db->prepare("SELECT id FROM purchases WHERE purchase_no = ?");
            $stmtChk->execute([$purchaseNo]);
            if ($stmtChk->fetch()) {
                $purchaseNo = generateCode('PUR-', 'purchases', 'purchase_no');
            }

            // Calculate overall totals
            $subtotal = 0.00;
            $taxTotal = 0.00;
            $discountTotal = 0.00;
            $grandTotal = 0.00;

            $itemsData = [];

            for ($i = 0; $i < count($itemProducts); $i++) {
                $pId = (int)($itemProducts[$i] ?? 0);
                $uId = (int)($itemUnits[$i] ?? 0);
                $qty = (float)($itemQuantities[$i] ?? 0);
                $price = (float)($itemPrices[$i] ?? 0);
                $taxPct = (float)($itemTaxes[$i] ?? 0);
                $discPct = (float)($itemDiscounts[$i] ?? 0);

                if ($pId <= 0 || $qty <= 0) {
                    continue;
                }

                $rowSubtotal = round($qty * $price, 2);
                $rowDiscount = round($rowSubtotal * ($discPct / 100), 2);
                $taxableAmount = $rowSubtotal - $rowDiscount;
                $rowTax = round($taxableAmount * ($taxPct / 100), 2);
                $rowTotal = round($taxableAmount + $rowTax, 2);

                $subtotal += $rowSubtotal;
                $discountTotal += $rowDiscount;
                $taxTotal += $rowTax;
                $grandTotal += $rowTotal;

                $itemsData[] = [
                    'product_id'   => $pId,
                    'unit_id'      => $uId,
                    'quantity'     => $qty,
                    'unit_price'   => $price,
                    'tax_percent'  => $taxPct,
                    'discount_pct' => $discPct,
                    'total_amount' => $rowTotal
                ];
            }

            if (empty($itemsData)) {
                throw new InvalidArgumentException("No valid product line items were submitted.");
            }

            if ($paymentStatus === 'paid') {
                $paidAmount = $grandTotal;
            } elseif ($paymentStatus === 'unpaid') {
                $paidAmount = 0.00;
            }

            // 1. Insert into purchases master
            $stmtPur = $db->prepare("
                INSERT INTO purchases (
                    purchase_no, purchase_date, supplier_id, invoice_no, 
                    subtotal, tax_amount, discount_amount, grand_total, 
                    paid_amount, payment_status, payment_method, remarks, user_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtPur->execute([
                $purchaseNo, $purchaseDate, $supplierId, $invoiceNo,
                $subtotal, $taxTotal, $discountTotal, $grandTotal,
                $paidAmount, $paymentStatus, $paymentMethod, $remarks, $currentUser['id']
            ]);
            $purchaseId = (int)$db->lastInsertId();

            // 2. Insert items and update stock via StockEngine
            $stmtItem = $db->prepare("
                INSERT INTO purchase_items (
                    purchase_id, product_id, unit_id, quantity, base_quantity, 
                    unit_price, tax_percent, discount_percent, total_amount
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($itemsData as $item) {
                // Resolve base quantity
                $res = $stockEngine->resolveBaseQuantity($item['product_id'], $item['unit_id'], $item['quantity']);
                $baseQty = $res['base_qty'];

                // Insert purchase item
                $stmtItem->execute([
                    $purchaseId,
                    $item['product_id'],
                    $item['unit_id'],
                    $item['quantity'],
                    $baseQty,
                    $item['unit_price'],
                    $item['tax_percent'],
                    $item['discount_pct'],
                    $item['total_amount']
                ]);

                // Call StockEngine to increment stock and update ledger
                $stockEngine->recordStockIn([
                    'product_id'       => $item['product_id'],
                    'unit_id'          => $item['unit_id'],
                    'quantity'         => $item['quantity'],
                    'movement_type'    => MOVE_PURCHASE,
                    'reference_type'   => 'purchases',
                    'reference_id'     => $purchaseId,
                    'reference_no'     => $purchaseNo,
                    'unit_price'       => $item['unit_price'],
                    'total_amount'     => $item['total_amount'],
                    'engineer_id'      => null,
                    'user_id'          => $currentUser['id'],
                    'remarks'          => "Purchase Invoice #{$invoiceNo} from Supplier",
                    'transaction_date' => $purchaseDate . ' ' . date('H:i:s')
                ]);
            }

            // 3. Update supplier current balance if unpaid
            $dueAmount = round($grandTotal - $paidAmount, 2);
            if ($dueAmount > 0) {
                $stmtBal = $db->prepare("UPDATE suppliers SET current_balance = current_balance + ? WHERE id = ?");
                $stmtBal->execute([$dueAmount, $supplierId]);
            }

            $db->commit();
            logAudit('CREATE_PURCHASE', 'purchases', $purchaseId, "Recorded purchase {$purchaseNo} (Total: ₹{$grandTotal}, Items: " . count($itemsData) . ")");
            setFlashMessage('success', "Stock In recorded successfully! Purchase Order {$purchaseNo} committed to stock ledger.");
            redirect(BASE_URL . 'modules/purchases/view.php?id=' . $purchaseId);
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Purchase transaction failed: " . $e->getMessage();
        }
    }
}

// Convert products to JSON for instant auto-fill in JavaScript
$productsJson = json_encode(array_map(function($p) {
    return [
        'id' => (int)$p['id'],
        'name' => $p['name'],
        'sku' => $p['sku'],
        'price' => (float)$p['purchase_price'],
        'base_unit_id' => (int)$p['base_unit_id'],
        'base_unit_short' => $p['base_unit_short']
    ];
}, $products));

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock In — Purchase Invoice Entry</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/purchases/index.php">Purchases</a></li>
                <li class="breadcrumb-item active">New Stock In</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/purchases/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Back to Purchases
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Please fix the following issues:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="" id="purchaseForm" class="no-double-submit">
    <?= csrf_field() ?>

    <!-- Invoice Header Details -->
    <div class="erp-card mb-4">
        <div class="erp-card-header">
            <h6 class="erp-card-title"><i class="bi bi-receipt text-primary me-2"></i>Purchase &amp; Supplier Information</h6>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace"><?= e($nextPurchaseNo) ?></span>
        </div>
        <div class="erp-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Purchase Order No <span class="text-danger">*</span></label>
                    <input type="text" name="purchase_no" class="form-control font-monospace" value="<?= e($_POST['purchase_no'] ?? $nextPurchaseNo) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Purchase Date <span class="text-danger">*</span></label>
                    <input type="date" name="purchase_date" class="form-control" value="<?= e($_POST['purchase_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Supplier <span class="text-danger">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">Select Supplier...</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ((int)($_POST['supplier_id'] ?? 0) === (int)$s['id']) ? 'selected' : '' ?>>
                                <?= e($s['name']) ?> (<?= e($s['phone']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Supplier Invoice No <span class="text-danger">*</span></label>
                    <input type="text" name="invoice_no" class="form-control" placeholder="e.g. INV-98124" value="<?= e($_POST['invoice_no'] ?? '') ?>" required>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Line Items -->
    <div class="erp-card mb-4">
        <div class="erp-card-header">
            <h6 class="erp-card-title"><i class="bi bi-box-seam text-primary me-2"></i>Purchased Products &amp; Stock In Items</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addRowBtn">
                <i class="bi bi-plus-lg me-1"></i> Add Another Product
            </button>
        </div>
        <div class="erp-card-body p-0">
            <div class="table-responsive">
                <table class="table erp-table mb-0" id="itemsTable">
                    <thead>
                        <tr>
                            <th style="min-width: 260px;">Product <span class="text-danger">*</span></th>
                            <th style="min-width: 130px;">Unit</th>
                            <th style="width: 110px;">Quantity <span class="text-danger">*</span></th>
                            <th style="width: 130px;">Rate (₹) <span class="text-danger">*</span></th>
                            <th style="width: 100px;">Tax %</th>
                            <th style="width: 100px;">Disc %</th>
                            <th style="width: 140px;" class="text-end">Total Amount (₹)</th>
                            <th style="width: 50px;" class="text-center"></th>
                        </tr>
                    </thead>
                    <tbody id="itemsTableBody">
                        <!-- Dynamic items will be added here -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Summary & Payment Details -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="erp-card h-100">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-credit-card text-primary me-2"></i>Payment Details &amp; Notes</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Payment Status</label>
                            <select name="payment_status" id="paymentStatus" class="form-select" onchange="togglePaidAmount()">
                                <option value="paid">Fully Paid</option>
                                <option value="partial">Partially Paid</option>
                                <option value="unpaid">Unpaid / Credit</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <option value="Cash">Cash</option>
                                <option value="UPI / Online">UPI / Online</option>
                                <option value="Bank Transfer">Bank Transfer / NEFT</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Credit">Credit / Due</option>
                            </select>
                        </div>
                        <div class="col-md-6" id="paidAmountWrapper">
                            <label class="form-label small fw-semibold">Paid Amount (₹)</label>
                            <input type="number" step="0.01" min="0" name="paid_amount" id="paidAmount" class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label small fw-semibold">Remarks / Internal Notes</label>
                            <textarea name="remarks" class="form-control" rows="2" placeholder="Delivery notes, warranty terms, invoice remarks..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-card h-100">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-calculator text-success me-2"></i>Invoice Financial Summary</h6>
                </div>
                <div class="erp-card-body">
                    <table class="table table-borderless small mb-3">
                        <tbody>
                            <tr>
                                <td class="text-muted">Subtotal (Gross):</td>
                                <td class="text-end fw-semibold" id="dispSubtotal">₹0.00</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total Discount:</td>
                                <td class="text-end text-danger fw-semibold" id="dispDiscount">₹0.00</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total Tax (GST):</td>
                                <td class="text-end text-secondary fw-semibold" id="dispTax">₹0.00</td>
                            </tr>
                            <tr class="border-top">
                                <td class="fs-5 fw-bold text-dark pt-2">Grand Total:</td>
                                <td class="fs-5 fw-bold text-primary text-end pt-2" id="dispGrandTotal">₹0.00</td>
                            </tr>
                        </tbody>
                    </table>

                    <button type="submit" class="btn btn-primary w-100 py-3 fw-bold fs-6">
                        <i class="bi bi-check-circle-fill me-2"></i> Commit Stock In &amp; Save Purchase
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const productsCatalog = <?= $productsJson ?>;
const allUnits = <?= json_encode($units) ?>;

function createRow(preselectProdId = null) {
    const tbody = document.getElementById('itemsTableBody');
    const tr = document.createElement('tr');

    let prodOptions = '<option value="">Select Product...</option>';
    productsCatalog.forEach(p => {
        const sel = (preselectProdId && preselectProdId === p.id) ? 'selected' : '';
        prodOptions += `<option value="${p.id}" data-price="${p.price}" data-unit="${p.base_unit_id}" ${sel}>${p.name} (${p.sku})</option>`;
    });

    let unitOptions = '';
    allUnits.forEach(u => {
        unitOptions += `<option value="${u.id}">${u.name} (${u.short_name})</option>`;
    });

    tr.innerHTML = `
        <td>
            <select name="item_product_id[]" class="form-select form-select-sm product-select" required onchange="onProductSelect(this)">
                ${prodOptions}
            </select>
        </td>
        <td>
            <select name="item_unit_id[]" class="form-select form-select-sm unit-select">
                ${unitOptions}
            </select>
        </td>
        <td>
            <input type="number" step="0.01" min="0.01" name="item_quantity[]" class="form-control form-control-sm qty-input" value="1" required oninput="calculateTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_price[]" class="form-control form-control-sm price-input" value="0.00" required oninput="calculateTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_tax[]" class="form-control form-control-sm tax-input" value="0" oninput="calculateTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_discount[]" class="form-control form-control-sm disc-input" value="0" oninput="calculateTotals()">
        </td>
        <td class="text-end fw-bold row-total">
            ₹0.00
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger btn-action-icon" onclick="removeRow(this)">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(tr);

    if (preselectProdId) {
        const pSel = tr.querySelector('.product-select');
        onProductSelect(pSel);
    }
}

function onProductSelect(selectElem) {
    const tr = selectElem.closest('tr');
    const selectedOption = selectElem.options[selectElem.selectedIndex];
    const price = selectedOption.getAttribute('data-price') || '0.00';
    const baseUnit = selectedOption.getAttribute('data-unit');

    tr.querySelector('.price-input').value = price;
    if (baseUnit) {
        tr.querySelector('.unit-select').value = baseUnit;
    }
    calculateTotals();
}

function removeRow(btn) {
    const tbody = document.getElementById('itemsTableBody');
    if (tbody.querySelectorAll('tr').length <= 1) {
        alert('At least one product line item is required.');
        return;
    }
    btn.closest('tr').remove();
    calculateTotals();
}

function calculateTotals() {
    let subtotal = 0;
    let totalDiscount = 0;
    let totalTax = 0;
    let grandTotal = 0;

    const rows = document.querySelectorAll('#itemsTableBody tr');
    rows.forEach(tr => {
        const qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
        const price = parseFloat(tr.querySelector('.price-input').value) || 0;
        const taxPct = parseFloat(tr.querySelector('.tax-input').value) || 0;
        const discPct = parseFloat(tr.querySelector('.disc-input').value) || 0;

        const rowSubtotal = qty * price;
        const rowDiscount = rowSubtotal * (discPct / 100);
        const taxable = rowSubtotal - rowDiscount;
        const rowTax = taxable * (taxPct / 100);
        const rowTotal = taxable + rowTax;

        subtotal += rowSubtotal;
        totalDiscount += rowDiscount;
        totalTax += rowTax;
        grandTotal += rowTotal;

        tr.querySelector('.row-total').textContent = '₹' + rowTotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    });

    document.getElementById('dispSubtotal').textContent = '₹' + subtotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispDiscount').textContent = '₹' + totalDiscount.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispTax').textContent = '₹' + totalTax.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispGrandTotal').textContent = '₹' + grandTotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    const paymentStatus = document.getElementById('paymentStatus').value;
    if (paymentStatus === 'paid') {
        document.getElementById('paidAmount').value = grandTotal.toFixed(2);
    }
}

function togglePaidAmount() {
    const status = document.getElementById('paymentStatus').value;
    const paidInput = document.getElementById('paidAmount');
    if (status === 'paid') {
        calculateTotals();
    } else if (status === 'unpaid') {
        paidInput.value = '0.00';
    }
}

document.getElementById('addRowBtn').addEventListener('click', () => createRow());

// Initialize with one empty row (or URL product_id if provided)
document.addEventListener('DOMContentLoaded', () => {
    const urlParams = new URLSearchParams(window.location.search);
    const prodId = parseInt(urlParams.get('product_id')) || null;
    createRow(prodId);
});
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
