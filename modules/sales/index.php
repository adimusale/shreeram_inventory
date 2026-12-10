<?php
/**
 * ShreeRamSoft Inventory ERP
 * Sales Invoices Register & Revenue Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Sales Invoices';
$db = getDB();
$currentUser = current_user();

// Filters
$engineerId = !empty($_GET['engineer_id']) ? (int)$_GET['engineer_id'] : null;
$customerId = !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
$paymentStatus = sanitizeInput($_GET['payment_status'] ?? '');
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        s.*, 
        c.name as customer_name, 
        c.phone as customer_phone,
        e.name as engineer_name, 
        e.engineer_code,
        usr.username as recorded_by_username
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    JOIN engineers e ON e.id = s.engineer_id
    JOIN users usr ON usr.id = s.user_id
    WHERE 1=1
";

$params = [];

if ($engineerId) {
    $sql .= " AND s.engineer_id = ?";
    $params[] = $engineerId;
}
if ($customerId) {
    $sql .= " AND s.customer_id = ?";
    $params[] = $customerId;
}
if (!empty($paymentStatus)) {
    $sql .= " AND s.payment_status = ?";
    $params[] = $paymentStatus;
}
if (!empty($fromDate)) {
    $sql .= " AND s.sale_date >= ?";
    $params[] = $fromDate;
}
if (!empty($toDate)) {
    $sql .= " AND s.sale_date <= ?";
    $params[] = $toDate;
}
if (!empty($search)) {
    $sql .= " AND (s.invoice_no LIKE ? OR c.name LIKE ? OR e.name LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY s.sale_date DESC, s.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Dropdowns
$engineers = $db->query("SELECT id, name FROM engineers ORDER BY name ASC")->fetchAll();
$customers = $db->query("SELECT id, name FROM customers ORDER BY name ASC")->fetchAll();

// KPI Calculations
$totalSalesRevenue = 0.00;
$totalCollected = 0.00;
$totalDue = 0.00;

foreach ($sales as $sale) {
    $totalSalesRevenue += (float)$sale['grand_total'];
    $totalCollected += (float)$sale['paid_amount'];
    $totalDue += (float)$sale['balance_due'];
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Sales Management &amp; Invoices</h4>
        <p class="text-muted small mb-0">Direct customer sales, POS invoices, engineer attribution, and revenue tracking</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/sales/create.php" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-plus-lg me-1"></i> New Sales Invoice
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Sales Revenue</div>
            <div class="stat-value text-primary"><?= formatCurrency($totalSalesRevenue) ?></div>
            <div class="small text-muted mt-1"><?= count($sales) ?> invoices in view</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Amount Collected</div>
            <div class="stat-value text-success"><?= formatCurrency($totalCollected) ?></div>
            <div class="small text-muted mt-1">Paid in cash / UPI / bank</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Receivables (Due)</div>
            <div class="stat-value text-<?= ($totalDue > 0) ? 'danger' : 'muted' ?>"><?= formatCurrency($totalDue) ?></div>
            <div class="small text-muted mt-1">Pending customer dues</div>
        </div>
    </div>
</div>

<!-- Filters Bar -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search invoice #, customer..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <select name="engineer_id" class="form-select form-select-sm">
                    <option value="">All Engineers</option>
                    <?php foreach ($engineers as $eng): ?>
                        <option value="<?= $eng['id'] ?>" <?= ($engineerId === (int)$eng['id']) ? 'selected' : '' ?>><?= e($eng['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="customer_id" class="form-select form-select-sm">
                    <option value="">All Customers</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= ($customerId === (int)$c['id']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="">All Payments</option>
                    <option value="paid" <?= ($paymentStatus === 'paid') ? 'selected' : '' ?>>Paid</option>
                    <option value="partial" <?= ($paymentStatus === 'partial') ? 'selected' : '' ?>>Partial</option>
                    <option value="unpaid" <?= ($paymentStatus === 'unpaid') ? 'selected' : '' ?>>Unpaid</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($fromDate) ?>" title="From Date">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if ($engineerId || $customerId || !empty($paymentStatus) || !empty($fromDate) || !empty($search)): ?>
                    <a href="<?= BASE_URL ?>modules/sales/index.php" class="btn btn-sm btn-outline-danger" title="Clear"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Sales Invoices Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="sales-table">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Sale Date</th>
                        <th>Customer</th>
                        <th>Attributed Engineer</th>
                        <th class="text-end">Grand Total</th>
                        <th class="text-end">Paid Amount</th>
                        <th class="text-end">Balance Due</th>
                        <th class="text-center">Status</th>
                        <th>Method</th>
                        <th class="text-end" style="width: 80px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sales)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No sales invoices recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sales as $s): ?>
                            <?php 
                                $badgeColor = match($s['payment_status']) {
                                    'paid' => 'success',
                                    'partial' => 'warning text-dark',
                                    default => 'danger'
                                };
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/sales/invoice.php?id=<?= $s['id'] ?>" class="fw-bold font-monospace text-decoration-none">
                                        <?= e($s['invoice_no']) ?>
                                    </a>
                                </td>
                                <td class="small text-muted text-nowrap"><?= formatDate($s['sale_date']) ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($s['customer_name'] ?? 'Walk-in Customer') ?></div>
                                    <?php if (!empty($s['customer_phone'])): ?>
                                        <span class="text-muted small"><?= e($s['customer_phone']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <i class="bi bi-person-fill text-primary me-1"></i><?= e($s['engineer_name']) ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-dark"><?= formatCurrency($s['grand_total']) ?></td>
                                <td class="text-end text-success fw-medium"><?= formatCurrency($s['paid_amount']) ?></td>
                                <td class="text-end fw-bold text-<?= ($s['balance_due'] > 0) ? 'danger' : 'muted' ?>">
                                    <?= formatCurrency($s['balance_due']) ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border">
                                        <?= strtoupper(e($s['payment_status'])) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= e($s['payment_method']) ?></td>
                                <td class="text-end">
                                    <a href="<?= BASE_URL ?>modules/sales/invoice.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary btn-action-icon" title="View & Print Invoice">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
