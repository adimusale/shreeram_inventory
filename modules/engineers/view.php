<?php
/**
 * ShreeRamSoft Inventory ERP
 * Engineer Performance Profile & Personal History
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$engineerId = (int)($_GET['id'] ?? 0);
if ($engineerId <= 0) {
    setFlashMessage('danger', 'Invalid engineer ID.');
    redirect(BASE_URL . 'modules/engineers/index.php');
}

$db = getDB();

$stmt = $db->prepare("
    SELECT 
        e.*,
        u.username as login_username,
        u.last_login
    FROM engineers e
    LEFT JOIN users u ON u.id = e.user_id
    WHERE e.id = ?
");
$stmt->execute([$engineerId]);
$engineer = $stmt->fetch();

if (!$engineer) {
    setFlashMessage('danger', 'Engineer not found.');
    redirect(BASE_URL . 'modules/engineers/index.php');
}

$pageTitle = 'Engineer: ' . $engineer['name'];

$today = date('Y-m-d');
$thisMonth = date('Y-m-01');

// Engineer KPIs
$stmtTodaySale = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE engineer_id = ? AND sale_date = ?");
$stmtTodaySale->execute([$engineerId, $today]);
$engTodaySale = (float)$stmtTodaySale->fetchColumn();

$stmtTodayOut = $db->prepare("SELECT COALESCE(SUM(qty_out), 0) FROM stock_transactions WHERE engineer_id = ? AND DATE(transaction_date) = ?");
$stmtTodayOut->execute([$engineerId, $today]);
$engTodayOut = (float)$stmtTodayOut->fetchColumn();

$stmtMonthSale = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE engineer_id = ? AND sale_date >= ?");
$stmtMonthSale->execute([$engineerId, $thisMonth]);
$engMonthSale = (float)$stmtMonthSale->fetchColumn();

$stmtTotalOut = $db->prepare("SELECT COALESCE(SUM(qty_out), 0) FROM stock_transactions WHERE engineer_id = ?");
$stmtTotalOut->execute([$engineerId]);
$engTotalOut = (float)$stmtTotalOut->fetchColumn();

// Fetch Recent Stock Outs by this engineer
$stmtStockOuts = $db->prepare("
    SELECT 
        so.*, 
        p.name as product_name, 
        p.sku, 
        u.short_name as unit_short,
        c.name as customer_name,
        o.name as office_name,
        usr.username as recorded_by_username
    FROM stock_outs so
    JOIN products p ON p.id = so.product_id
    JOIN units u ON u.id = so.unit_id
    LEFT JOIN customers c ON c.id = so.customer_id
    LEFT JOIN offices o ON o.id = so.office_id
    JOIN users usr ON usr.id = so.user_id
    WHERE so.engineer_id = ?
    ORDER BY so.stock_out_date DESC, so.id DESC
    LIMIT 20
");
$stmtStockOuts->execute([$engineerId]);
$stockOuts = $stmtStockOuts->fetchAll();

// Fetch Sales Invoices closed by this engineer
$stmtSales = $db->prepare("
    SELECT 
        s.*, 
        c.name as customer_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    WHERE s.engineer_id = ?
    ORDER BY s.sale_date DESC, s.id DESC
    LIMIT 15
");
$stmtSales->execute([$engineerId]);
$sales = $stmtSales->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= e($engineer['name']) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/engineers/index.php">Engineers</a></li>
                <li class="breadcrumb-item active"><?= e($engineer['engineer_code']) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/stock_out/create.php?engineer_id=<?= $engineer['id'] ?>" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-box-arrow-up-right me-1"></i> Issue Stock Out as <?= e($engineer['name']) ?>
        </a>
        <a href="<?= BASE_URL ?>modules/engineers/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">Today's Sales (₹)</div>
            <div class="stat-value text-success"><?= formatCurrency($engTodaySale) ?></div>
            <div class="small text-muted mt-1"><?= date('d-m-Y') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">Today's Stock Out</div>
            <div class="stat-value text-primary"><?= number_format($engTodayOut, 1) ?> <span class="fs-6 text-muted fw-normal">units</span></div>
            <div class="small text-muted mt-1">Dispatched today</div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">This Month's Sales</div>
            <div class="stat-value text-dark"><?= formatCurrency($engMonthSale) ?></div>
            <div class="small text-muted mt-1"><?= date('F Y') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-title">Total Lifetime Dispatches</div>
            <div class="stat-value text-secondary"><?= number_format($engTotalOut, 1) ?> <span class="fs-6 text-muted fw-normal">units</span></div>
            <div class="small text-muted mt-1">Across all clients &amp; sales</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Engineer Profile Details -->
    <div class="col-lg-4">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-person-badge text-primary me-2"></i>Profile Information</h6>
                <span class="badge bg-<?= ($engineer['status'] === 'active') ? 'success' : 'secondary' ?>"><?= ucfirst(e($engineer['status'])) ?></span>
            </div>
            <div class="erp-card-body p-0">
                <table class="table table-sm erp-table mb-0">
                    <tbody>
                        <tr><th class="ps-3 text-muted">Engineer Code</th><td class="pe-3 fw-bold font-monospace"><?= e($engineer['engineer_code']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Full Name</th><td class="pe-3 fw-bold text-dark"><?= e($engineer['name']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Mobile</th><td class="pe-3"><?= e($engineer['phone']) ?></td></tr>
                        <tr><th class="ps-3 text-muted">Email</th><td class="pe-3"><?= e($engineer['email'] ?? '-') ?></td></tr>
                        <tr><th class="ps-3 text-muted">Joining Date</th><td class="pe-3"><?= formatDate($engineer['joining_date']) ?></td></tr>
                        <tr>
                            <th class="ps-3 text-muted">Login User</th>
                            <td class="pe-3">
                                <?php if (!empty($engineer['login_username'])): ?>
                                    <span class="badge bg-light text-dark border">@<?= e($engineer['login_username']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">None</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!empty($engineer['last_login'])): ?>
                            <tr><th class="ps-3 text-muted">Last Login</th><td class="pe-3 text-muted small"><?= formatDateTime($engineer['last_login']) ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php if (!empty($engineer['address'])): ?>
                    <div class="p-3 border-top bg-light">
                        <div class="small fw-semibold text-secondary mb-1">Address:</div>
                        <div class="small text-muted"><?= nl2br(e($engineer['address'])) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Stock Out Transactions Attributed to this Engineer -->
    <div class="col-lg-8">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-box-arrow-up-right text-primary me-2"></i>Stock Out &amp; Issue History</h6>
                <a href="<?= BASE_URL ?>modules/reports/engineer_stock_out.php?engineer_id=<?= $engineer['id'] ?>" class="btn btn-sm btn-outline-primary">Full Issue Report</a>
            </div>
            <div class="erp-card-body p-0">
                <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                    <table class="table erp-table">
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Type</th>
                                <th>Product</th>
                                <th class="text-center">Issued Qty</th>
                                <th>Recipient (Client / Office)</th>
                                <th>Recorded By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stockOuts)): ?>
                                <tr><td colspan="6" class="text-center py-5 text-muted">No stock out transactions recorded for this engineer yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($stockOuts as $so): ?>
                                    <?php 
                                        $recipient = e($so['customer_name'] ?? $so['office_name'] ?? '-');
                                    ?>
                                    <tr>
                                        <td class="small text-muted text-nowrap"><?= formatDateTime($so['stock_out_date']) ?></td>
                                        <td>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                <?= e($so['stock_out_type']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= e($so['product_name']) ?></div>
                                            <span class="text-muted small"><?= e($so['sku']) ?></span>
                                        </td>
                                        <td class="text-center fw-bold text-danger">
                                            -<?= (float)$so['base_qty'] ?> <?= e($so['unit_short']) ?>
                                        </td>
                                        <td class="small"><?= $recipient ?></td>
                                        <td class="small text-muted"><?= e($so['recorded_by_username']) ?></td>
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
