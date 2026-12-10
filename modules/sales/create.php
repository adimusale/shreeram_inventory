<?php
/**
 * ShreeRamSoft Inventory ERP
 * Sales Management & Multi-Item Invoice Generator
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Create Sales Invoice';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$customers = $db->query("SELECT id, customer_code, name, phone, gst_number FROM customers ORDER BY name ASC")->fetchAll();
$engineers = $db->query("SELECT id, engineer_code, name FROM engineers WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$products = $db->query("
    SELECT 
        p.id, p.name, p.sku, p.selling_price, p.purchase_price, p.base_unit_id,
        u.name as unit_name, u.short_name as unit_short,
        COALESCE(sb.current_stock, 0.00) as current_stock
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();
$units = $db->query("SELECT id, name, short_name, is_base_unit FROM units ORDER BY is_base_unit DESC, name ASC")->fetchAll();

$nextInvoiceNo = generateCode('INV-', 'sales', 'invoice_no');
$selectedEngineerId = $currentUser['engineer_id'] ?? 0;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $invoiceNo = sanitizeInput($_POST['invoice_no'] ?? $nextInvoiceNo);
    $saleDate = sanitizeInput($_POST['sale_date'] ?? date('Y-m-d'));
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $engineerId = (int)($_POST['engineer_id'] ?? 0);
    $paymentStatus = in_array($_POST['payment_status'] ?? 'paid', ['paid', 'partial', 'unpaid'], true) ? $_POST['payment_status'] : 'paid';
    $paymentMethod = sanitizeInput($_POST['payment_method'] ?? 'Cash');
    $paidAmount = (float)($_POST['paid_amount'] ?? 0.00);
    $notes = sanitizeInput($_POST['notes'] ?? '');

    $itemProducts = $_POST['item_product_id'] ?? [];
    $itemUnits = $_POST['item_unit_id'] ?? [];
    $itemQuantities = $_POST['item_quantity'] ?? [];
    $itemPrices = $_POST['item_price'] ?? [];
    $itemTaxes = $_POST['item_tax'] ?? [];
    $itemDiscounts = $_POST['item_discount'] ?? [];

    // Validations
    if ($engineerId <= 0) {
        $errors[] = 'CRITICAL: An engineer must be attributed for every sales transaction.';
    }
    if (empty($itemProducts) || count($itemProducts) === 0) {
        $errors[] = 'Please add at least one product to the sales invoice.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Check for duplicate invoice number
            $stmtChk = $db->prepare("SELECT id FROM sales WHERE invoice_no = ?");
            $stmtChk->execute([$invoiceNo]);
            if ($stmtChk->fetch()) {
                $invoiceNo = generateCode('INV-', 'sales', 'invoice_no');
            }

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
                $discAmt = (float)($itemDiscounts[$i] ?? 0);

                if ($pId <= 0 || $qty <= 0) {
                    continue;
                }

                // Fetch product cost price for profit calculation
                $stmtCost = $db->prepare("SELECT purchase_price FROM products WHERE id = ?");
                $stmtCost->execute([$pId]);
                $costPrice = (float)$stmtCost->fetchColumn();

                $rowSubtotal = round($qty * $price, 2);
                $taxableAmount = max(0, $rowSubtotal - $discAmt);
                $rowTax = round($taxableAmount * ($taxPct / 100), 2);
                $rowTotal = round($taxableAmount + $rowTax, 2);

                $subtotal += $rowSubtotal;
                $discountTotal += $discAmt;
                $taxTotal += $rowTax;
                $grandTotal += $rowTotal;

                $itemsData[] = [
                    'product_id'     => $pId,
                    'unit_id'        => $uId,
                    'quantity'       => $qty,
                    'unit_price'     => $price,
                    'purchase_price' => $costPrice,
                    'tax_percent'    => $taxPct,
                    'discount_amt'   => $discAmt,
                    'total_amount'   => $rowTotal
                ];
            }

            if (empty($itemsData)) {
                throw new InvalidArgumentException("No valid product line items were submitted.");
            }

            if ($paymentStatus === 'paid') {
                $paidAmount = $grandTotal;
                $balanceDue = 0.00;
            } elseif ($paymentStatus === 'unpaid') {
                $paidAmount = 0.00;
                $balanceDue = $grandTotal;
            } else {
                $balanceDue = max(0.00, round($grandTotal - $paidAmount, 2));
            }

            // 1. Insert into sales master
            $stmtSale = $db->prepare("
                INSERT INTO sales (
                    invoice_no, sale_date, customer_id, engineer_id, subtotal, 
                    tax_amount, discount_amount, grand_total, paid_amount, 
                    balance_due, payment_method, payment_status, notes, user_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtSale->execute([
                $invoiceNo, $saleDate, $customerId, $engineerId, $subtotal,
                $taxTotal, $discountTotal, $grandTotal, $paidAmount,
                $balanceDue, $paymentMethod, $paymentStatus, $notes, $currentUser['id']
            ]);
            $saleId = (int)$db->lastInsertId();

            // 2. Insert items and decrement stock atomically via StockEngine
            $stmtItem = $db->prepare("
                INSERT INTO sale_items (
                    sale_id, product_id, unit_id, quantity, base_quantity, 
                    unit_price, purchase_price, tax_percent, discount_amount, total_amount
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($itemsData as $item) {
                // Resolve base quantity
                $resConv = $stockEngine->resolveBaseQuantity($item['product_id'], $item['unit_id'], $item['quantity']);
                $baseQty = $resConv['base_qty'];

                $stmtItem->execute([
                    $saleId,
                    $item['product_id'],
                    $item['unit_id'],
                    $item['quantity'],
                    $baseQty,
                    $item['unit_price'],
                    $item['purchase_price'],
                    $item['tax_percent'],
                    $item['discount_amt'],
                    $item['total_amount']
                ]);

                // Call StockEngine to deduct stock atomically with row lock (prevents negative stock!)
                $stockEngine->recordStockOut([
                    'product_id'       => $item['product_id'],
                    'unit_id'          => $item['unit_id'],
                    'quantity'         => $item['quantity'],
                    'movement_type'    => MOVE_SALE,
                    'reference_type'   => 'sales',
                    'reference_id'     => $saleId,
                    'reference_no'     => $invoiceNo,
                    'unit_price'       => $item['unit_price'],
                    'total_amount'     => $item['total_amount'],
                    'engineer_id'      => $engineerId,
                    'user_id'          => $currentUser['id'],
                    'remarks'          => "Sales Invoice #{$invoiceNo}",
                    'transaction_date' => $saleDate . ' ' . date('H:i:s')
                ]);
            }

            // 3. Update customer balance if due amount remains
            if ($customerId && $balanceDue > 0) {
                $stmtCust = $db->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?");
                $stmtCust->execute([$balanceDue, $customerId]);
            }

            $db->commit();

            logAudit('CREATE_SALE', 'sales', $saleId, "Created Sales Invoice {$invoiceNo} (Amount: ₹{$grandTotal}, Engineer ID: {$engineerId})");
            setFlashMessage('success', "Sales Invoice {$invoiceNo} created successfully! Stock deducted from inventory.");
            redirect(BASE_URL . 'modules/sales/invoice.php?id=' . $saleId);
        } catch (UnderflowException $ue) {
            $db->rollBack();
            $errors[] = $ue->getMessage();
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Sales transaction failed: " . $e->getMessage();
        }
    }
}

// Convert products to JSON for client side
$productsJson = json_encode(array_map(function($p) {
    return [
        'id' => (int)$p['id'],
        'name' => $p['name'],
        'sku' => $p['sku'],
        'price' => (float)$p['selling_price'],
        'stock' => (float)$p['current_stock'],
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
        <h4 class="fw-bold mb-1">Create Sales Invoice (POS Billing)</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/sales/index.php">Sales</a></li>
                <li class="breadcrumb-item active">New Sale</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/sales/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Sales Invoices
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Sales Processing Error:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="" id="salesForm" class="no-double-submit">
    <?= csrf_field() ?>

    <!-- Invoice Header -->
    <div class="erp-card mb-4">
        <div class="erp-card-header">
            <h6 class="erp-card-title"><i class="bi bi-receipt text-primary me-2"></i>Invoice Header Details</h6>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace"><?= e($nextInvoiceNo) ?></span>
        </div>
        <div class="erp-card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Invoice No</label>
                    <input type="text" name="invoice_no" class="form-control font-monospace bg-light" value="<?= e($_POST['invoice_no'] ?? $nextInvoiceNo) ?>" readonly>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Invoice Date <span class="text-danger">*</span></label>
                    <input type="date" name="sale_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Customer</label>
                    <select name="customer_id" class="form-select">
                        <option value="">Walk-in / Cash Customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['phone']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-primary">Attributed Engineer <span class="text-danger">*</span></label>
                    <select name="engineer_id" class="form-select fw-bold border-primary" required>
                        <option value="">Select Responsible Engineer...</option>
                        <?php foreach ($engineers as $eng): ?>
                            <option value="<?= $eng['id'] ?>" <?= ($selectedEngineerId === (int)$eng['id']) ? 'selected' : '' ?>>
                                <?= e($eng['name']) ?> (<?= e($eng['engineer_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Line Items -->
    <div class="erp-card mb-4">
        <div class="erp-card-header">
            <h6 class="erp-card-title"><i class="bi bi-cart-check text-primary me-2"></i>Invoice Line Items</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addSaleRowBtn">
                <i class="bi bi-plus-lg me-1"></i> Add Product Item
            </button>
        </div>
        <div class="erp-card-body p-0">
            <div class="table-responsive">
                <table class="table erp-table mb-0" id="saleItemsTable">
                    <thead>
                        <tr>
                            <th style="min-width: 260px;">Product &amp; SKU <span class="text-danger">*</span></th>
                            <th style="width: 110px;" class="text-center">Available</th>
                            <th style="min-width: 120px;">Unit</th>
                            <th style="width: 110px;">Qty <span class="text-danger">*</span></th>
                            <th style="width: 130px;">Rate (₹) <span class="text-danger">*</span></th>
                            <th style="width: 90px;">Tax %</th>
                            <th style="width: 100px;">Disc (₹)</th>
                            <th style="width: 140px;" class="text-end">Total Amount (₹)</th>
                            <th style="width: 50px;" class="text-center"></th>
                        </tr>
                    </thead>
                    <tbody id="saleItemsBody">
                        <!-- Dynamic items -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Financial Totals & Payment -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="erp-card h-100">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-wallet2 text-primary me-2"></i>Payment Collection</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Payment Status</label>
                            <select name="payment_status" id="salePaymentStatus" class="form-select" onchange="toggleSalePaid()">
                                <option value="paid">Fully Paid</option>
                                <option value="partial">Partially Paid</option>
                                <option value="unpaid">Unpaid / Due</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Payment Mode</label>
                            <select name="payment_method" class="form-select">
                                <option value="Cash">Cash</option>
                                <option value="UPI / QR Code">UPI / QR Code</option>
                                <option value="Credit / Debit Card">Credit / Debit Card</option>
                                <option value="Bank Transfer">Bank Transfer / NEFT</option>
                                <option value="Due / On Account">Due / On Account</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Amount Paid (₹)</label>
                            <input type="number" step="0.01" min="0" name="paid_amount" id="salePaidAmount" class="form-control fw-bold" placeholder="0.00" oninput="calcSaleDue()">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Balance Due (₹)</label>
                            <input type="text" id="dispBalanceDue" class="form-control bg-light fw-bold text-danger" value="₹0.00" readonly>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Invoice Terms / Notes</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="Warranty terms, serial numbers, customer remarks..."></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="erp-card h-100">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-calculator text-success me-2"></i>Invoice Summary</h6>
                </div>
                <div class="erp-card-body">
                    <table class="table table-borderless small mb-3">
                        <tbody>
                            <tr>
                                <td class="text-muted">Subtotal:</td>
                                <td class="text-end fw-semibold" id="dispSaleSubtotal">₹0.00</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total Discount:</td>
                                <td class="text-end text-danger fw-semibold" id="dispSaleDiscount">-₹0.00</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Total GST Tax:</td>
                                <td class="text-end text-secondary fw-semibold" id="dispSaleTax">+₹0.00</td>
                            </tr>
                            <tr class="border-top">
                                <td class="fs-4 fw-bold text-dark pt-2">Grand Total:</td>
                                <td class="fs-4 fw-bold text-primary text-end pt-2" id="dispSaleGrandTotal">₹0.00</td>
                            </tr>
                        </tbody>
                    </table>

                    <button type="submit" class="btn btn-success w-100 py-3 fw-bold fs-6">
                        <i class="bi bi-check-circle-fill me-2"></i> Generate Invoice &amp; Commit Sale
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const productsCatalog = <?= $productsJson ?>;
const allUnits = <?= json_encode($units) ?>;
let globalGrandTotal = 0;

function createSaleRow() {
    const tbody = document.getElementById('saleItemsBody');
    const tr = document.createElement('tr');

    let prodOptions = '<option value="">Select Product...</option>';
    productsCatalog.forEach(p => {
        prodOptions += `<option value="${p.id}" data-price="${p.price}" data-stock="${p.stock}" data-unit="${p.base_unit_id}">${p.name} (${p.sku})</option>`;
    });

    let unitOptions = '';
    allUnits.forEach(u => {
        unitOptions += `<option value="${u.id}">${u.name} (${u.short_name})</option>`;
    });

    tr.innerHTML = `
        <td>
            <select name="item_product_id[]" class="form-select form-select-sm sale-product-select" required onchange="onSaleProductSelect(this)">
                ${prodOptions}
            </select>
        </td>
        <td class="text-center font-monospace small available-badge-cell">
            <span class="badge bg-light text-muted">-</span>
        </td>
        <td>
            <select name="item_unit_id[]" class="form-select form-select-sm sale-unit-select">
                ${unitOptions}
            </select>
        </td>
        <td>
            <input type="number" step="0.01" min="0.01" name="item_quantity[]" class="form-control form-control-sm sale-qty-input" value="1" required oninput="calcSaleTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_price[]" class="form-control form-control-sm sale-price-input" value="0.00" required oninput="calcSaleTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_tax[]" class="form-control form-control-sm sale-tax-input" value="0" oninput="calcSaleTotals()">
        </td>
        <td>
            <input type="number" step="0.01" min="0" name="item_discount[]" class="form-control form-control-sm sale-disc-input" value="0" oninput="calcSaleTotals()">
        </td>
        <td class="text-end fw-bold sale-row-total">
            ₹0.00
        </td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger btn-action-icon" onclick="removeSaleRow(this)">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(tr);
}

function onSaleProductSelect(selectElem) {
    const tr = selectElem.closest('tr');
    const opt = selectElem.options[selectElem.selectedIndex];
    const price = opt.getAttribute('data-price') || '0.00';
    const stock = parseFloat(opt.getAttribute('data-stock')) || 0;
    const baseUnit = opt.getAttribute('data-unit');

    tr.querySelector('.sale-price-input').value = price;
    if (baseUnit) {
        tr.querySelector('.sale-unit-select').value = baseUnit;
    }

    const badgeCell = tr.querySelector('.available-badge-cell');
    if (stock <= 0) {
        badgeCell.innerHTML = '<span class="badge bg-danger">0 avail</span>';
    } else {
        badgeCell.innerHTML = `<span class="badge bg-success-subtle text-success border border-success-subtle">${stock} avail</span>`;
    }

    calcSaleTotals();
}

function removeSaleRow(btn) {
    const tbody = document.getElementById('saleItemsBody');
    if (tbody.querySelectorAll('tr').length <= 1) {
        alert('At least one product item is required.');
        return;
    }
    btn.closest('tr').remove();
    calcSaleTotals();
}

function calcSaleTotals() {
    let subtotal = 0;
    let totalDiscount = 0;
    let totalTax = 0;
    let grandTotal = 0;

    const rows = document.querySelectorAll('#saleItemsBody tr');
    rows.forEach(tr => {
        const qty = parseFloat(tr.querySelector('.sale-qty-input').value) || 0;
        const price = parseFloat(tr.querySelector('.sale-price-input').value) || 0;
        const taxPct = parseFloat(tr.querySelector('.sale-tax-input').value) || 0;
        const discAmt = parseFloat(tr.querySelector('.sale-disc-input').value) || 0;

        const rowSubtotal = qty * price;
        const taxable = Math.max(0, rowSubtotal - discAmt);
        const rowTax = taxable * (taxPct / 100);
        const rowTotal = taxable + rowTax;

        subtotal += rowSubtotal;
        totalDiscount += discAmt;
        totalTax += rowTax;
        grandTotal += rowTotal;

        tr.querySelector('.sale-row-total').textContent = '₹' + rowTotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    });

    globalGrandTotal = grandTotal;
    document.getElementById('dispSaleSubtotal').textContent = '₹' + subtotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispSaleDiscount').textContent = '-₹' + totalDiscount.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispSaleTax').textContent = '+₹' + totalTax.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('dispSaleGrandTotal').textContent = '₹' + grandTotal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    toggleSalePaid();
}

function toggleSalePaid() {
    const status = document.getElementById('salePaymentStatus').value;
    const paidInput = document.getElementById('salePaidAmount');
    if (status === 'paid') {
        paidInput.value = globalGrandTotal.toFixed(2);
    } else if (status === 'unpaid') {
        paidInput.value = '0.00';
    }
    calcSaleDue();
}

function calcSaleDue() {
    const paid = parseFloat(document.getElementById('salePaidAmount').value) || 0;
    const due = Math.max(0, globalGrandTotal - paid);
    document.getElementById('dispBalanceDue').value = '₹' + due.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

document.getElementById('addSaleRowBtn').addEventListener('click', createSaleRow);

document.addEventListener('DOMContentLoaded', () => {
    createSaleRow();
});
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
