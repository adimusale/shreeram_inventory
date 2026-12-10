<?php
/**
 * ShreeRamSoft Inventory ERP
 * Purchase Order / Stock In Detail & Print
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$purchaseId = (int)($_GET['id'] ?? 0);
if ($purchaseId <= 0) {
    setFlashMessage('danger', 'Invalid purchase order ID.');
    redirect(BASE_URL . 'modules/purchases/index.php');
}

$db = getDB();

$stmt = $db->prepare("
    SELECT 
        p.*, 
        s.name as supplier_name, 
        s.company_name, 
        s.contact_person, 
        s.phone as supplier_phone, 
        s.email as supplier_email, 
        s.address as supplier_address, 
        s.gst_number as supplier_gst,
        u.username as recorded_by_username
    FROM purchases p
    JOIN suppliers s ON s.id = p.supplier_id
    JOIN users u ON u.id = p.user_id
    WHERE p.id = ?
");
$stmt->execute([$purchaseId]);
$purchase = $stmt->fetch();

if (!$purchase) {
    setFlashMessage('danger', 'Purchase order not found.');
    redirect(BASE_URL . 'modules/purchases/index.php');
}

$pageTitle = 'Purchase Order: ' . $purchase['purchase_no'];

// Fetch items
$stmtItems = $db->prepare("
    SELECT 
        pi.*, 
        p.name as product_name, 
        p.sku, 
        u.name as unit_name, 
        u.short_name as unit_short
    FROM purchase_items pi
    JOIN products p ON p.id = pi.product_id
    JOIN units u ON u.id = pi.unit_id
    WHERE pi.purchase_id = ?
");
$stmtItems->execute([$purchaseId]);
$items = $stmtItems->fetchAll();

$balanceDue = round((float)$purchase['grand_total'] - (float)$purchase['paid_amount'], 2);

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-1">Purchase Order: <?= e($purchase['purchase_no']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/purchases/index.php">Purchases</a></li>
                <li class="breadcrumb-item active"><?= e($purchase['purchase_no']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Invoice
        </button>
        <a href="<?= BASE_URL ?>modules/purchases/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<div class="erp-card shadow-sm border-0 p-4 p-md-5 bg-white">
    <!-- Invoice Header -->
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
            <span class="badge bg-primary fs-6 px-3 py-2 mb-2">PURCHASE ORDER</span>
            <div class="fw-bold text-dark font-monospace fs-5"><?= e($purchase['purchase_no']) ?></div>
            <div class="text-muted small">Date: <strong><?= formatDate($purchase['purchase_date']) ?></strong></div>
            <div class="text-muted small">Supplier Inv: <strong><?= e($purchase['invoice_no']) ?></strong></div>
        </div>
    </div>

    <!-- Supplier & Bill To Info -->
    <div class="row mb-4">
        <div class="col-sm-6">
            <h6 class="text-uppercase fw-bold text-secondary small mb-2">Purchased From (Supplier):</h6>
            <h5 class="fw-bold text-dark mb-1"><?= e($purchase['supplier_name']) ?></h5>
            <?php if (!empty($purchase['company_name'])): ?>
                <div class="text-muted small"><?= e($purchase['company_name']) ?></div>
            <?php endif; ?>
            <?php if (!empty($purchase['contact_person'])): ?>
                <div class="text-muted small">Contact: <?= e($purchase['contact_person']) ?></div>
            <?php endif; ?>
            <div class="text-muted small">Phone: <?= e($purchase['supplier_phone']) ?></div>
            <?php if (!empty($purchase['supplier_gst'])): ?>
                <div class="text-muted small">GSTIN: <span class="font-monospace fw-bold"><?= e($purchase['supplier_gst']) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($purchase['supplier_address'])): ?>
                <div class="text-muted small mt-1"><?= nl2br(e($purchase['supplier_address'])) ?></div>
            <?php endif; ?>
        </div>
        <div class="col-sm-6 text-sm-end mt-3 mt-sm-0">
            <h6 class="text-uppercase fw-bold text-secondary small mb-2">Payment Status:</h6>
            <div class="mb-2">
                <span class="badge bg-<?= ($purchase['payment_status'] === 'paid') ? 'success' : (($purchase['payment_status'] === 'partial') ? 'warning text-dark' : 'danger') ?> fs-6 px-3 py-1">
                    <?= strtoupper(e($purchase['payment_status'])) ?>
                </span>
            </div>
            <div class="text-muted small">Method: <strong><?= e($purchase['payment_method']) ?></strong></div>
            <div class="text-muted small">Recorded By: <strong><?= e($purchase['recorded_by_username']) ?></strong></div>
        </div>
    </div>

    <!-- Line Items Table -->
    <div class="table-responsive mb-4">
        <table class="table table-bordered erp-table">
            <thead class="table-light">
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>Product &amp; SKU</th>
                    <th class="text-center">Purchased Qty</th>
                    <th class="text-center">Base Qty Added</th>
                    <th class="text-end">Unit Rate (₹)</th>
                    <th class="text-center">Tax %</th>
                    <th class="text-center">Disc %</th>
                    <th class="text-end">Total Amount (₹)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $item): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= e($item['product_name']) ?></div>
                            <span class="text-muted small font-monospace">SKU: <?= e($item['sku']) ?></span>
                        </td>
                        <td class="text-center fw-semibold">
                            <?= (float)$item['quantity'] ?> <?= e($item['unit_short']) ?>
                        </td>
                        <td class="text-center text-success fw-bold">
                            +<?= (float)$item['base_quantity'] ?> units
                        </td>
                        <td class="text-end"><?= formatCurrency($item['unit_price']) ?></td>
                        <td class="text-center text-muted"><?= (float)$item['tax_percent'] ?>%</td>
                        <td class="text-center text-muted"><?= (float)$item['discount_percent'] ?>%</td>
                        <td class="text-end fw-bold text-dark"><?= formatCurrency($item['total_amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Totals Calculation -->
    <div class="row justify-content-end mb-4">
        <div class="col-md-5">
            <table class="table table-sm table-borderless">
                <tbody>
                    <tr>
                        <td class="text-muted">Subtotal:</td>
                        <td class="text-end fw-semibold"><?= formatCurrency($purchase['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Discount:</td>
                        <td class="text-end text-danger">-<?= formatCurrency($purchase['discount_amount']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Tax (GST):</td>
                        <td class="text-end">+<?= formatCurrency($purchase['tax_amount']) ?></td>
                    </tr>
                    <tr class="border-top">
                        <td class="fs-5 fw-bold text-dark pt-2">Grand Total:</td>
                        <td class="fs-5 fw-bold text-primary text-end pt-2"><?= formatCurrency($purchase['grand_total']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Paid Amount:</td>
                        <td class="text-end text-success fw-bold"><?= formatCurrency($purchase['paid_amount']) ?></td>
                    </tr>
                    <?php if ($balanceDue > 0): ?>
                        <tr class="border-top">
                            <td class="fw-bold text-danger">Balance Due:</td>
                            <td class="fw-bold text-danger text-end"><?= formatCurrency($balanceDue) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($purchase['remarks'])): ?>
        <div class="p-3 bg-light rounded border">
            <div class="small fw-semibold text-secondary mb-1">Purchase Remarks:</div>
            <div class="small text-muted"><?= nl2br(e($purchase['remarks'])) ?></div>
        </div>
    <?php endif; ?>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
