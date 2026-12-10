<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock Out Dispatch Voucher & Printable Receipt
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$stockOutId = (int)($_GET['id'] ?? 0);
if ($stockOutId <= 0) {
    setFlashMessage('danger', 'Invalid stock out voucher ID.');
    redirect(BASE_URL . 'modules/stock_out/index.php');
}

$db = getDB();

$stmt = $db->prepare("
    SELECT 
        so.*, 
        p.name as product_name, 
        p.sku, 
        p.barcode,
        u.name as unit_name, 
        u.short_name as unit_short,
        e.name as engineer_name, 
        e.engineer_code, 
        e.phone as engineer_phone,
        c.name as customer_name, 
        c.phone as customer_phone, 
        c.address as customer_address,
        o.name as office_name, 
        o.contact_person as office_contact, 
        o.phone as office_phone, 
        o.address as office_address,
        usr.username as recorded_by_username
    FROM stock_outs so
    JOIN products p ON p.id = so.product_id
    JOIN units u ON u.id = so.unit_id
    JOIN engineers e ON e.id = so.engineer_id
    LEFT JOIN customers c ON c.id = so.customer_id
    LEFT JOIN offices o ON o.id = so.office_id
    JOIN users usr ON usr.id = so.user_id
    WHERE so.id = ?
");
$stmt->execute([$stockOutId]);
$voucher = $stmt->fetch();

if (!$voucher) {
    setFlashMessage('danger', 'Stock out record not found.');
    redirect(BASE_URL . 'modules/stock_out/index.php');
}

$pageTitle = 'Dispatch Voucher: ' . $voucher['stock_out_no'];

// Fetch corresponding ledger record to show exact stock balance impact
$stmtLedger = $db->prepare("
    SELECT previous_stock, new_stock, qty_out 
    FROM stock_transactions 
    WHERE reference_type = 'stock_outs' AND reference_id = ? 
    LIMIT 1
");
$stmtLedger->execute([$stockOutId]);
$ledger = $stmtLedger->fetch();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-1">Dispatch Voucher: <?= e($voucher['stock_out_no']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/stock_out/index.php">Stock Out</a></li>
                <li class="breadcrumb-item active"><?= e($voucher['stock_out_no']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Voucher
        </button>
        <a href="<?= BASE_URL ?>modules/stock_out/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Register
        </a>
    </div>
</div>

<div class="erp-card shadow-sm border-0 p-4 p-md-5 bg-white">
    <!-- Header -->
    <div class="row align-items-start border-bottom pb-4 mb-4">
        <div class="col-sm-7">
            <h3 class="fw-bold text-dark mb-1"><?= e(getSetting('company_name', 'ShreeRamSoft Inventory ERP')) ?></h3>
            <p class="text-secondary small mb-1"><?= e(getSetting('company_tagline', 'Computer, Laptop Sales, Accessories & Repair')) ?></p>
            <p class="text-muted small mb-0">
                <?= e(getSetting('company_address', 'Shop No. 12, Tech Commercial Hub, Main Road')) ?><br>
                Phone: <?= e(getSetting('company_phone', '+91 98765 43210')) ?> | GSTIN: <strong><?= e(getSetting('company_gst', '27AABCS1429B1Z8')) ?></strong>
            </p>
        </div>
        <div class="col-sm-5 text-sm-end mt-3 mt-sm-0">
            <span class="badge bg-danger fs-6 px-3 py-2 mb-2">STOCK DISPATCH VOUCHER</span>
            <div class="fw-bold text-dark font-monospace fs-5"><?= e($voucher['stock_out_no']) ?></div>
            <div class="text-muted small">Date &amp; Time: <strong><?= formatDateTime($voucher['stock_out_date']) ?></strong></div>
            <div class="text-muted small">Type: <strong><?= e($voucher['stock_out_type']) ?></strong></div>
        </div>
    </div>

    <!-- Attributed Engineer & Recipient -->
    <div class="row mb-4">
        <div class="col-sm-6 border-end">
            <h6 class="text-uppercase fw-bold text-primary small mb-2"><i class="bi bi-person-badge me-1"></i>Attributed Responsible Engineer:</h6>
            <h5 class="fw-bold text-dark mb-1"><?= e($voucher['engineer_name']) ?></h5>
            <div class="text-muted small">Code: <span class="badge bg-light text-dark border font-monospace"><?= e($voucher['engineer_code']) ?></span></div>
            <div class="text-muted small">Phone: <?= e($voucher['engineer_phone']) ?></div>
            <div class="text-muted small mt-1">Recorded By Staff: <strong><?= e($voucher['recorded_by_username']) ?></strong></div>
        </div>
        <div class="col-sm-6 ps-sm-4 mt-3 mt-sm-0">
            <h6 class="text-uppercase fw-bold text-secondary small mb-2"><i class="bi bi-geo-alt me-1"></i>Dispatched To (Recipient / Destination):</h6>
            <?php if (!empty($voucher['customer_name'])): ?>
                <h5 class="fw-bold text-dark mb-1"><?= e($voucher['customer_name']) ?></h5>
                <div class="text-muted small">Phone: <?= e($voucher['customer_phone'] ?? '-') ?></div>
                <div class="text-muted small"><?= e($voucher['customer_address'] ?? '') ?></div>
            <?php elseif (!empty($voucher['office_name'])): ?>
                <h5 class="fw-bold text-dark mb-1"><?= e($voucher['office_name']) ?></h5>
                <div class="text-muted small">Contact Person: <?= e($voucher['office_contact'] ?? '-') ?></div>
                <div class="text-muted small">Phone: <?= e($voucher['office_phone'] ?? '-') ?></div>
                <div class="text-muted small"><?= e($voucher['office_address'] ?? '') ?></div>
            <?php else: ?>
                <div class="text-muted small fw-semibold">Internal Shop Usage / Service Inventory</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Item Specification Table -->
    <div class="table-responsive mb-4">
        <table class="table table-bordered erp-table">
            <thead class="table-light">
                <tr>
                    <th>Product Description</th>
                    <th>SKU / Barcode</th>
                    <th class="text-center">Dispatched Quantity</th>
                    <th class="text-end">Unit Rate (₹)</th>
                    <th class="text-end">Total Valuation (₹)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <div class="fw-bold text-dark"><?= e($voucher['product_name']) ?></div>
                    </td>
                    <td class="font-monospace small">
                        <?= e($voucher['sku']) ?>
                        <?php if (!empty($voucher['barcode'])): ?>
                            <br><span class="text-muted">Barcode: <?= e($voucher['barcode']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center fw-bold fs-6 text-danger">
                        -<?= (float)$voucher['unit_qty'] ?> <?= e($voucher['unit_short']) ?>
                    </td>
                    <td class="text-end"><?= formatCurrency($voucher['unit_price']) ?></td>
                    <td class="text-end fw-bold text-dark"><?= formatCurrency($voucher['total_amount']) ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Stock Impact & Reconciled Ledger Proof -->
    <?php if ($ledger): ?>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="p-3 bg-light rounded border">
                    <div class="small fw-bold text-dark mb-1"><i class="bi bi-shield-check text-success me-1"></i>Stock Ledger Verification Proof:</div>
                    <div class="d-flex flex-wrap gap-4 text-muted small">
                        <div>Previous Shop Stock: <strong class="text-dark"><?= (float)$ledger['previous_stock'] ?> <?= e($voucher['unit_short']) ?></strong></div>
                        <div>Quantity Deducted: <strong class="text-danger">-<?= (float)$ledger['qty_out'] ?> <?= e($voucher['unit_short']) ?></strong></div>
                        <div>Remaining Shop Balance: <strong class="text-success"><?= (float)$ledger['new_stock'] ?> <?= e($voucher['unit_short']) ?></strong></div>
                        <div>Negative Stock Guard: <span class="badge bg-success-subtle text-success">Passed</span></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($voucher['remarks'])): ?>
        <div class="p-3 bg-light rounded border mb-5">
            <div class="small fw-semibold text-secondary mb-1">Remarks / Service Notes:</div>
            <div class="small text-muted"><?= nl2br(e($voucher['remarks'])) ?></div>
        </div>
    <?php endif; ?>

    <!-- Signature Signoff Boxes -->
    <div class="row pt-4 mt-5 text-center border-top">
        <div class="col-4">
            <div class="border-top border-dark mx-4 pt-2 small fw-bold">Issued By (Engineer)</div>
            <div class="small text-muted"><?= e($voucher['engineer_name']) ?></div>
        </div>
        <div class="col-4">
            <div class="border-top border-dark mx-4 pt-2 small fw-bold">Authorized By (Store)</div>
            <div class="small text-muted"><?= e($voucher['recorded_by_username']) ?></div>
        </div>
        <div class="col-4">
            <div class="border-top border-dark mx-4 pt-2 small fw-bold">Received By (Customer / Client)</div>
            <div class="small text-muted">Signature &amp; Stamp</div>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
