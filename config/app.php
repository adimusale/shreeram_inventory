<?php
/**
 * ShreeRamSoft Inventory ERP
 * Main Application Bootstrap
 */

declare(strict_types=1);

// Set Indian Timezone explicitly
date_default_timezone_set('Asia/Kolkata');

// Load configurations
require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/database.php';

// Configure session parameters securely
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => BASE_URL,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Load Core Libraries & Helpers
require_once ROOT_PATH . 'includes/csrf.php';
require_once ROOT_PATH . 'includes/functions.php';
require_once ROOT_PATH . 'includes/StockEngine.php';
require_once ROOT_PATH . 'includes/auth_check.php';
