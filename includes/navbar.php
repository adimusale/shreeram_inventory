<?php
/**
 * ShreeRamSoft Inventory ERP
 * Top Navbar Partial
 */

declare(strict_types=1);

$user = current_user();
$unreadNotifsCount = getUnreadNotificationsCount();
$recentNotifs = getRecentNotifications(5);

$roleBadgeClass = match($user['role'] ?? 'staff') {
    ROLE_ADMIN => 'bg-danger text-white',
    ROLE_ENGINEER => 'bg-primary text-white',
    default => 'bg-success text-white'
};
?>
<div id="erp-main-content">
    <header id="erp-navbar">
        <!-- Left: Toggle & Page Title -->
        <div class="d-flex align-items-center gap-3">
            <button type="button" id="sidebar-toggle-btn" class="btn-sidebar-toggle" title="Toggle Navigation">
                <i class="bi bi-list"></i>
            </button>
            <div class="d-none d-sm-block">
                <h5 class="mb-0 fw-bold text-dark"><?= e($pageTitle ?? 'Dashboard') ?></h5>
            </div>
        </div>

        <!-- Right: Actions, Live Clock, Notifications, Profile -->
        <div class="d-flex align-items-center gap-3">
            
            <!-- Quick Actions -->
            <div class="d-none d-md-flex align-items-center gap-2">
                <a href="<?= BASE_URL ?>modules/stock_out/create.php" class="btn btn-sm btn-outline-primary fw-medium">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Stock Out
                </a>
                <a href="<?= BASE_URL ?>modules/sales/create.php" class="btn btn-sm btn-primary fw-medium">
                    <i class="bi bi-plus-lg me-1"></i> New Sale
                </a>
            </div>

            <!-- Live Clock (Asia/Kolkata) -->
            <div class="d-none d-lg-flex align-items-center gap-1 text-muted px-2 py-1 bg-light rounded border border-light-subtle" style="font-size: 0.8rem;">
                <i class="bi bi-clock-history text-primary"></i>
                <span id="live-clock">Loading time...</span>
            </div>

            <!-- Notifications Dropdown -->
            <div class="dropdown">
                <button class="btn btn-light position-relative p-2 rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
                    <i class="bi bi-bell fs-6"></i>
                    <?php if ($unreadNotifsCount > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                            <?= $unreadNotifsCount > 9 ? '9+' : $unreadNotifsCount ?>
                        </span>
                    <?php endif; ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-0" style="width: 320px; border-radius: 12px; overflow: hidden;">
                    <li class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark fs-6">Notifications</span>
                        <?php if ($unreadNotifsCount > 0): ?>
                            <span class="badge bg-danger rounded-pill"><?= $unreadNotifsCount ?> new</span>
                        <?php endif; ?>
                    </li>
                    <div style="max-height: 280px; overflow-y: auto;">
                        <?php if (empty($recentNotifs)): ?>
                            <li class="p-4 text-center text-muted small">
                                <i class="bi bi-bell-slash d-block fs-3 mb-1"></i>
                                No notifications found
                            </li>
                        <?php else: ?>
                            <?php foreach ($recentNotifs as $notif): ?>
                                <li class="border-bottom">
                                    <a class="dropdown-item p-3 text-wrap <?= $notif['is_read'] ? 'text-muted' : 'bg-light-subtle' ?>" href="<?= !empty($notif['link']) ? BASE_URL . ltrim($notif['link'], '/') : '#' ?>">
                                        <div class="d-flex align-items-start gap-2">
                                            <i class="bi bi-info-circle-fill text-<?= e($notif['type']) ?> mt-1"></i>
                                            <div>
                                                <div class="fw-semibold small text-dark"><?= e($notif['title']) ?></div>
                                                <div class="text-secondary small"><?= e($notif['message']) ?></div>
                                                <div class="text-muted" style="font-size: 0.7rem;"><?= formatDateTime($notif['created_at']) ?></div>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </ul>
            </div>

            <!-- User Profile Dropdown -->
            <div class="dropdown">
                <button class="btn btn-light d-flex align-items-center gap-2 p-1 pe-2 rounded-pill border" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="rounded-circle bg-navy d-flex align-items-center justify-content-center text-white fw-bold" style="width: 32px; height: 32px; background-color: var(--erp-navy); font-size: 0.85rem;">
                        <?= strtoupper(substr($user['full_name'] ?? 'U', 0, 1)) ?>
                    </div>
                    <span class="d-none d-md-inline fw-semibold small text-dark"><?= e($user['full_name'] ?? 'User') ?></span>
                    <i class="bi bi-chevron-down text-muted" style="font-size: 0.75rem;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2 p-2" style="border-radius: 12px; min-width: 220px;">
                    <li class="px-3 py-2 border-bottom mb-2">
                        <div class="fw-bold text-dark"><?= e($user['full_name'] ?? '') ?></div>
                        <div class="text-muted small">@<?= e($user['username'] ?? '') ?></div>
                        <span class="badge <?= $roleBadgeClass ?> mt-1 badge-role"><?= strtoupper(e($user['role'] ?? 'staff')) ?></span>
                    </li>
                    <?php if (is_admin()): ?>
                        <li><a class="dropdown-item rounded py-2 small" href="<?= BASE_URL ?>modules/settings/index.php"><i class="bi bi-gear me-2"></i> Settings</a></li>
                        <li><a class="dropdown-item rounded py-2 small" href="<?= BASE_URL ?>modules/settings/audit_logs.php"><i class="bi bi-shield-check me-2"></i> Audit Logs</a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item rounded py-2 small text-danger" href="<?= BASE_URL ?>logout.php">
                            <i class="bi bi-box-arrow-right me-2"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>

        </div>
    </header>

    <!-- Main View Body Container -->
    <main class="p-3 p-md-4 flex-grow-1">
        <?= renderFlashMessages() ?>
