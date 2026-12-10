<?php
/**
 * ShreeRamSoft Inventory ERP
 * Sidebar Partial with 18 Essential Modules
 */

declare(strict_types=1);

$user = current_user();
$role = $user['role'] ?? 'staff';
$currentScript = $_SERVER['PHP_SELF'] ?? '';
$isAdmin = ($role === ROLE_ADMIN);
$isEngineer = ($role === ROLE_ENGINEER);

// Helper to test if a menu item is active
function isNavActive(string $path, string $currentScript): string {
    return (str_contains($currentScript, $path)) ? 'active' : '';
}
?>
<aside id="erp-sidebar">
    <!-- Sidebar Header & Branding -->
    <div class="sidebar-header">
        <a href="<?= BASE_URL ?>dashboard.php" class="text-decoration-none d-flex align-items-center gap-2">
            <i class="bi bi-cpu-fill sidebar-brand-icon"></i>
            <div>
                <span class="sidebar-brand-title d-block">ShreeRamSoft</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle sidebar-header-badge" style="font-size: 0.65rem;">
                    INVENTORY ERP
                </span>
            </div>
        </a>
    </div>

    <!-- Navigation Menu Items -->
    <div class="sidebar-menu-wrapper">
        <ul class="nav flex-column sidebar-menu">
            
            <li class="sidebar-heading">Core</li>
            
            <!-- 1. Dashboard -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>dashboard.php" class="nav-link <?= isNavActive('dashboard.php', $currentScript) ?>">
                    <i class="bi bi-speedometer2"></i>
                    <span class="sidebar-text">Dashboard</span>
                </a>
            </li>

            <li class="sidebar-heading">Inventory & Operations</li>

            <!-- 2. Products Master -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/products/index.php" class="nav-link <?= isNavActive('/products/', $currentScript) ?>">
                    <i class="bi bi-box-seam"></i>
                    <span class="sidebar-text">Products</span>
                </a>
            </li>

            <!-- 3. Categories -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/categories/index.php" class="nav-link <?= isNavActive('/categories/', $currentScript) ?>">
                    <i class="bi bi-tags"></i>
                    <span class="sidebar-text">Categories</span>
                </a>
            </li>

            <!-- 4. Stock In (Purchases & Receipts) -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_in/index.php" class="nav-link <?= isNavActive('/stock_in/', $currentScript) ?>">
                    <i class="bi bi-arrow-down-left-square"></i>
                    <span class="sidebar-text">Stock In</span>
                </a>
            </li>

            <!-- 5. Stock Out (Sales & Issues) -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/stock_out/index.php" class="nav-link <?= isNavActive('/stock_out/', $currentScript) ?>">
                    <i class="bi bi-arrow-up-right-square"></i>
                    <span class="sidebar-text">Stock Out</span>
                </a>
            </li>

            <!-- 6. Current Inventory -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/index.php" class="nav-link <?= (isNavActive('/inventory/index.php', $currentScript) || ($currentScript === '/shreeram_inventory/modules/inventory/')) ? 'active' : '' ?>">
                    <i class="bi bi-boxes"></i>
                    <span class="sidebar-text">Current Inventory</span>
                </a>
            </li>

            <li class="sidebar-heading">Sales & Billing</li>

            <!-- 7. Sales Management -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/sales/index.php" class="nav-link <?= isNavActive('/sales/', $currentScript) ?>">
                    <i class="bi bi-receipt"></i>
                    <span class="sidebar-text">Sales Management</span>
                </a>
            </li>

            <!-- 8. Purchase Management -->
            <?php if (!$isEngineer): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/purchases/index.php" class="nav-link <?= isNavActive('/purchases/', $currentScript) ?>">
                    <i class="bi bi-cart-check"></i>
                    <span class="sidebar-text">Purchase Management</span>
                </a>
            </li>
            <?php endif; ?>

            <li class="sidebar-heading">Partners & Staff</li>

            <!-- 9. Engineers -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/engineers/index.php" class="nav-link <?= isNavActive('/engineers/', $currentScript) ?>">
                    <i class="bi bi-person-gear"></i>
                    <span class="sidebar-text">Engineers</span>
                </a>
            </li>

            <!-- 10. Suppliers -->
            <?php if (!$isEngineer): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/suppliers/index.php" class="nav-link <?= isNavActive('/suppliers/', $currentScript) ?>">
                    <i class="bi bi-truck"></i>
                    <span class="sidebar-text">Suppliers</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- 11. Customers -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/customers/index.php" class="nav-link <?= isNavActive('/customers/', $currentScript) ?>">
                    <i class="bi bi-people"></i>
                    <span class="sidebar-text">Customers</span>
                </a>
            </li>

            <!-- 12. Offices / Clients -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/offices/index.php" class="nav-link <?= isNavActive('/offices/', $currentScript) ?>">
                    <i class="bi bi-buildings"></i>
                    <span class="sidebar-text">Offices / Clients</span>
                </a>
            </li>

            <li class="sidebar-heading">Adjustments & Audits</li>

            <!-- 13. Returns -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/returns/index.php" class="nav-link <?= isNavActive('/returns/', $currentScript) ?>">
                    <i class="bi bi-arrow-return-left"></i>
                    <span class="sidebar-text">Returns</span>
                </a>
            </li>

            <!-- 14. Stock Adjustments -->
            <?php if ($isAdmin): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/inventory/adjustments.php" class="nav-link <?= isNavActive('adjustments.php', $currentScript) ?>">
                    <i class="bi bi-sliders"></i>
                    <span class="sidebar-text">Stock Adjustments</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- 15. Reports -->
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/reports/index.php" class="nav-link <?= isNavActive('/reports/', $currentScript) ?>">
                    <i class="bi bi-graph-up-arrow"></i>
                    <span class="sidebar-text">Reports</span>
                </a>
            </li>

            <!-- 16. Audit Logs -->
            <?php if ($isAdmin): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/settings/audit_logs.php" class="nav-link <?= isNavActive('audit_logs.php', $currentScript) ?>">
                    <i class="bi bi-shield-check"></i>
                    <span class="sidebar-text">Audit Logs</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- 17. User Management -->
            <?php if ($isAdmin): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/users/index.php" class="nav-link <?= isNavActive('/users/', $currentScript) ?>">
                    <i class="bi bi-person-badge"></i>
                    <span class="sidebar-text">User Management</span>
                </a>
            </li>
            <?php endif; ?>

            <!-- 18. Settings -->
            <?php if ($isAdmin): ?>
            <li class="nav-item">
                <a href="<?= BASE_URL ?>modules/settings/index.php" class="nav-link <?= isNavActive('/settings/', $currentScript) && !isNavActive('audit_logs.php', $currentScript) ? 'active' : '' ?>">
                    <i class="bi bi-gear"></i>
                    <span class="sidebar-text">Settings</span>
                </a>
            </li>
            <?php endif; ?>

        </ul>
    </div>
</aside>
