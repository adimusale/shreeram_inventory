<?php
/**
 * ShreeRamSoft Inventory ERP
 * Comprehensive Report Center Hub
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Reporting Center & Business Intelligence';

$reportsList = [
    [
        'id'          => 'current_stock',
        'title'       => '1. Current Stock Report',
        'desc'        => 'Live physical stock balance, valuation, and min threshold status for all products.',
        'icon'        => 'bi-boxes',
        'color'       => 'primary',
        'category'    => 'Inventory'
    ],
    [
        'id'          => 'stock_in',
        'title'       => '2. Stock In Report',
        'desc'        => 'Incoming deliveries, purchase receipts, opening stock, and supplier stock entries.',
        'icon'        => 'bi-arrow-down-left-square',
        'color'       => 'success',
        'category'    => 'Inventory'
    ],
    [
        'id'          => 'stock_out',
        'title'       => '3. Stock Out Report',
        'desc'        => 'All hardware dispatches, sales, office issues, service usages, and adjustments.',
        'icon'        => 'bi-arrow-up-right-square',
        'color'       => 'danger',
        'category'    => 'Inventory'
    ],
    [
        'id'          => 'product_movement',
        'title'       => '4. Product-wise Movement Report',
        'desc'        => 'In-depth turnover, total in, total out, and velocity per product.',
        'icon'        => 'bi-arrow-left-right',
        'color'       => 'info',
        'category'    => 'Inventory'
    ],
    [
        'id'          => 'daily_sales',
        'title'       => '5. Daily Sales Report',
        'desc'        => 'Day-to-day invoice count, gross sales, GST collected, and cash received.',
        'icon'        => 'bi-calendar-day',
        'color'       => 'primary',
        'category'    => 'Sales & Billing'
    ],
    [
        'id'          => 'monthly_sales',
        'title'       => '6. Monthly Sales Report',
        'desc'        => 'Month-wise revenue comparison, top performing sales reps, and seasonal trends.',
        'icon'        => 'bi-calendar-month',
        'color'       => 'primary',
        'category'    => 'Sales & Billing'
    ],
    [
        'id'          => 'yearly_sales',
        'title'       => '7. Yearly Sales Report',
        'desc'        => 'Annual sales summaries, financial year comparisons, and total revenue.',
        'icon'        => 'bi-calendar-range',
        'color'       => 'primary',
        'category'    => 'Sales & Billing'
    ],
    [
        'id'          => 'purchases',
        'title'       => '8. Purchase Report',
        'desc'        => 'Procurement expenditures, supplier invoices, taxes paid, and pending balances.',
        'icon'        => 'bi-cart-check',
        'color'       => 'warning',
        'category'    => 'Purchases'
    ],
    [
        'id'          => 'supplier_purchases',
        'title'       => '9. Supplier-wise Purchase Report',
        'desc'        => 'Purchases grouped by distributor, vendor totals, and outstanding dues.',
        'icon'        => 'bi-truck',
        'color'       => 'warning',
        'category'    => 'Purchases'
    ],
    [
        'id'          => 'engineer_sales',
        'title'       => '10. Engineer-wise Sales Report',
        'desc'        => 'Revenue generated, invoice count, and sales commission/performance per technician.',
        'icon'        => 'bi-person-check',
        'color'       => 'success',
        'category'    => 'Engineer Attribution'
    ],
    [
        'id'          => 'engineer_stock_out',
        'title'       => '11. Engineer-wise Stock Out Report',
        'desc'        => 'Detailed log of all hardware units issued to each engineer for field dispatches.',
        'icon'        => 'bi-person-gear',
        'color'       => 'secondary',
        'category'    => 'Engineer Attribution'
    ],
    [
        'id'          => 'customer_sales',
        'title'       => '12. Customer-wise Sales Report',
        'desc'        => 'Purchase history by client, frequent buyers, and receivables summary.',
        'icon'        => 'bi-people',
        'color'       => 'info',
        'category'    => 'Partners'
    ],
    [
        'id'          => 'office_issues',
        'title'       => '13. Office-wise Issue Report',
        'desc'        => 'Hardware deployed to corporate offices, schools, diagnostic labs, and AMC sites.',
        'icon'        => 'bi-buildings',
        'color'       => 'info',
        'category'    => 'Partners'
    ],
    [
        'id'          => 'low_stock',
        'title'       => '14. Low Stock Report',
        'desc'        => 'Critical inventory running below minimum reorder thresholds.',
        'icon'        => 'bi-exclamation-triangle',
        'color'       => 'warning',
        'category'    => 'Audits & Alerts'
    ],
    [
        'id'          => 'out_of_stock',
        'title'       => '15. Out of Stock Report',
        'desc'        => 'Zero balance catalog items requiring immediate supplier purchase orders.',
        'icon'        => 'bi-x-octagon',
        'color'       => 'danger',
        'category'    => 'Audits & Alerts'
    ],
    [
        'id'          => 'damaged_stock',
        'title'       => '16. Damaged Stock Report',
        'desc'        => 'Quarantined defective components, write-offs, and service damage breakdown.',
        'icon'        => 'bi-bandaid',
        'color'       => 'danger',
        'category'    => 'Audits & Alerts'
    ],
    [
        'id'          => 'returns',
        'title'       => '17. Returns Report',
        'desc'        => 'Audit trail of customer returns, supplier returns, and office recoveries.',
        'icon'        => 'bi-arrow-return-left',
        'color'       => 'secondary',
        'category'    => 'Audits & Alerts'
    ],
    [
        'id'          => 'stock_ledger',
        'title'       => '18. Complete Stock Ledger Report',
        'desc'        => 'The auditable source of truth: every chronological opening, in, out, and balance.',
        'icon'        => 'bi-journal-bookmark',
        'color'       => 'primary',
        'category'    => 'Financial & Audit'
    ],
    [
        'id'          => 'profitability',
        'title'       => '19. Profitability & Margins Report',
        'desc'        => 'Gross profit, margin %, cost price vs selling price across all completed sales.',
        'icon'        => 'bi-cash-coin',
        'color'       => 'success',
        'category'    => 'Financial & Audit'
    ]
];

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Executive Report Center</h4>
        <p class="text-muted small mb-0">19 comprehensive inventory, engineer attribution, sales, purchase, and financial audit reports</p>
    </div>
    <div>
        <span class="badge bg-light text-dark border px-3 py-2">
            <i class="bi bi-clock-history me-1 text-primary"></i> Indian Standard Time (IST)
        </span>
    </div>
</div>

<div class="row g-4">
    <?php foreach ($reportsList as $rep): ?>
        <div class="col-md-6 col-lg-4">
            <div class="erp-card h-100 d-flex flex-column">
                <div class="erp-card-body flex-grow-1">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="badge bg-<?= $rep['color'] ?>-subtle text-<?= $rep['color'] ?> border border-<?= $rep['color'] ?>-subtle">
                            <?= e($rep['category']) ?>
                        </span>
                        <div class="stat-icon-wrapper bg-<?= $rep['color'] ?>-subtle text-<?= $rep['color'] ?>" style="width: 38px; height: 38px; font-size: 1.15rem;">
                            <i class="bi <?= $rep['icon'] ?>"></i>
                        </div>
                    </div>
                    <h6 class="fw-bold text-dark mb-2"><?= e($rep['title']) ?></h6>
                    <p class="text-muted small mb-0"><?= e($rep['desc']) ?></p>
                </div>
                <div class="p-3 bg-light border-top d-flex justify-content-between align-items-center rounded-bottom">
                    <a href="<?= BASE_URL ?>modules/reports/view.php?type=<?= $rep['id'] ?>" class="btn btn-sm btn-outline-primary fw-medium">
                        <i class="bi bi-table me-1"></i> View Report
                    </a>
                    <a href="<?= BASE_URL ?>modules/reports/view.php?type=<?= $rep['id'] ?>&export=csv" class="btn btn-sm btn-link text-muted p-0 text-decoration-none" title="Download CSV">
                        <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV
                    </a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
