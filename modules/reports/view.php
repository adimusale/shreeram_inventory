<?php
/**
 * ShreeRamSoft Inventory ERP
 * Unified Reporting Engine & CSV Exporter (19 Reports)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$db = getDB();
$reportType = sanitizeInput($_GET['type'] ?? 'current_stock');
$exportCsv = (($_GET['export'] ?? '') === 'csv');

// Date Preset Resolver
$datePreset = sanitizeInput($_GET['date_preset'] ?? 'this_month');
$fromDate = sanitizeInput($_GET['from_date'] ?? '');
$toDate = sanitizeInput($_GET['to_date'] ?? '');

$today = date('Y-m-d');

if ($datePreset === 'today') {
    $fromDate = $today;
    $toDate = $today;
} elseif ($datePreset === 'yesterday') {
    $fromDate = date('Y-m-d', strtotime('-1 day'));
    $toDate = date('Y-m-d', strtotime('-1 day'));
} elseif ($datePreset === 'last_7_days') {
    $fromDate = date('Y-m-d', strtotime('-6 days'));
    $toDate = $today;
} elseif ($datePreset === 'this_month') {
    $fromDate = date('Y-m-01');
    $toDate = date('Y-m-t');
} elseif ($datePreset === 'previous_month') {
    $fromDate = date('Y-m-01', strtotime('first day of last month'));
    $toDate = date('Y-m-t', strtotime('last day of last month'));
} elseif ($datePreset === 'this_year') {
    $fromDate = date('Y-01-01');
    $toDate = date('Y-12-31');
}

// Entity Filters
$productId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : null;
$engineerId = !empty($_GET['engineer_id']) ? (int)$_GET['engineer_id'] : null;
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$supplierId = !empty($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : null;
$customerId = !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
$officeId = !empty($_GET['office_id']) ? (int)$_GET['office_id'] : null;

$columns = [];
$rows = [];
$reportTitle = 'Report';
$summaryCards = [];

// ==========================================
// 19 Reports Logic
// ==========================================

switch ($reportType) {
    case 'current_stock':
        $reportTitle = 'Current Stock & Inventory Valuation Report';
        $columns = ['Product Code', 'Product Name', 'SKU', 'Category', 'Unit', 'Min Alert', 'Current Stock', 'Cost Price (₹)', 'Stock Valuation (₹)'];
        $sql = "
            SELECT p.product_code, p.name, p.sku, c.name as category_name, u.short_name, p.min_stock_level,
                   COALESCE(sb.current_stock, 0.00) as current_stock, p.purchase_price,
                   (COALESCE(sb.current_stock, 0.00) * p.purchase_price) as stock_valuation
            FROM products p
            JOIN categories c ON c.id = p.category_id
            JOIN units u ON u.id = p.base_unit_id
            LEFT JOIN stock_balances sb ON sb.product_id = p.id
            WHERE p.status != 'archived'
        ";
        if ($categoryId) $sql .= " AND p.category_id = {$categoryId}";
        $sql .= " ORDER BY p.name ASC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['product_code'], $d['name'], $d['sku'], $d['category_name'],
                $d['short_name'], (float)$d['min_stock_level'], (float)$d['current_stock'],
                (float)$d['purchase_price'], (float)$d['stock_valuation']
            ];
        }
        break;

    case 'stock_in':
        $reportTitle = 'Stock In & Incoming Inventory Report';
        $columns = ['Date & Time', 'Movement Type', 'Reference No', 'Product', 'SKU', 'Unit', 'Qty In', 'Unit Price (₹)', 'Total Amount (₹)', 'Recorded By'];
        $sql = "
            SELECT st.transaction_date, st.movement_type, st.reference_no, p.name as product_name, p.sku,
                   u.short_name, st.qty_in, st.unit_price, st.total_amount, usr.username
            FROM stock_transactions st
            JOIN products p ON p.id = st.product_id
            JOIN units u ON u.id = st.unit_id
            JOIN users usr ON usr.id = st.user_id
            WHERE st.qty_in > 0
        ";
        if ($fromDate) $sql .= " AND DATE(st.transaction_date) >= '{$fromDate}'";
        if ($toDate) $sql .= " AND DATE(st.transaction_date) <= '{$toDate}'";
        if ($productId) $sql .= " AND st.product_id = {$productId}";
        $sql .= " ORDER BY st.transaction_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDateTime($d['transaction_date']), $d['movement_type'], $d['reference_no'] ?? '-',
                $d['product_name'], $d['sku'], $d['short_name'], (float)$d['qty_in'],
                (float)$d['unit_price'], (float)$d['total_amount'], $d['username']
            ];
        }
        break;

    case 'stock_out':
        $reportTitle = 'Stock Out & Dispatches Report';
        $columns = ['Date & Time', 'Stock Out Type', 'SO No', 'Product', 'SKU', 'Issued Qty', 'Unit', 'Engineer', 'Recipient', 'Total (₹)'];
        $sql = "
            SELECT so.stock_out_date, so.stock_out_type, so.stock_out_no, p.name as product_name, p.sku,
                   so.unit_qty, u.short_name, e.name as engineer_name,
                   COALESCE(c.name, o.name, 'Internal') as recipient, so.total_amount
            FROM stock_outs so
            JOIN products p ON p.id = so.product_id
            JOIN units u ON u.id = so.unit_id
            JOIN engineers e ON e.id = so.engineer_id
            LEFT JOIN customers c ON c.id = so.customer_id
            LEFT JOIN offices o ON o.id = so.office_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND DATE(so.stock_out_date) >= '{$fromDate}'";
        if ($toDate) $sql .= " AND DATE(so.stock_out_date) <= '{$toDate}'";
        if ($engineerId) $sql .= " AND so.engineer_id = {$engineerId}";
        if ($productId) $sql .= " AND so.product_id = {$productId}";
        $sql .= " ORDER BY so.stock_out_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDateTime($d['stock_out_date']), $d['stock_out_type'], $d['stock_out_no'],
                $d['product_name'], $d['sku'], (float)$d['unit_qty'], $d['short_name'],
                $d['engineer_name'], $d['recipient'], (float)$d['total_amount']
            ];
        }
        break;

    case 'product_movement':
        $reportTitle = 'Product-wise Movement & Velocity Report';
        $columns = ['Product Code', 'Product Name', 'SKU', 'Category', 'Lifetime In', 'Lifetime Out', 'Current Stock', 'Turnover Ratio'];
        $sql = "
            SELECT p.product_code, p.name, p.sku, c.name as category_name,
                   COALESCE(sb.total_in, 0.00) as total_in,
                   COALESCE(sb.total_out, 0.00) as total_out,
                   COALESCE(sb.current_stock, 0.00) as current_stock
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN stock_balances sb ON sb.product_id = p.id
            WHERE p.status != 'archived'
            ORDER BY sb.total_out DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $tin = (float)$d['total_in'];
            $tout = (float)$d['total_out'];
            $ratio = ($tin > 0) ? round(($tout / $tin) * 100, 1) . '%' : '0%';
            $rows[] = [
                $d['product_code'], $d['name'], $d['sku'], $d['category_name'],
                $tin, $tout, (float)$d['current_stock'], $ratio
            ];
        }
        break;

    case 'daily_sales':
        $reportTitle = 'Daily Sales Breakdown Report';
        $columns = ['Date', 'Invoices Count', 'Gross Sales (₹)', 'Tax Amount (₹)', 'Discounts (₹)', 'Net Revenue (₹)', 'Amount Collected (₹)'];
        $sql = "
            SELECT sale_date, COUNT(id) as total_invoices,
                   SUM(subtotal) as gross_sales, SUM(tax_amount) as total_tax,
                   SUM(discount_amount) as total_discount, SUM(grand_total) as net_sales,
                   SUM(paid_amount) as total_collected
            FROM sales
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND sale_date >= '{$fromDate}'";
        if ($toDate) $sql .= " AND sale_date <= '{$toDate}'";
        $sql .= " GROUP BY sale_date ORDER BY sale_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDate($d['sale_date']), (int)$d['total_invoices'], (float)$d['gross_sales'],
                (float)$d['total_tax'], (float)$d['total_discount'], (float)$d['net_sales'], (float)$d['total_collected']
            ];
        }
        break;

    case 'monthly_sales':
        $reportTitle = 'Monthly Sales Performance Report';
        $columns = ['Month', 'Invoices Count', 'Grand Sales (₹)', 'Collected (₹)', 'Balance Due (₹)'];
        $sql = "
            SELECT DATE_FORMAT(sale_date, '%Y-%m') as sale_month, COUNT(id) as total_invoices,
                   SUM(grand_total) as total_sales, SUM(paid_amount) as total_collected,
                   SUM(balance_due) as total_due
            FROM sales
            GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
            ORDER BY sale_month DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $monthLabel = date('F Y', strtotime($d['sale_month'] . '-01'));
            $rows[] = [
                $monthLabel, (int)$d['total_invoices'], (float)$d['total_sales'],
                (float)$d['total_collected'], (float)$d['total_due']
            ];
        }
        break;

    case 'yearly_sales':
        $reportTitle = 'Yearly Sales Annual Report';
        $columns = ['Year', 'Total Invoices', 'Annual Sales (₹)', 'Annual Collected (₹)', 'Outstanding Balance (₹)'];
        $sql = "
            SELECT YEAR(sale_date) as sale_year, COUNT(id) as total_invoices,
                   SUM(grand_total) as total_sales, SUM(paid_amount) as total_collected,
                   SUM(balance_due) as total_due
            FROM sales
            GROUP BY YEAR(sale_date)
            ORDER BY sale_year DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['sale_year'], (int)$d['total_invoices'], (float)$d['total_sales'],
                (float)$d['total_collected'], (float)$d['total_due']
            ];
        }
        break;

    case 'purchases':
        $reportTitle = 'Purchases & Procurement Report';
        $columns = ['Date', 'PO Number', 'Supplier', 'Invoice #', 'Subtotal (₹)', 'Tax (₹)', 'Grand Total (₹)', 'Paid (₹)', 'Due (₹)', 'Status'];
        $sql = "
            SELECT p.purchase_date, p.purchase_no, s.name as supplier_name, p.invoice_no,
                   p.subtotal, p.tax_amount, p.grand_total, p.paid_amount,
                   (p.grand_total - p.paid_amount) as balance_due, p.payment_status
            FROM purchases p
            JOIN suppliers s ON s.id = p.supplier_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND p.purchase_date >= '{$fromDate}'";
        if ($toDate) $sql .= " AND p.purchase_date <= '{$toDate}'";
        if ($supplierId) $sql .= " AND p.supplier_id = {$supplierId}";
        $sql .= " ORDER BY p.purchase_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDate($d['purchase_date']), $d['purchase_no'], $d['supplier_name'], $d['invoice_no'],
                (float)$d['subtotal'], (float)$d['tax_amount'], (float)$d['grand_total'],
                (float)$d['paid_amount'], (float)$d['balance_due'], strtoupper($d['payment_status'])
            ];
        }
        break;

    case 'supplier_purchases':
        $reportTitle = 'Supplier-wise Purchase Report';
        $columns = ['Supplier Code', 'Supplier Name', 'GSTIN', 'Invoices Count', 'Total Purchased (₹)', 'Total Paid (₹)', 'Balance Due (₹)'];
        $sql = "
            SELECT s.supplier_code, s.name, s.gst_number,
                   COUNT(p.id) as total_invoices,
                   COALESCE(SUM(p.grand_total), 0.00) as total_purchased,
                   COALESCE(SUM(p.paid_amount), 0.00) as total_paid,
                   COALESCE(SUM(p.grand_total - p.paid_amount), 0.00) as total_due
            FROM suppliers s
            LEFT JOIN purchases p ON p.supplier_id = s.id
            GROUP BY s.id
            ORDER BY total_purchased DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['supplier_code'], $d['name'], $d['gst_number'] ?? '-', (int)$d['total_invoices'],
                (float)$d['total_purchased'], (float)$d['total_paid'], (float)$d['total_due']
            ];
        }
        break;

    case 'engineer_sales':
        $reportTitle = 'Engineer-wise Sales Attribution Report';
        $columns = ['Engineer Code', 'Engineer Name', 'Invoices Closed', 'Units Sold', 'Total Sales Revenue (₹)'];
        $sql = "
            SELECT e.engineer_code, e.name as engineer_name,
                   COUNT(DISTINCT s.id) as total_invoices,
                   COALESCE(SUM(si.quantity), 0.00) as total_units_sold,
                   COALESCE(SUM(s.grand_total), 0.00) as total_sales
            FROM engineers e
            LEFT JOIN sales s ON s.engineer_id = e.id
            LEFT JOIN sale_items si ON si.sale_id = s.id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND (s.sale_date IS NULL OR s.sale_date >= '{$fromDate}')";
        if ($toDate) $sql .= " AND (s.sale_date IS NULL OR s.sale_date <= '{$toDate}')";
        if ($engineerId) $sql .= " AND e.id = {$engineerId}";
        $sql .= " GROUP BY e.id ORDER BY total_sales DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['engineer_code'], $d['engineer_name'], (int)$d['total_invoices'],
                (float)$d['total_units_sold'], (float)$d['total_sales']
            ];
        }
        break;

    case 'engineer_stock_out':
        $reportTitle = 'Engineer-wise Stock Out Dispatches Report';
        $columns = ['Date & Time', 'Engineer', 'SO No', 'Stock Out Type', 'Product', 'Quantity', 'Recipient', 'Amount (₹)'];
        $sql = "
            SELECT so.stock_out_date, e.name as engineer_name, so.stock_out_no, so.stock_out_type,
                   p.name as product_name, so.unit_qty, u.short_name,
                   COALESCE(c.name, o.name, 'Internal') as recipient, so.total_amount
            FROM stock_outs so
            JOIN engineers e ON e.id = so.engineer_id
            JOIN products p ON p.id = so.product_id
            JOIN units u ON u.id = so.unit_id
            LEFT JOIN customers c ON c.id = so.customer_id
            LEFT JOIN offices o ON o.id = so.office_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND DATE(so.stock_out_date) >= '{$fromDate}'";
        if ($toDate) $sql .= " AND DATE(so.stock_out_date) <= '{$toDate}'";
        if ($engineerId) $sql .= " AND so.engineer_id = {$engineerId}";
        $sql .= " ORDER BY so.stock_out_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDateTime($d['stock_out_date']), $d['engineer_name'], $d['stock_out_no'],
                $d['stock_out_type'], $d['product_name'], (float)$d['unit_qty'] . ' ' . $d['short_name'],
                $d['recipient'], (float)$d['total_amount']
            ];
        }
        break;

    case 'customer_sales':
        $reportTitle = 'Customer-wise Sales Report';
        $columns = ['Customer Code', 'Customer Name', 'Phone', 'Invoices', 'Total Billed (₹)', 'Paid (₹)', 'Due Balance (₹)'];
        $sql = "
            SELECT c.customer_code, c.name, c.phone,
                   COUNT(s.id) as total_invoices,
                   COALESCE(SUM(s.grand_total), 0.00) as total_billed,
                   COALESCE(SUM(s.paid_amount), 0.00) as total_paid,
                   COALESCE(SUM(s.balance_due), 0.00) as total_due
            FROM customers c
            LEFT JOIN sales s ON s.customer_id = c.id
            GROUP BY c.id
            ORDER BY total_billed DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['customer_code'], $d['name'], $d['phone'], (int)$d['total_invoices'],
                (float)$d['total_billed'], (float)$d['total_paid'], (float)$d['total_due']
            ];
        }
        break;

    case 'office_issues':
        $reportTitle = 'Office & Client Issue Report';
        $columns = ['Date', 'Office Name', 'Contact Person', 'Product', 'Quantity', 'Attributed Engineer', 'Voucher #'];
        $sql = "
            SELECT so.stock_out_date, o.name as office_name, o.contact_person,
                   p.name as product_name, so.unit_qty, u.short_name,
                   e.name as engineer_name, so.stock_out_no
            FROM stock_outs so
            JOIN offices o ON o.id = so.office_id
            JOIN products p ON p.id = so.product_id
            JOIN units u ON u.id = so.unit_id
            JOIN engineers e ON e.id = so.engineer_id
            WHERE so.office_id IS NOT NULL
        ";
        if ($officeId) $sql .= " AND so.office_id = {$officeId}";
        if ($fromDate) $sql .= " AND DATE(so.stock_out_date) >= '{$fromDate}'";
        if ($toDate) $sql .= " AND DATE(so.stock_out_date) <= '{$toDate}'";
        $sql .= " ORDER BY so.stock_out_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDateTime($d['stock_out_date']), $d['office_name'], $d['contact_person'] ?? '-',
                $d['product_name'], (float)$d['unit_qty'] . ' ' . $d['short_name'],
                $d['engineer_name'], $d['stock_out_no']
            ];
        }
        break;

    case 'low_stock':
        $reportTitle = 'Low Stock Alert Report';
        $columns = ['Product Code', 'Product Name', 'SKU', 'Category', 'Available Stock', 'Min Alert Threshold', 'Unit'];
        $sql = "
            SELECT p.product_code, p.name, p.sku, c.name as category_name,
                   sb.current_stock, p.min_stock_level, u.short_name
            FROM products p
            JOIN categories c ON c.id = p.category_id
            JOIN units u ON u.id = p.base_unit_id
            JOIN stock_balances sb ON sb.product_id = p.id
            WHERE p.status = 'active' AND sb.current_stock > 0 AND sb.current_stock <= p.min_stock_level
            ORDER BY sb.current_stock ASC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['product_code'], $d['name'], $d['sku'], $d['category_name'],
                (float)$d['current_stock'], (float)$d['min_stock_level'], $d['short_name']
            ];
        }
        break;

    case 'out_of_stock':
        $reportTitle = 'Out of Stock Immediate Reorder Report';
        $columns = ['Product Code', 'Product Name', 'SKU', 'Category', 'Min Threshold', 'Unit', 'Status'];
        $sql = "
            SELECT p.product_code, p.name, p.sku, c.name as category_name,
                   p.min_stock_level, u.short_name
            FROM products p
            JOIN categories c ON c.id = p.category_id
            JOIN units u ON u.id = p.base_unit_id
            JOIN stock_balances sb ON sb.product_id = p.id
            WHERE p.status = 'active' AND sb.current_stock <= 0
            ORDER BY p.name ASC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['product_code'], $d['name'], $d['sku'], $d['category_name'],
                (float)$d['min_stock_level'], $d['short_name'], 'ZERO INVENTORY'
            ];
        }
        break;

    case 'damaged_stock':
        $reportTitle = 'Damaged & Defective Stock Quarantine Report';
        $columns = ['Product Code', 'Product Name', 'SKU', 'Category', 'Damaged Qty', 'Unit', 'Unit Cost (₹)', 'Damaged Loss Value (₹)'];
        $sql = "
            SELECT p.product_code, p.name, p.sku, c.name as category_name,
                   sb.damaged_stock, u.short_name, p.purchase_price,
                   (sb.damaged_stock * p.purchase_price) as loss_value
            FROM products p
            JOIN categories c ON c.id = p.category_id
            JOIN units u ON u.id = p.base_unit_id
            JOIN stock_balances sb ON sb.product_id = p.id
            WHERE sb.damaged_stock > 0
            ORDER BY sb.damaged_stock DESC
        ";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['product_code'], $d['name'], $d['sku'], $d['category_name'],
                (float)$d['damaged_stock'], $d['short_name'], (float)$d['purchase_price'], (float)$d['loss_value']
            ];
        }
        break;

    case 'returns':
        $reportTitle = 'Returns Register Report';
        $columns = ['Return #', 'Date', 'Type', 'Party', 'Product', 'Qty', 'Condition', 'Refund (₹)', 'Reason'];
        $sql = "
            SELECT r.return_no, r.return_date, r.return_type,
                   COALESCE(c.name, s.name, o.name, '-') as party_name,
                   p.name as product_name, ri.quantity, u.short_name,
                   ri.condition_type, r.total_refund, r.reason
            FROM returns r
            JOIN return_items ri ON ri.return_id = r.id
            JOIN products p ON p.id = ri.product_id
            JOIN units u ON u.id = ri.unit_id
            LEFT JOIN customers c ON c.id = r.customer_id
            LEFT JOIN suppliers s ON s.id = r.supplier_id
            LEFT JOIN offices o ON o.id = r.office_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND r.return_date >= '{$fromDate}'";
        if ($toDate) $sql .= " AND r.return_date <= '{$toDate}'";
        $sql .= " ORDER BY r.return_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                $d['return_no'], formatDate($d['return_date']), $d['return_type'],
                $d['party_name'], $d['product_name'], (float)$d['quantity'] . ' ' . $d['short_name'],
                strtoupper($d['condition_type']), (float)$d['total_refund'], $d['reason']
            ];
        }
        break;

    case 'stock_ledger':
        $reportTitle = 'Complete Auditable Stock Ledger';
        $columns = ['Date & Time', 'Type', 'Ref #', 'Product', 'SKU', 'Prev Stock', 'In', 'Out', 'New Stock', 'Unit', 'Engineer', 'User', 'Remarks'];
        $sql = "
            SELECT st.transaction_date, st.movement_type, st.reference_no,
                   p.name as product_name, p.sku, st.previous_stock,
                   st.qty_in, st.qty_out, st.new_stock, u.short_name,
                   e.name as engineer_name, usr.username, st.remarks
            FROM stock_transactions st
            JOIN products p ON p.id = st.product_id
            JOIN units u ON u.id = st.unit_id
            LEFT JOIN engineers e ON e.id = st.engineer_id
            JOIN users usr ON usr.id = st.user_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND DATE(st.transaction_date) >= '{$fromDate}'";
        if ($toDate) $sql .= " AND DATE(st.transaction_date) <= '{$toDate}'";
        if ($productId) $sql .= " AND st.product_id = {$productId}";
        if ($engineerId) $sql .= " AND st.engineer_id = {$engineerId}";
        $sql .= " ORDER BY st.transaction_date DESC, st.id DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $rows[] = [
                formatDateTime($d['transaction_date']), $d['movement_type'], $d['reference_no'] ?? '-',
                $d['product_name'], $d['sku'], (float)$d['previous_stock'],
                (float)$d['qty_in'], (float)$d['qty_out'], (float)$d['new_stock'],
                $d['short_name'], $d['engineer_name'] ?? '-', $d['username'], $d['remarks'] ?? '-'
            ];
        }
        break;

    case 'profitability':
        $reportTitle = 'Sales Profitability & Gross Margin Report';
        $columns = ['Invoice #', 'Date', 'Customer', 'Engineer', 'Sales Amount (₹)', 'Product Cost (₹)', 'Gross Profit (₹)', 'Gross Margin %'];
        $sql = "
            SELECT s.invoice_no, s.sale_date, COALESCE(c.name, 'Walk-in') as customer_name,
                   e.name as engineer_name, s.grand_total,
                   COALESCE(SUM(si.base_quantity * si.purchase_price), 0.00) as total_cost
            FROM sales s
            JOIN sale_items si ON si.sale_id = s.id
            LEFT JOIN customers c ON c.id = s.customer_id
            JOIN engineers e ON e.id = s.engineer_id
            WHERE 1=1
        ";
        if ($fromDate) $sql .= " AND s.sale_date >= '{$fromDate}'";
        if ($toDate) $sql .= " AND s.sale_date <= '{$toDate}'";
        if ($engineerId) $sql .= " AND s.engineer_id = {$engineerId}";
        $sql .= " GROUP BY s.id ORDER BY s.sale_date DESC";
        $data = $db->query($sql)->fetchAll();
        foreach ($data as $d) {
            $saleAmt = (float)$d['grand_total'];
            $costAmt = (float)$d['total_cost'];
            $profit = round($saleAmt - $costAmt, 2);
            $marginPct = ($saleAmt > 0) ? round(($profit / $saleAmt) * 100, 1) . '%' : '0%';
            $rows[] = [
                $d['invoice_no'], formatDate($d['sale_date']), $d['customer_name'],
                $d['engineer_name'], $saleAmt, $costAmt, $profit, $marginPct
            ];
        }
        break;

    default:
        setFlashMessage('danger', 'Unknown report type.');
        redirect(BASE_URL . 'modules/reports/index.php');
}

// ==========================================
// CSV Export Handler
// ==========================================
if ($exportCsv) {
    $filename = $reportType . '_report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');
    // Write UTF-8 BOM
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, [$reportTitle . ' — ' . APP_NAME . ' (' . date('d-m-Y H:i') . ')']);
    fputcsv($out, $columns);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$pageTitle = $reportTitle;

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3 no-print">
    <div>
        <h4 class="fw-bold mb-1"><?= e($reportTitle) ?></h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/reports/index.php">Reports</a></li>
                <li class="breadcrumb-item active"><?= e($reportType) ?></li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= $_SERVER['REQUEST_URI'] . (str_contains($_SERVER['REQUEST_URI'], '?') ? '&' : '?') ?>export=csv" class="btn btn-outline-success btn-sm">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export to CSV
        </a>
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Print Report
        </button>
        <a href="<?= BASE_URL ?>modules/reports/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Report Center
        </a>
    </div>
</div>

<!-- Date & Entity Filter Toolbar -->
<div class="erp-card mb-3 no-print">
    <div class="erp-card-body p-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <input type="hidden" name="type" value="<?= e($reportType) ?>">

            <div class="col-md-3">
                <select name="date_preset" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="today" <?= ($datePreset === 'today') ? 'selected' : '' ?>>Today</option>
                    <option value="yesterday" <?= ($datePreset === 'yesterday') ? 'selected' : '' ?>>Yesterday</option>
                    <option value="last_7_days" <?= ($datePreset === 'last_7_days') ? 'selected' : '' ?>>Last 7 Days</option>
                    <option value="this_month" <?= ($datePreset === 'this_month') ? 'selected' : '' ?>>This Month</option>
                    <option value="previous_month" <?= ($datePreset === 'previous_month') ? 'selected' : '' ?>>Previous Month</option>
                    <option value="this_year" <?= ($datePreset === 'this_year') ? 'selected' : '' ?>>This Year</option>
                    <option value="custom" <?= ($datePreset === 'custom') ? 'selected' : '' ?>>Custom Date Range</option>
                </select>
            </div>

            <div class="col-md-3">
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($fromDate) ?>" title="From Date">
            </div>
            <div class="col-md-3">
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($toDate) ?>" title="To Date">
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-secondary w-100">Apply Filter</button>
                <a href="<?= BASE_URL ?>modules/reports/view.php?type=<?= e($reportType) ?>" class="btn btn-sm btn-outline-danger" title="Reset"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Report Table Container -->
<div class="erp-card shadow-sm">
    <div class="erp-card-header d-flex justify-content-between align-items-center">
        <div>
            <h6 class="erp-card-title mb-0"><?= e($reportTitle) ?></h6>
            <span class="text-muted small">Generated on <?= date('d-m-Y h:i A') ?> (IST) | Range: <?= formatDate($fromDate) ?> to <?= formatDate($toDate) ?></span>
        </div>
        <span class="badge bg-light text-dark border"><?= count($rows) ?> records</span>
    </div>
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table mb-0">
                <thead>
                    <tr>
                        <?php foreach ($columns as $col): ?>
                            <th><?= e($col) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="<?= count($columns) ?>" class="text-center py-5 text-muted">No records found for the selected period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <?php foreach ($r as $val): ?>
                                    <td>
                                        <?php if (is_numeric($val) && !is_string($val) && !str_contains((string)$val, '-')): ?>
                                            <?= number_format((float)$val, 2) ?>
                                        <?php else: ?>
                                            <?= e((string)$val) ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
