<?php
/**
 * ShreeRamSoft Inventory ERP
 * Global Utility & Business Helper Functions
 */

declare(strict_types=1);

/**
 * Clean output escaping for XSS protection
 */
function e(?string $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency with Indian Rupee symbol
 */
function formatCurrency(float|int|string|null $amount): string {
    $num = (float)($amount ?? 0);
    // Format to 2 decimal places
    return '₹' . number_format($num, 2, '.', ',');
}

/**
 * Format date to standard Indian format DD-MM-YYYY
 */
function formatDate(?string $dateStr): string {
    if (empty($dateStr) || $dateStr === '0000-00-00' || $dateStr === '0000-00-00 00:00:00') {
        return '-';
    }
    try {
        $date = new DateTime($dateStr, new DateTimeZone('Asia/Kolkata'));
        return $date->format('d-m-Y');
    } catch (Exception) {
        return (string)$dateStr;
    }
}

/**
 * Format datetime to DD-MM-YYYY hh:mm A (12-hour with AM/PM)
 */
function formatDateTime(?string $dateTimeStr): string {
    if (empty($dateTimeStr) || $dateTimeStr === '0000-00-00 00:00:00') {
        return '-';
    }
    try {
        $dt = new DateTime($dateTimeStr, new DateTimeZone('Asia/Kolkata'));
        return $dt->format('d-m-Y h:i A');
    } catch (Exception) {
        return (string)$dateTimeStr;
    }
}

/**
 * Sanitize input string
 */
function sanitizeInput(?string $data): string {
    return trim((string)($data ?? ''));
}

/**
 * Safe redirect
 */
function redirect(string $url): void {
    if (!headers_sent()) {
        header("Location: " . $url);
        exit;
    }
    echo '<script>window.location.href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '";</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"></noscript>';
    exit;
}

/**
 * Set flash alert message
 */
function setFlashMessage(string $type, string $message): void {
    if (!isset($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][] = [
        'type'    => in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info',
        'message' => $message
    ];
}

/**
 * Retrieve and clear flash alert messages
 */
function getFlashMessages(): array {
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Render flash messages as Bootstrap alerts
 */
function renderFlashMessages(): string {
    $messages = getFlashMessages();
    if (empty($messages)) {
        return '';
    }

    $html = '<div class="flash-messages-container mb-3">';
    foreach ($messages as $msg) {
        $icon = match($msg['type']) {
            'success' => 'bi-check-circle-fill',
            'danger'  => 'bi-exclamation-triangle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default   => 'bi-info-circle-fill'
        };
        $html .= sprintf(
            '<div class="alert alert-%s alert-dismissible fade show shadow-sm d-flex align-items-center" role="alert">
                <i class="bi %s me-2 fs-5"></i>
                <div class="flex-grow-1">%s</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>',
            e($msg['type']),
            $icon,
            e($msg['message'])
        );
    }
    $html .= '</div>';
    return $html;
}

/**
 * Fetch a setting from database with caching
 */
function getSetting(string $key, string $default = ''): string {
    static $settingsCache = [];
    if (isset($settingsCache[$key])) {
        return $settingsCache[$key];
    }

    try {
        $stmt = getDB()->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $val = $row ? (string)$row['setting_value'] : $default;
        $settingsCache[$key] = $val;
        return $val;
    } catch (Exception) {
        return $default;
    }
}

/**
 * Update or insert a setting in database
 */
function updateSetting(string $key, string $value): bool {
    try {
        $stmt = getDB()->prepare("
            INSERT INTO settings (setting_key, setting_value) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        return $stmt->execute([$key, $value]);
    } catch (Exception $e) {
        error_log("Update setting error: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate sequential unique codes (e.g. PRD-0001, INV-2026-0001, SO-0001)
 */
function generateCode(string $prefix, string $table, string $column, int $padLength = 4): string {
    $db = getDB();
    $sql = "SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY id DESC LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->execute([$prefix . '%']);
    $lastCode = $stmt->fetchColumn();

    if ($lastCode) {
        $numPart = substr($lastCode, strlen($prefix));
        $nextNum = ((int)$numPart) + 1;
    } else {
        $nextNum = 1;
    }

    return $prefix . str_pad((string)$nextNum, $padLength, '0', STR_PAD_LEFT);
}

/**
 * Record an audit log entry
 */
function logAudit(string $action, string $module, ?int $recordId = null, ?string $details = null): void {
    try {
        $userId = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 250);

        $stmt = getDB()->prepare("
            INSERT INTO audit_logs (user_id, action, module, record_id, details, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $action, $module, $recordId, $details, $ip, $agent]);
    } catch (Exception $e) {
        error_log("Audit Log Error: " . $e->getMessage());
    }
}

/**
 * Create a system notification
 */
function createNotification(string $title, string $message, string $type = 'info', ?string $link = null): void {
    try {
        $stmt = getDB()->prepare("
            INSERT INTO notifications (title, message, type, link)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$title, $message, $type, $link]);
    } catch (Exception $e) {
        error_log("Notification Error: " . $e->getMessage());
    }
}

/**
 * Count unread notifications
 */
function getUnreadNotificationsCount(): int {
    try {
        $stmt = getDB()->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0");
        return (int)$stmt->fetchColumn();
    } catch (Exception) {
        return 0;
    }
}

/**
 * Get recent notifications
 */
function getRecentNotifications(int $limit = 5): array {
    try {
        $stmt = getDB()->prepare("SELECT * FROM notifications ORDER BY created_at DESC LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Exception) {
        return [];
    }
}

/**
 * Return JSON response and exit
 */
function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
