<?php
/**
 * ShreeRamSoft Inventory ERP
 * System Settings & Database Backup
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$pageTitle = 'System Settings & Maintenance';
$db = getDB();

// Handle Single-Click Database Backup Export
if (isset($_GET['action']) && $_GET['action'] === 'backup_sql') {
    $tables = [];
    $stmtT = $db->query("SHOW TABLES");
    while ($row = $stmtT->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    $backupSql = "-- ShreeRamSoft Inventory ERP Database Backup\n";
    $backupSql .= "-- Generated on: " . date('Y-m-d H:i:s') . " (IST)\n";
    $backupSql .= "-- Database: shreeram_inventory\n\n";
    $backupSql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $table) {
        $stmtCreate = $db->query("SHOW CREATE TABLE `{$table}`");
        $createRow = $stmtCreate->fetch(PDO::FETCH_NUM);
        $backupSql .= "DROP TABLE IF EXISTS `{$table}`;\n";
        $backupSql .= $createRow[1] . ";\n\n";

        // Table Data
        $stmtData = $db->query("SELECT * FROM `{$table}`");
        $numRows = $stmtData->rowCount();
        if ($numRows > 0) {
            while ($row = $stmtData->fetch(PDO::FETCH_ASSOC)) {
                $keys = array_keys($row);
                $escapedKeys = array_map(fn($k) => "`{$k}`", $keys);
                $escapedValues = array_map(function($v) use ($db) {
                    if ($v === null) return 'NULL';
                    return $db->quote((string)$v);
                }, array_values($row));
                $backupSql .= "INSERT INTO `{$table}` (" . implode(', ', $escapedKeys) . ") VALUES (" . implode(', ', $escapedValues) . ");\n";
            }
            $backupSql .= "\n";
        }
    }
    $backupSql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    logAudit('DATABASE_BACKUP', 'settings', null, "Admin exported complete database SQL backup.");

    $filename = 'shreeram_inventory_backup_' . date('Y-m-d_His') . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    echo $backupSql;
    exit;
}

// Handle Settings Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $settingsToUpdate = [
        'company_name'        => sanitizeInput($_POST['company_name'] ?? ''),
        'company_tagline'     => sanitizeInput($_POST['company_tagline'] ?? ''),
        'company_phone'       => sanitizeInput($_POST['company_phone'] ?? ''),
        'company_email'       => sanitizeInput($_POST['company_email'] ?? ''),
        'company_address'     => sanitizeInput($_POST['company_address'] ?? ''),
        'company_gst'         => strtoupper(sanitizeInput($_POST['company_gst'] ?? '')),
        'currency_symbol'     => sanitizeInput($_POST['currency_symbol'] ?? '₹'),
        'low_stock_threshold' => (string)((int)($_POST['low_stock_threshold'] ?? 5)),
        'invoice_prefix'      => sanitizeInput($_POST['invoice_prefix'] ?? 'INV-'),
        'purchase_prefix'     => sanitizeInput($_POST['purchase_prefix'] ?? 'PUR-'),
        'stockout_prefix'     => sanitizeInput($_POST['stockout_prefix'] ?? 'SO-'),
        'return_prefix'       => sanitizeInput($_POST['return_prefix'] ?? 'RET-')
    ];

    foreach ($settingsToUpdate as $key => $val) {
        updateSetting($key, $val);
    }

    logAudit('UPDATE_SETTINGS', 'settings', null, "Admin updated company and ERP configurations.");
    setFlashMessage('success', 'System configurations updated successfully.');
    redirect(BASE_URL . 'modules/settings/index.php');
}

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">System Configuration &amp; Maintenance</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active">Settings</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>modules/settings/index.php?action=backup_sql" class="btn btn-success btn-sm fw-semibold">
            <i class="bi bi-download me-1"></i> Download Database Backup (.SQL)
        </a>
    </div>
</div>

<form method="POST" action="" class="no-double-submit">
    <?= csrf_field() ?>

    <div class="row g-4 mb-4">
        <!-- Company Profile -->
        <div class="col-lg-6">
            <div class="erp-card h-100">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-building text-primary me-2"></i>Shop / Company Identity</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Business Name</label>
                            <input type="text" name="company_name" class="form-control" value="<?= e(getSetting('company_name', 'ShreeRamSoft Inventory ERP')) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Tagline / Services Description</label>
                            <input type="text" name="company_tagline" class="form-control" value="<?= e(getSetting('company_tagline', 'Computer, Laptop Sales, Accessories & Repair')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Phone</label>
                            <input type="text" name="company_phone" class="form-control" value="<?= e(getSetting('company_phone', '+91 98765 43210')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Email</label>
                            <input type="email" name="company_email" class="form-control" value="<?= e(getSetting('company_email', 'contact@shreeramsoft.com')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">GSTIN / Tax ID</label>
                            <input type="text" name="company_gst" class="form-control font-monospace text-uppercase" value="<?= e(getSetting('company_gst', '27AABCS1429B1Z8')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Currency Symbol</label>
                            <input type="text" name="currency_symbol" class="form-control font-monospace" value="<?= e(getSetting('currency_symbol', '₹')) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Physical Shop Address</label>
                            <textarea name="company_address" class="form-control" rows="3"><?= e(getSetting('company_address', 'Shop No. 12, Tech Commercial Hub, Main Road, City - 400001')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Inventory Policy & Document Prefixes -->
        <div class="col-lg-6">
            <div class="erp-card mb-4">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-sliders text-secondary me-2"></i>Inventory &amp; Alert Policy</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Default Low Stock Alert Threshold</label>
                            <input type="number" step="1" min="1" name="low_stock_threshold" class="form-control" value="<?= e(getSetting('low_stock_threshold', '5')) ?>" required>
                            <span class="text-muted" style="font-size: 0.75rem;">Units remaining before dashboard warning triggers.</span>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Timezone</label>
                            <input type="text" class="form-control bg-light" value="Asia/Kolkata (IST +05:30)" readonly>
                        </div>
                    </div>
                </div>
            </div>

            <div class="erp-card mb-4">
                <div class="erp-card-header">
                    <h6 class="erp-card-title"><i class="bi bi-hash text-secondary me-2"></i>Document Numbering Prefixes</h6>
                </div>
                <div class="erp-card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Sales Invoice Prefix</label>
                            <input type="text" name="invoice_prefix" class="form-control font-monospace" value="<?= e(getSetting('invoice_prefix', 'INV-')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Purchase Order Prefix</label>
                            <input type="text" name="purchase_prefix" class="form-control font-monospace" value="<?= e(getSetting('purchase_prefix', 'PUR-')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Stock Out Voucher Prefix</label>
                            <input type="text" name="stockout_prefix" class="form-control font-monospace" value="<?= e(getSetting('stockout_prefix', 'SO-')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Return Voucher Prefix</label>
                            <input type="text" name="return_prefix" class="form-control font-monospace" value="<?= e(getSetting('return_prefix', 'RET-')) ?>" required>
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-3 fw-bold">
                <i class="bi bi-save me-1"></i> Save Configuration
            </button>
        </div>
    </div>
</form>

<!-- Database Maintenance & Restore Instructions -->
<div class="erp-card border-success">
    <div class="erp-card-header bg-success-subtle">
        <h6 class="erp-card-title text-success"><i class="bi bi-database-check me-2"></i>Database Maintenance &amp; Restore Guide</h6>
    </div>
    <div class="erp-card-body">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h6 class="fw-bold mb-1">Automated One-Click SQL Backup</h6>
                <p class="text-muted small mb-0">
                    Click the download button above to download an instantaneous, self-contained <code>.sql</code> script containing complete table schemas and row records with <code>DROP TABLE IF EXISTS</code> protection.
                </p>
                <div class="mt-2 text-muted small">
                    <strong>To Restore Database via phpMyAdmin:</strong>
                    <ol class="mb-0 ps-3">
                        <li>Open <a href="http://localhost/phpmyadmin/" target="_blank">phpMyAdmin</a> in your browser.</li>
                        <li>Select the <code>shreeram_inventory</code> database.</li>
                        <li>Click the <strong>Import</strong> tab at the top.</li>
                        <li>Choose your downloaded <code>.sql</code> backup file and click <strong>Go</strong>.</li>
                    </ol>
                </div>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="<?= BASE_URL ?>modules/settings/index.php?action=backup_sql" class="btn btn-success px-4 py-2 fw-semibold">
                    <i class="bi bi-download me-1"></i> Export Backup Now
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
