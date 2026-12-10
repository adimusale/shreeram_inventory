<?php
/**
 * ShreeRamSoft Inventory ERP
 * Professional Printable Sales Tax Invoice
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$saleId = (int)($_GET['id'] ?? 0);
if ($saleId <= 0) {
    setFlashMessage('danger', 'Invalid sales invoice ID.');
    redirect(BASE_URL . 'modules/sales/index.php');
}

$db = getDB();

$stmt = $db->prepare("
    SELECT 
        s.*, 
        c.name as customer_name, 
        c.phone as customer_phone, 
        c.email as customer_email, 
        c.address as customer_address, 
        c.gst_number as customer_gst,
        e.name as engineer_name, 
        e.engineer_code, 
        e.phone as engineer_phone,
        usr.username as recorded_by_username
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    JOIN engineers e ON e.id = s.engineer_id
    JOIN users usr ON usr.id = s.user_id
    WHERE s.id = ?
");
$stmt->execute([$saleId]);
$sale = $stmt->fetch();

if (!$sale) {
    setFlashMessage('danger', 'Sales invoice not found.');
    redirect(BASE_URL . 'modules/sales/index.php');
}

$pageTitle = 'Tax Invoice: ' . $sale['invoice_no'];

// Fetch sale items
$stmtItems = $db->prepare("
    SELECT 
        si.*, 
        p.name as product_name, 
        p.sku, 
        p.barcode,
        u.name as unit_name, 
        u.short_name as unit_short
    FROM sale_items si
    JOIN products p ON p.id = si.product_id
    JOIN units u ON u.id = si.unit_id
    WHERE si.sale_id = ?
");
$stmtItems->execute([$saleId]);
$items = $stmtItems->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-1">Invoice: <?= e($sale['invoice_no']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/sales/index.php">Sales</a></li>
                <li class="breadcrumb-item active"><?= e($sale['invoice_no']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Tax Invoice
        </button>
        <a href="<?= BASE_URL ?>modules/sales/create.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i> New Sale
        </a>
        <a href="<?= BASE_URL ?>modules/sales/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<!-- Printable Tax Invoice Document -->
<div class="erp-card shadow-sm border-0 p-4 p-md-5 bg-white">
    <!-- Header & Company Branding -->
    <div class="row align-items-start border-bottom pb-4 mb-4">
        <div class="col-sm-7">
            <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bi bi-cpu-fill text-primary fs-3"></i>
                <h3 class="fw-bold text-dark mb-0"><?= e(getSetting('company_name', 'ShreeRamSoft Inventory ERP')) ?></h3>
            </div>
            <p class="text-secondary small mb-1 fw-semibold"><?= e(getSetting('company_tagline', 'Computer, Laptop Sales, Accessories & Repair')) ?></p>
            <p class="text-muted small mb-0">
                <?= e(getSetting('company_address', 'Shop No. 12, Tech Commercial Hub, Main Road')) ?><br>
                Phone: <?= e(getSetting('company_phone', '+91 98765 43210')) ?> | Email: <?= e(getSetting('company_email', 'contact@shreeramsoft.com')) ?><br>
                GSTIN: <strong class="text-dark font-monospace"><?= e(getSetting('company_gst', '27AABCS1429B1Z8')) ?></strong>
            </p>
        </div>
        <div class="col-sm-5 text-sm-end mt-3 mt-sm-0">
            <span class="badge bg-primary fs-6 px-3 py-2 mb-2">TAX INVOICE</span>
            <div class="fw-bold text-dark font-monospace fs-4"><?= e($sale['invoice_no']) ?></div>
            <div class="text-muted small">Date: <strong><?= formatDate($sale['sale_date']) ?></strong></div>
            <div class="text-muted small">Payment Mode: <strong><?= e($sale['payment_method']) ?></strong></div>
        </div>
    </div>

    <!-- Bill To & Attributed Engineer Info -->
    <div class="row mb-4">
        <div class="col-sm-6 border-end">
            <h6 class="text-uppercase fw-bold text-secondary small mb-2"><i class="bi bi-person-fill me-1"></i>Billed To (Customer):</h6>
            <h5 class="fw-bold text-dark mb-1"><?= e($sale['customer_name'] ?? 'Walk-in Cash Customer') ?></h5>
            <?php if (!empty($sale['customer_phone'])): ?>
                <div class="text-muted small"><i class="bi bi-telephone me-1"></i>Phone: <?= e($sale['customer_phone']) ?></div>
            <?php endif; ?>
            <?php if (!empty($sale['customer_email'])): ?>
                <div class="text-muted small"><i class="bi bi-envelope me-1"></i>Email: <?= e($sale['customer_email']) ?></div>
            <?php endif; ?>
            <?php if (!empty($sale['customer_gst'])): ?>
                <div class="text-muted small font-monospace">GSTIN: <strong><?= e($sale['customer_gst']) ?></strong></div>
            <?php endif; ?>
            <?php if (!empty($sale['customer_address'])): ?>
                <div class="text-muted small mt-1"><?= nl2br(e($sale['customer_address'])) ?></div>
            <?php endif; ?>
        </div>
        <div class="col-sm-6 ps-sm-4 mt-3 mt-sm-0">
            <h6 class="text-uppercase fw-bold text-primary small mb-2"><i class="bi bi-person-badge-fill me-1"></i>Attributed Sales Engineer:</h6>
            <h5 class="fw-bold text-dark mb-1"><?= e($sale['engineer_name']) ?></h5>
            <div class="text-muted small">Engineer Code: <span class="badge bg-light text-dark border font-monospace"><?= e($sale['engineer_code']) ?></span></div>
            <div class="text-muted small">Contact: <?= e($sale['engineer_phone']) ?></div>
            <div class="text-muted small mt-2">
                Payment Status: 
                <span class="badge bg-<?= ($sale['payment_status'] === 'paid') ? 'success' : (($sale['payment_status'] === 'partial') ? 'warning text-dark' : 'danger') ?> px-2 py-1">
                    <?= strtoupper(e($sale['payment_status'])) ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Items Table -->
    <div class="table-responsive mb-4">
        <table class="table table-bordered erp-table">
            <thead class="table-light">
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>Product &amp; Specification</th>
                    <th>SKU</th>
                    <th class="text-center">Quantity</th>
                    <th class="text-end">Unit Rate (₹)</th>
                    <th class="text-center">Disc (₹)</th>
                    <th class="text-center">Tax %</th>
                    <th class="text-end">Total Amount (₹)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $item): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= e($item['product_name']) ?></div>
                            <?php if (!empty($item['barcode'])): ?>
                                <span class="text-muted small font-monospace">Barcode: <?= e($item['barcode']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="font-monospace small"><?= e($item['sku']) ?></td>
                        <td class="text-center fw-bold">
                            <?= (float)$item['quantity'] ?> <?= e($item['unit_short']) ?>
                        </td>
                        <td class="text-end"><?= formatCurrency($item['unit_price']) ?></td>
                        <td class="text-center text-muted"><?= formatCurrency($item['discount_amount']) ?></td>
                        <td class="text-center text-muted"><?= (float)$item['tax_percent'] ?>%</td>
                        <td class="text-end fw-bold text-dark"><?= formatCurrency($item['total_amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Summary & Totals -->
    <div class="row justify-content-end mb-4">
        <div class="col-md-5">
            <table class="table table-sm table-borderless">
                <tbody>
                    <tr>
                        <td class="text-muted">Subtotal:</td>
                        <td class="text-end fw-semibold"><?= formatCurrency($sale['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Discount:</td>
                        <td class="text-end text-danger">-<?= formatCurrency($sale['discount_amount']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total GST Tax:</td>
                        <td class="text-end text-secondary">+<?= formatCurrency($sale['tax_amount']) ?></td>
                    </tr>
                    <tr class="border-top">
                        <td class="fs-4 fw-bold text-dark pt-2">Grand Total:</td>
                        <td class="fs-4 fw-bold text-primary text-end pt-2"><?= formatCurrency($sale['grand_total']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Amount Paid:</td>
                        <td class="text-end text-success fw-bold"><?= formatCurrency($sale['paid_amount']) ?></td>
                    </tr>
                    <?php if ($sale['balance_due'] > 0): ?>
                        <tr class="border-top">
                            <td class="fw-bold text-danger">Balance Due:</td>
                            <td class="fw-bold text-danger text-end"><?= formatCurrency($sale['balance_due']) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if (!empty($sale['notes'])): ?>
        <div class="p-3 bg-light rounded border mb-4">
            <div class="small fw-semibold text-secondary mb-1">Terms &amp; Warranty Notes:</div>
            <div class="small text-muted"><?= nl2br(e($sale['notes'])) ?></div>
        </div>
    <?php endif; ?>

    <!-- Standard Terms & Signature -->
    <div class="row pt-4 mt-5 text-center border-top">
        <div class="col-6 text-start">
            <div class="small text-muted">
                <strong>Terms &amp; Conditions:</strong><br>
                1. Goods once sold will be accepted for warranty as per manufacturer policy.<br>
                2. Physical damage or burning voids warranty.<br>
                3. Subject to local jurisdiction.
            </div>
        </div>
        <div class="col-6 text-end">
            <div class="border-top border-dark d-inline-block pt-2 px-5 small fw-bold">
                For <?= e(getSetting('company_name', 'ShreeRamSoft Inventory ERP')) ?><br>
                <span class="text-muted small">Authorized Signatory</span>
            </div>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
