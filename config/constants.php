<?php
/**
 * ShreeRamSoft Inventory ERP
 * Application Constants
 */

declare(strict_types=1);

// Application Identity
define('APP_NAME', 'ShreeRamSoft Inventory ERP');
define('APP_VERSION', '1.0.0');
define('APP_TAGLINE', 'Computer & Laptop Sales, Accessories and Repair Management');

// Base URLs and Paths
define('BASE_URL', '/shreeram_inventory/');
define('ROOT_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('UPLOAD_DIR', ROOT_PATH . 'uploads' . DIRECTORY_SEPARATOR);
define('UPLOAD_URL', BASE_URL . 'uploads/');

// User Roles
define('ROLE_ADMIN', 'admin');
define('ROLE_ENGINEER', 'engineer');
define('ROLE_STAFF', 'staff');

// Stock Movement Types
define('MOVE_OPENING', 'OPENING');
define('MOVE_PURCHASE', 'PURCHASE');
define('MOVE_SALE', 'SALE');
define('MOVE_OFFICE_ISSUE', 'OFFICE_ISSUE');
define('MOVE_REPAIR_USAGE', 'REPAIR_USAGE');
define('MOVE_SHOP_USAGE', 'SHOP_USAGE');
define('MOVE_DAMAGED', 'DAMAGED');
define('MOVE_LOST', 'LOST');
define('MOVE_OTHER_ISSUE', 'OTHER_ISSUE');
define('MOVE_CUSTOMER_RETURN', 'CUSTOMER_RETURN');
define('MOVE_SUPPLIER_RETURN', 'SUPPLIER_RETURN');
define('MOVE_OFFICE_RETURN', 'OFFICE_RETURN');
define('MOVE_ADJUSTMENT_ADD', 'ADJUSTMENT_ADD');
define('MOVE_ADJUSTMENT_SUB', 'ADJUSTMENT_SUB');

// Stock Out Types (Human readable matching prompt requirements)
define('STOCK_OUT_TYPES', [
    'Direct Customer Sale',
    'Office / Client Issue',
    'Repair / Service Usage',
    'Internal Shop Usage',
    'Damaged Product',
    'Lost Product',
    'Other Authorized Issue'
]);

// Return Types
define('RETURN_TYPES', [
    'CUSTOMER_SALE_RETURN' => 'Customer Sales Return',
    'SUPPLIER_PURCHASE_RETURN' => 'Supplier Purchase Return',
    'OFFICE_RETURN' => 'Office / Client Return'
]);

// Adjustment Types
define('ADJUSTMENT_TYPES', [
    'OPENING_STOCK' => 'Opening Stock Setup',
    'PHYSICAL_COUNT' => 'Physical Count Audit Correction',
    'DAMAGED_CORRECTION' => 'Damaged Stock Correction',
    'MISSING_STOCK' => 'Missing / Unaccounted Stock',
    'OTHER_APPROVED' => 'Other Admin Approved Correction'
]);

// Session configuration
define('SESSION_LIFETIME', 28800); // 8 hours in seconds
