<?php
/**
 * ShreeRamSoft Inventory ERP
 * Role-Based Access Control (RBAC) & Authentication Gatekeeper
 */

declare(strict_types=1);

/**
 * Check if a user is currently logged in
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']) && !empty($_SESSION['username']);
}

/**
 * Get current authenticated user details
 */
function current_user(): ?array {
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'          => (int)$_SESSION['user_id'],
        'username'    => (string)$_SESSION['username'],
        'full_name'   => (string)($_SESSION['full_name'] ?? $_SESSION['username']),
        'role'        => (string)($_SESSION['role'] ?? 'staff'),
        'email'       => (string)($_SESSION['email'] ?? ''),
        'engineer_id' => !empty($_SESSION['engineer_id']) ? (int)$_SESSION['engineer_id'] : null,
        'engineer_name' => (string)($_SESSION['engineer_name'] ?? '')
    ];
}

/**
 * Check user role
 */
function has_role(string|array $roles): bool {
    if (!is_logged_in()) {
        return false;
    }
    $userRole = $_SESSION['role'] ?? '';
    if (is_array($roles)) {
        return in_array($userRole, $roles, true);
    }
    return $userRole === $roles;
}

function is_admin(): bool {
    return has_role(ROLE_ADMIN);
}

function is_engineer(): bool {
    return has_role(ROLE_ENGINEER);
}

function is_staff(): bool {
    return has_role(ROLE_STAFF);
}

/**
 * Enforce that the user is logged in; otherwise redirect to login page
 */
function require_login(): void {
    // Check session expiry
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
        session_unset();
        session_destroy();
        header("Location: " . BASE_URL . "login.php?expired=1");
        exit;
    }
    $_SESSION['last_activity'] = time();

    if (!is_logged_in()) {
        $returnUrl = urlencode($_SERVER['REQUEST_URI'] ?? BASE_URL);
        header("Location: " . BASE_URL . "login.php?return=" . $returnUrl);
        exit;
    }
}

/**
 * Enforce minimum role or specific roles
 */
function require_role(string|array $allowedRoles): void {
    require_login();

    if (!has_role($allowedRoles)) {
        http_response_code(403);
        $user = current_user();
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>403 Access Denied - <?= htmlspecialchars(APP_NAME) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
        </head>
        <body class="bg-light d-flex align-items-center min-vh-100">
            <div class="container text-center py-5">
                <div class="card shadow-sm border-0 p-5 mx-auto" style="max-width: 540px; border-radius: 16px;">
                    <div class="text-danger mb-3">
                        <i class="bi bi-shield-lock-fill" style="font-size: 4rem;"></i>
                    </div>
                    <h2 class="fw-bold text-dark">403 Access Denied</h2>
                    <p class="text-muted mt-2">
                        You are logged in as <strong><?= htmlspecialchars($user['full_name'] ?? 'User') ?></strong> (Role: <span class="badge bg-secondary"><?= strtoupper(htmlspecialchars($user['role'] ?? 'staff')) ?></span>).
                        <br>You do not have the required permissions to view this administrative page.
                    </p>
                    <div class="mt-4 d-flex justify-content-center gap-2">
                        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-primary px-4"><i class="bi bi-speedometer2 me-1"></i> Return to Dashboard</a>
                        <a href="<?= BASE_URL ?>logout.php" class="btn btn-outline-danger px-3"><i class="bi bi-box-arrow-right me-1"></i> Logout</a>
                    </div>
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
