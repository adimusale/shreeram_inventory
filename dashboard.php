<?php
/**
 * ShreeRamSoft Inventory ERP
 * Real-time Business Analytics Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_login();

$pageTitle = 'Executive Dashboard';
$db = getDB();
$user = current_user();
$isEngineer = is_engineer();
$engineerId = $user['engineer_id'] ?? null;

// ==========================================
// 1. Calculate KPI Metrics
// ==========================================

// Total Products & Categories
$totalProducts = (int)$db->query("SELECT COUNT(*) FROM products WHERE status != 'archived'")->fetchColumn();
$totalCategories = (int)$db->query("SELECT COUNT(*) FROM categories WHERE status = 'active'")->fetchColumn();

// Stock Metrics from live balances
$stockSummary = $db->query("
    SELECT 
        COALESCE(SUM(sb.current_stock), 0) as total_available_stock,
        COALESCE(SUM(sb.current_stock * p.purchase_price), 0) as total_stock_value
    FROM stock_balances sb
    JOIN products p ON p.id = sb.product_id
    WHERE p.status != 'archived'
")->fetch();
$totalAvailableStock = (float)($stockSummary['total_available_stock'] ?? 0);
$totalStockValue = (float)($stockSummary['total_stock_value'] ?? 0);

// Today's Date
$today = date('Y-m-d');

// Stock In Today (Base Qty)
$stmtIn = $db->prepare("SELECT COALESCE(SUM(qty_in), 0) FROM stock_transactions WHERE DATE(transaction_date) = ?");
$stmtIn->execute([$today]);
$stockInToday = (float)$stmtIn->fetchColumn();

// Stock Out Today (Base Qty)
$stmtOut = $db->prepare("SELECT COALESCE(SUM(qty_out), 0) FROM stock_transactions WHERE DATE(transaction_date) = ?");
$stmtOut->execute([$today]);
$stockOutToday = (float)$stmtOut->fetchColumn();

// Today's Sales Amount
$stmtSaleToday = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE sale_date = ?");
$stmtSaleToday->execute([$today]);
$salesToday = (float)$stmtSaleToday->fetchColumn();

// Today's Purchases Amount
$stmtPurToday = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM purchases WHERE purchase_date = ?");
$stmtPurToday->execute([$today]);
$purchasesToday = (float)$stmtPurToday->fetchColumn();

// Low Stock & Out of Stock counts
$lowStockCount = (int)$db->query("
    SELECT COUNT(*) 
    FROM stock_balances sb
    JOIN products p ON p.id = sb.product_id
    WHERE p.status = 'active' AND sb.current_stock > 0 AND sb.current_stock <= p.min_stock_level
")->fetchColumn();

$outOfStockCount = (int)$db->query("
    SELECT COUNT(*) 
    FROM stock_balances sb
    JOIN products p ON p.id = sb.product_id
    WHERE p.status = 'active' AND sb.current_stock <= 0
")->fetchColumn();

// Engineers & Suppliers
$totalEngineers = (int)$db->query("SELECT COUNT(*) FROM engineers WHERE status = 'active'")->fetchColumn();
$totalSuppliers = (int)$db->query("SELECT COUNT(*) FROM suppliers WHERE status = 'active'")->fetchColumn();

// ==========================================
// 2. Engineer Specific KPIs (If Engineer Role)
// ==========================================
$engTodaySalesAmount = 0.00;
$engTodayStockOutQty = 0.00;
$engMonthSalesAmount = 0.00;
$engTotalQtyIssued = 0.00;

if ($isEngineer && $engineerId) {
    // Engineer today's sales
    $stmtEngSale = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE engineer_id = ? AND sale_date = ?");
    $stmtEngSale->execute([$engineerId, $today]);
    $engTodaySalesAmount = (float)$stmtEngSale->fetchColumn();

    // Engineer today's stock out qty
    $stmtEngOut = $db->prepare("SELECT COALESCE(SUM(qty_out), 0) FROM stock_transactions WHERE engineer_id = ? AND DATE(transaction_date) = ?");
    $stmtEngOut->execute([$engineerId, $today]);
    $engTodayStockOutQty = (float)$stmtEngOut->fetchColumn();

    // Engineer month sales
    $thisMonthStart = date('Y-m-01');
    $stmtEngMonth = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE engineer_id = ? AND sale_date >= ?");
    $stmtEngMonth->execute([$engineerId, $thisMonthStart]);
    $engMonthSalesAmount = (float)$stmtEngMonth->fetchColumn();

    // Engineer total quantity issued
    $stmtEngTotal = $db->prepare("SELECT COALESCE(SUM(qty_out), 0) FROM stock_transactions WHERE engineer_id = ?");
    $stmtEngTotal->execute([$engineerId]);
    $engTotalQtyIssued = (float)$stmtEngTotal->fetchColumn();
}

// ==========================================
// 3. Engineer Performance Table (Admin view)
// ==========================================
$engineerPerformance = $db->query("
    SELECT 
        e.id,
        e.name as engineer_name,
        e.engineer_code,
        COUNT(DISTINCT s.id) as total_invoices,
        COALESCE(SUM(si.quantity), 0) as total_quantity_sold,
        COALESCE(SUM(s.grand_total), 0) as total_sales_amount
    FROM engineers e
    LEFT JOIN sales s ON s.engineer_id = e.id
    LEFT JOIN sale_items si ON si.sale_id = s.id
    WHERE e.status = 'active'
    GROUP BY e.id, e.name, e.engineer_code
    ORDER BY total_sales_amount DESC
")->fetchAll();

// ==========================================
// 4. Recent Stock Movements & Transactions
// ==========================================
$recentMovements = $db->query("
    SELECT 
        st.*, 
        p.name as product_name, 
        p.sku, 
        u.short_name as unit_short,
        e.name as engineer_name,
        usr.username as recorded_by
    FROM stock_transactions st
    JOIN products p ON p.id = st.product_id
    JOIN units u ON u.id = st.unit_id
    LEFT JOIN engineers e ON e.id = st.engineer_id
    JOIN users usr ON usr.id = st.user_id
    ORDER BY st.id DESC 
    LIMIT 8
")->fetchAll();

// ==========================================
// 5. Critical Alerts: Low & Out of Stock
// ==========================================
$criticalStockItems = $db->query("
    SELECT 
        p.id, 
        p.name, 
        p.sku, 
        p.min_stock_level, 
        c.name as category_name, 
        sb.current_stock,
        u.short_name as unit_short
    FROM products p
    JOIN stock_balances sb ON sb.product_id = p.id
    JOIN categories c ON c.id = p.category_id
    JOIN units u ON u.id = p.base_unit_id
    WHERE p.status = 'active' AND sb.current_stock <= p.min_stock_level
    ORDER BY sb.current_stock ASC
    LIMIT 6
")->fetchAll();

// ==========================================
// 6. Monthly Analytics for Chart.js (Last 6 Months)
// ==========================================
$monthlyLabels = [];
$monthlySalesData = [];
$monthlyPurchasesData = [];

for ($i = 5; $i >= 0; $i--) {
    $monthKey = date('Y-m', strtotime("-{$i} months"));
    $monthName = date('M Y', strtotime("-{$i} months"));
    $monthlyLabels[] = $monthName;

    // Sales in month
    $stmtMS = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM sales WHERE DATE_FORMAT(sale_date, '%Y-%m') = ?");
    $stmtMS->execute([$monthKey]);
    $monthlySalesData[] = (float)$stmtMS->fetchColumn();

    // Purchases in month
    $stmtMP = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) FROM purchases WHERE DATE_FORMAT(purchase_date, '%Y-%m') = ?");
    $stmtMP->execute([$monthKey]);
    $monthlyPurchasesData[] = (float)$stmtMP->fetchColumn();
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<!-- Engineer Dedicated KPI Banner (if Engineer logged in) -->
<?php if ($isEngineer): ?>
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm" style="background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); color: #ffffff; border-radius: 14px;">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <span class="badge bg-white text-primary mb-2 fw-bold">ENGINEER PORTAL</span>
                        <h4 class="fw-bold mb-1">Hello, <?= e($user['full_name']) ?>!</h4>
                        <p class="mb-0 text-white-50 small">Track your field dispatches, office issues, and sales entries in real-time.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="<?= BASE_URL ?>modules/stock_out/create.php" class="btn btn-light fw-semibold text-primary">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Issue Product / Stock Out
                        </a>
                        <a href="<?= BASE_URL ?>modules/sales/create.php" class="btn btn-outline-light fw-semibold">
                            <i class="bi bi-receipt me-1"></i> Direct Sale
                        </a>
                    </div>
                </div>
                
                <hr class="border-white-50 my-3">

                <div class="row g-3 text-center">
                    <div class="col-6 col-md-3">
                        <div class="text-white-50 small text-uppercase fw-semibold">My Sales Today</div>
                        <div class="fs-4 fw-bold mt-1"><?= formatCurrency($engTodaySalesAmount) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-white-50 small text-uppercase fw-semibold">Stock Out Today</div>
                        <div class="fs-4 fw-bold mt-1"><?= number_format($engTodayStockOutQty, 2) ?> units</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-white-50 small text-uppercase fw-semibold">This Month's Sales</div>
                        <div class="fs-4 fw-bold mt-1"><?= formatCurrency($engMonthSalesAmount) ?></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-white-50 small text-uppercase fw-semibold">Lifetime Quantity Issued</div>
                        <div class="fs-4 fw-bold mt-1"><?= number_format($engTotalQtyIssued, 2) ?> units</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- 12 Primary Business KPI Cards -->
<div class="row g-3 mb-4">
    <!-- Total Available Stock -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Available Stock</div>
                    <div class="stat-value"><?= number_format($totalAvailableStock, 0) ?> <span class="fs-6 text-muted fw-normal">units</span></div>
                </div>
                <div class="stat-icon-wrapper bg-primary-subtle text-primary">
                    <i class="bi bi-boxes"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Across <strong><?= $totalProducts ?></strong> registered products
            </div>
        </div>
    </div>

    <!-- Total Stock Value -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Total Stock Valuation</div>
                    <div class="stat-value"><?= formatCurrency($totalStockValue) ?></div>
                </div>
                <div class="stat-icon-wrapper bg-success-subtle text-success">
                    <i class="bi bi-currency-rupee"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Based on purchase costs
            </div>
        </div>
    </div>

    <!-- Today's Sales -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Today's Sales Revenue</div>
                    <div class="stat-value text-primary"><?= formatCurrency($salesToday) ?></div>
                </div>
                <div class="stat-icon-wrapper bg-info-subtle text-info">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Today's Stock Out: <strong><?= number_format($stockOutToday, 1) ?></strong> units
            </div>
        </div>
    </div>

    <!-- Stock In Today -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Today's Purchases</div>
                    <div class="stat-value"><?= formatCurrency($purchasesToday) ?></div>
                </div>
                <div class="stat-icon-wrapper bg-warning-subtle text-warning">
                    <i class="bi bi-cart-plus"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Stock In Today: <strong><?= number_format($stockInToday, 1) ?></strong> units
            </div>
        </div>
    </div>

    <!-- Low Stock Alert Card -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card <?= $lowStockCount > 0 ? 'border-warning' : '' ?>">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Low Stock Alert</div>
                    <div class="stat-value text-warning"><?= $lowStockCount ?></div>
                </div>
                <div class="stat-icon-wrapper bg-warning-subtle text-warning">
                    <i class="bi bi-exclamation-triangle"></i>
                </div>
            </div>
            <div class="mt-2 small">
                <a href="<?= BASE_URL ?>modules/reports/low_stock.php" class="text-decoration-none fw-semibold">View low stock list &rarr;</a>
            </div>
        </div>
    </div>

    <!-- Out of Stock Card -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card <?= $outOfStockCount > 0 ? 'border-danger' : '' ?>">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Out of Stock</div>
                    <div class="stat-value text-danger"><?= $outOfStockCount ?></div>
                </div>
                <div class="stat-icon-wrapper bg-danger-subtle text-danger">
                    <i class="bi bi-x-octagon"></i>
                </div>
            </div>
            <div class="mt-2 small">
                <a href="<?= BASE_URL ?>modules/reports/out_of_stock.php" class="text-decoration-none fw-semibold text-danger">Reorder immediately &rarr;</a>
            </div>
        </div>
    </div>

    <!-- Total Active Engineers -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Active Engineers</div>
                    <div class="stat-value"><?= $totalEngineers ?></div>
                </div>
                <div class="stat-icon-wrapper bg-purple-subtle text-primary">
                    <i class="bi bi-person-gear"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                Field technicians &amp; staff
            </div>
        </div>
    </div>

    <!-- Total Active Suppliers -->
    <div class="col-xl-3 col-md-6">
        <div class="stat-card">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-title">Active Suppliers</div>
                    <div class="stat-value"><?= $totalSuppliers ?></div>
                </div>
                <div class="stat-icon-wrapper bg-secondary-subtle text-secondary">
                    <i class="bi bi-truck"></i>
                </div>
            </div>
            <div class="mt-2 small text-muted">
                In <?= $totalCategories ?> categories
            </div>
        </div>
    </div>
</div>

<!-- Analytics Charts & Inventory Health -->
<div class="row g-4 mb-4">
    <!-- Sales vs Purchase Monthly Analytics Chart -->
    <div class="col-lg-8">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-bar-chart-line text-primary me-2"></i>Sales vs Purchases Analytics (Last 6 Months)</h6>
                <span class="badge bg-light text-muted border">Monthly Trend (₹)</span>
            </div>
            <div class="erp-card-body">
                <canvas id="salesPurchaseChart" height="110"></canvas>
            </div>
        </div>
    </div>

    <!-- Critical Low Stock & Reorder Alerts -->
    <div class="col-lg-4">
        <div class="erp-card h-100">
            <div class="erp-card-header">
                <h6 class="erp-card-title text-danger"><i class="bi bi-bell-fill text-danger me-2"></i>Stock Level Alerts</h6>
                <a href="<?= BASE_URL ?>modules/reports/low_stock.php" class="btn btn-sm btn-link p-0 text-decoration-none">View All</a>
            </div>
            <div class="erp-card-body p-0">
                <?php if (empty($criticalStockItems)): ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-check-circle text-success fs-1 d-block mb-2"></i>
                        All products are currently well-stocked!
                    </div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($criticalStockItems as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-3 py-2">
                                <div>
                                    <div class="fw-semibold text-dark small"><?= e($item['name']) ?></div>
                                    <span class="text-muted" style="font-size: 0.75rem;">SKU: <?= e($item['sku']) ?> | Min: <?= (float)$item['min_stock_level'] ?></span>
                                </div>
                                <div>
                                    <?php if ($item['current_stock'] <= 0): ?>
                                        <span class="badge bg-danger">OUT OF STOCK</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?= (float)$item['current_stock'] ?> <?= e($item['unit_short']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Engineer Sales Performance Table -->
<?php if (!$isEngineer): ?>
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="erp-card">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-trophy text-warning me-2"></i>Engineer Sales &amp; Dispatch Performance</h6>
                <a href="<?= BASE_URL ?>modules/reports/engineer_sales.php" class="btn btn-sm btn-outline-primary">Full Performance Report</a>
            </div>
            <div class="erp-card-body p-0">
                <div class="table-responsive">
                    <table class="table erp-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Engineer Name</th>
                                <th class="text-center">Invoices</th>
                                <th class="text-center">Units Sold</th>
                                <th class="text-end">Total Sales Revenue</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($engineerPerformance)): ?>
                                <tr><td colspan="6" class="text-center py-3 text-muted">No engineers found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($engineerPerformance as $eng): ?>
                                    <tr>
                                        <td><span class="badge bg-secondary-subtle text-secondary font-monospace"><?= e($eng['engineer_code']) ?></span></td>
                                        <td class="fw-semibold text-dark"><?= e($eng['engineer_name']) ?></td>
                                        <td class="text-center"><?= $eng['total_invoices'] ?></td>
                                        <td class="text-center fw-medium"><?= number_format((float)$eng['total_quantity_sold'], 0) ?></td>
                                        <td class="text-end fw-bold text-success"><?= formatCurrency($eng['total_sales_amount']) ?></td>
                                        <td class="text-center">
                                            <a href="<?= BASE_URL ?>modules/reports/engineer_stock_out.php?engineer_id=<?= $eng['id'] ?>" class="btn btn-sm btn-outline-secondary py-1 px-2" title="View Issues">
                                                <i class="bi bi-eye"></i> Log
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
    </div>
</div>
<?php endif; ?>

<!-- Recent Stock Ledger Transactions -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="erp-card">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-clock-history text-secondary me-2"></i>Recent Stock Movements (Ledger)</h6>
                <a href="<?= BASE_URL ?>modules/reports/stock_ledger.php" class="btn btn-sm btn-outline-primary">View Full Ledger</a>
            </div>
            <div class="erp-card-body p-0">
                <div class="table-responsive">
                    <table class="table erp-table">
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Type</th>
                                <th>Product</th>
                                <th>Movement Qty</th>
                                <th>Balance After</th>
                                <th>Engineer</th>
                                <th>User</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentMovements)): ?>
                                <tr><td colspan="8" class="text-center py-4 text-muted">No stock movements recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentMovements as $move): ?>
                                    <?php 
                                        $isIn = ($move['qty_in'] > 0);
                                        $badgeColor = match($move['movement_type']) {
                                            'PURCHASE', 'OPENING', 'CUSTOMER_RETURN', 'ADJUSTMENT_ADD' => 'success',
                                            'SALE' => 'primary',
                                            'OFFICE_ISSUE' => 'info',
                                            'DAMAGED', 'LOST', 'ADJUSTMENT_SUB' => 'danger',
                                            default => 'secondary'
                                        };
                                    ?>
                                    <tr>
                                        <td class="text-nowrap small text-muted"><?= formatDateTime($move['transaction_date']) ?></td>
                                        <td>
                                            <span class="badge bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> border border-<?= $badgeColor ?>-subtle">
                                                <?= e(str_replace('_', ' ', $move['movement_type'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= e($move['product_name']) ?></div>
                                            <span class="text-muted small"><?= e($move['sku']) ?></span>
                                        </td>
                                        <td>
                                            <?php if ($isIn): ?>
                                                <span class="text-success fw-bold">+<?= (float)$move['qty_in'] ?> <?= e($move['unit_short']) ?></span>
                                            <?php else: ?>
                                                <span class="text-danger fw-bold">-<?= (float)$move['qty_out'] ?> <?= e($move['unit_short']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold text-dark"><?= (float)$move['new_stock'] ?></td>
                                        <td><?= e($move['engineer_name'] ?? '-') ?></td>
                                        <td class="small text-muted"><?= e($move['recorded_by']) ?></td>
                                        <td class="small text-muted"><?= e($move['remarks'] ?? '-') ?></td>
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

<!-- Chart.js Script Initialization -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('salesPurchaseChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($monthlyLabels) ?>,
                datasets: [
                    {
                        label: 'Sales Revenue (₹)',
                        data: <?= json_encode($monthlySalesData) ?>,
                        backgroundColor: 'rgba(37, 99, 235, 0.85)',
                        borderColor: '#2563eb',
                        borderWidth: 1,
                        borderRadius: 6
                    },
                    {
                        label: 'Purchase Cost (₹)',
                        data: <?= json_encode($monthlyPurchasesData) ?>,
                        backgroundColor: 'rgba(245, 158, 11, 0.85)',
                        borderColor: '#f59e0b',
                        borderWidth: 1,
                        borderRadius: 6
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { boxWidth: 12, font: { size: 12 } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) label += ': ';
                                if (context.parsed.y !== null) {
                                    label += '₹' + context.parsed.y.toLocaleString('en-IN', {minimumFractionDigits: 2});
                                }
                                return label;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '₹' + value.toLocaleString('en-IN');
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
