<?php
/**
 * ShreeRamSoft Inventory ERP
 * Purchase Orders & Stock In History
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Purchase Orders';
$db = getDB();

// Filters
$supplierId = !empty($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : null;
$paymentStatus = sanitizeInput($_GET['payment_status'] ?? '');
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');

$sql = "
    SELECT 
        p.*, 
        s.name as supplier_name, 
        s.company_name, 
        s.phone as supplier_phone,
        u.username as recorded_by_username
    FROM purchases p
    JOIN suppliers s ON s.id = p.supplier_id
    JOIN users u ON u.id = p.user_id
    WHERE 1=1
";

$params = [];

if ($supplierId) {
    $sql .= " AND p.supplier_id = ?";
    $params[] = $supplierId;
}
if (!empty($paymentStatus)) {
    $sql .= " AND p.payment_status = ?";
    $params[] = $paymentStatus;
}
if (!empty($fromDate)) {
    $sql .= " AND p.purchase_date >= ?";
    $params[] = $fromDate;
}
if (!empty($toDate)) {
    $sql .= " AND p.purchase_date <= ?";
    $params[] = $toDate;
}
if (!empty($search)) {
    $sql .= " AND (p.purchase_no LIKE ? OR p.invoice_no LIKE ? OR s.name LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY p.purchase_date DESC, p.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll();

// Suppliers list for filter
$suppliers = $db->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();

// Aggregates
$totalPurchasesAmount = 0.00;
$totalPaidAmount = 0.00;
$totalDueAmount = 0.00;

foreach ($purchases as $pur) {
    $totalPurchasesAmount += (float)$pur['grand_total'];
    $totalPaidAmount += (float)$pur['paid_amount'];
    $totalDueAmount += round((float)$pur['grand_total'] - (float)$pur['paid_amount'], 2);
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Purchase Orders &amp; Stock In</h4>
        <p class="text-muted small mb-0">Record and review supplier deliveries, invoices, and payment statuses</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/purchases/create.php" class="btn btn-primary btn-sm fw-medium">
            <i class="bi bi-cart-plus me-1"></i> New Purchase Entry (Stock In)
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Purchases</div>
            <div class="stat-value text-dark"><?= formatCurrency($totalPurchasesAmount) ?></div>
            <div class="small text-muted mt-1"><?= count($purchases) ?> invoices in view</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Paid</div>
            <div class="stat-value text-success"><?= formatCurrency($totalPaidAmount) ?></div>
            <div class="small text-muted mt-1">Disbursed to suppliers</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-title">Total Outstanding Balance</div>
            <div class="stat-value text-<?= ($totalDueAmount > 0) ? 'danger' : 'success' ?>"><?= formatCurrency($totalDueAmount) ?></div>
            <div class="small text-muted mt-1">Payable to suppliers</div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="erp-card mb-3">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search PO #, Invoice #, Supplier..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="supplier_id" class="form-select form-select-sm">
                    <option value="">All Suppliers</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= ($supplierId === (int)$s['id']) ? 'selected' : '' ?>>
                            <?= e($s['name']) ?>
                        </option>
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
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Filter</button>
                <?php if ($supplierId || !empty($paymentStatus) || !empty($fromDate) || !empty($search)): ?>
                    <a href="<?= BASE_URL ?>modules/purchases/index.php" class="btn btn-sm btn-outline-danger" title="Clear"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Purchases Table -->
<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="purchases-table">
                <thead>
                    <tr>
                        <th>PO Number</th>
                        <th>Purchase Date</th>
                        <th>Supplier</th>
                        <th>Supplier Inv #</th>
                        <th class="text-end">Grand Total</th>
                        <th class="text-end">Paid Amount</th>
                        <th class="text-end">Balance Due</th>
                        <th class="text-center">Status</th>
                        <th>Recorded By</th>
                        <th class="text-end" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($purchases)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No purchase orders found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($purchases as $p): ?>
                            <?php 
                                $due = round((float)$p['grand_total'] - (float)$p['paid_amount'], 2);
                                $badgeColor = match($p['payment_status']) {
                                    'paid' => 'success',
                                    'partial' => 'warning',
                                    default => 'danger'
                                };
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/purchases/view.php?id=<?= $p['id'] ?>" class="fw-bold font-monospace text-decoration-none">
                                        <?= e($p['purchase_no']) ?>
                                    </a>
                                </td>
                                <td class="small text-muted"><?= formatDate($p['purchase_date']) ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($p['supplier_name']) ?></div>
                                    <?php if (!empty($p['company_name'])): ?>
                                        <span class="text-muted small"><?= e($p['company_name']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace small"><?= e($p['invoice_no']) ?></td>
                                <td class="text-end fw-bold text-dark"><?= formatCurrency($p['grand_total']) ?></td>
                                <td class="text-end text-success fw-medium"><?= formatCurrency($p['paid_amount']) ?></td>
                                <td class="text-end fw-bold text-<?= ($due > 0) ? 'danger' : 'muted' ?>"><?= formatCurrency($due) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border border-<?= $badgeColor ?>-subtle">
                                        <?= strtoupper(e($p['payment_status'])) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= e($p['recorded_by_username']) ?></td>
                                <td class="text-end">
                                    <a href="<?= BASE_URL ?>modules/purchases/view.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary btn-action-icon" title="View & Print">
                                        <i class="bi bi-eye"></i>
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
