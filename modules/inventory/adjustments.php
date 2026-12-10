<?php
/**
 * ShreeRamSoft Inventory ERP
 * Stock Adjustments & Physical Count Reconciliation
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$pageTitle = 'Stock Adjustments';
$db = getDB();
$stockEngine = new StockEngine($db);
$currentUser = current_user();

$products = $db->query("
    SELECT p.id, p.name, p.sku, p.purchase_price, p.base_unit_id, u.short_name as unit_short, COALESCE(sb.current_stock, 0.00) as current_stock
    FROM products p
    JOIN units u ON u.id = p.base_unit_id
    LEFT JOIN stock_balances sb ON sb.product_id = p.id
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();

$preselectProductId = !empty($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
$nextAdjNo = generateCode('ADJ-', 'stock_adjustments', 'adjustment_no');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $adjNo = sanitizeInput($_POST['adjustment_no'] ?? $nextAdjNo);
    $adjDate = sanitizeInput($_POST['adjustment_date'] ?? date('Y-m-d H:i:s'));
    $productId = (int)($_POST['product_id'] ?? 0);
    $adjType = sanitizeInput($_POST['adjustment_type'] ?? 'PHYSICAL_COUNT');
    $action = sanitizeInput($_POST['action'] ?? 'ADD');
    $qty = (float)($_POST['adjusted_quantity'] ?? 0.0);
    $reason = sanitizeInput($_POST['reason'] ?? '');

    if ($productId <= 0) {
        $errors[] = 'Please select a valid product.';
    }
    if ($qty <= 0) {
        $errors[] = 'Adjustment quantity must be greater than zero.';
    }
    if (empty($reason)) {
        $errors[] = 'A clear, auditable reason is strictly required for any inventory adjustment.';
    }

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            // Check for duplicate adjustment number
            $stmtChk = $db->prepare("SELECT id FROM stock_adjustments WHERE adjustment_no = ?");
            $stmtChk->execute([$adjNo]);
            if ($stmtChk->fetch()) {
                $adjNo = generateCode('ADJ-', 'stock_adjustments', 'adjustment_no');
            }

            // Get current stock
            $bal = $stockEngine->lockStockBalance($productId);
            $prevStock = $bal['current_stock'];

            $stmtProd = $db->prepare("SELECT base_unit_id, purchase_price, name, sku FROM products WHERE id = ?");
            $stmtProd->execute([$productId]);
            $prod = $stmtProd->fetch();
            $baseUnitId = (int)$prod['base_unit_id'];
            $costPrice = (float)$prod['purchase_price'];

            if ($action === 'ADD') {
                $newStock = round($prevStock + $qty, 2);
                $res = $stockEngine->recordStockIn([
                    'product_id'       => $productId,
                    'unit_id'          => $baseUnitId,
                    'quantity'         => $qty,
                    'movement_type'    => MOVE_ADJUSTMENT_ADD,
                    'reference_type'   => 'stock_adjustments',
                    'reference_id'     => null, // Will update below
                    'reference_no'     => $adjNo,
                    'unit_price'       => $costPrice,
                    'total_amount'     => round($qty * $costPrice, 2),
                    'engineer_id'      => null,
                    'user_id'          => $currentUser['id'],
                    'remarks'          => "[ADJUSTMENT +] {$adjType}: {$reason}",
                    'transaction_date' => $adjDate
                ]);
            } else {
                // Negative adjustment
                if ($qty > $prevStock) {
                    throw new UnderflowException("Cannot subtract {$qty} units. Current stock is only {$prevStock}. Negative stock is prevented.");
                }
                $newStock = round($prevStock - $qty, 2);
                $res = $stockEngine->recordStockOut([
                    'product_id'       => $productId,
                    'unit_id'          => $baseUnitId,
                    'quantity'         => $qty,
                    'movement_type'    => MOVE_ADJUSTMENT_SUB,
                    'reference_type'   => 'stock_adjustments',
                    'reference_id'     => null,
                    'reference_no'     => $adjNo,
                    'unit_price'       => $costPrice,
                    'total_amount'     => round($qty * $costPrice, 2),
                    'engineer_id'      => null,
                    'user_id'          => $currentUser['id'],
                    'remarks'          => "[ADJUSTMENT -] {$adjType}: {$reason}",
                    'transaction_date' => $adjDate
                ]);
            }

            // Record into stock_adjustments table
            $stmtAdj = $db->prepare("
                INSERT INTO stock_adjustments (
                    adjustment_no, adjustment_date, product_id, adjustment_type, 
                    action, previous_qty, adjusted_qty, new_qty, reason, approved_by_user_id
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtAdj->execute([
                $adjNo, $adjDate, $productId, $adjType,
                $action, $prevStock, $qty, $newStock, $reason, $currentUser['id']
            ]);
            $adjId = (int)$db->lastInsertId();

            // Link reference_id in ledger
            $db->prepare("UPDATE stock_transactions SET reference_id = ? WHERE id = ?")->execute([$adjId, $res['ledger_id']]);

            $db->commit();
            logAudit('STOCK_ADJUSTMENT', 'stock_adjustments', $adjId, "Approved {$action} adjustment {$adjNo} on {$prod['name']} ({$qty} units)");
            setFlashMessage('success', "Stock Adjustment {$adjNo} approved and committed. New balance: {$newStock}.");
            redirect(BASE_URL . 'modules/inventory/adjustments.php');
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Adjustment failed: " . $e->getMessage();
        }
    }
}

// Fetch recent adjustments history
$recentAdjustments = $db->query("
    SELECT 
        sa.*, 
        p.name as product_name, 
        p.sku, 
        u.short_name as unit_short,
        usr.username as approved_by_username
    FROM stock_adjustments sa
    JOIN products p ON p.id = sa.product_id
    JOIN units u ON u.id = p.base_unit_id
    JOIN users usr ON usr.id = sa.approved_by_user_id
    ORDER BY sa.id DESC
    LIMIT 15
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock Adjustments &amp; Physical Count Corrections</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>modules/inventory/index.php">Inventory</a></li>
                <li class="breadcrumb-item active">Adjustments</li>
            </ol>
        </nav>
    </div>
    <a href="<?= BASE_URL ?>modules/inventory/reconcile.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-shield-check me-1"></i> Stock Ledger Reconciliation Tool
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Adjustment Error:</div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Adjustment Form -->
    <div class="col-lg-5">
        <div class="erp-card">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-sliders text-primary me-2"></i>New Stock Adjustment</h6>
                <span class="badge bg-light text-dark border font-monospace"><?= e($nextAdjNo) ?></span>
            </div>
            <div class="erp-card-body">
                <form method="POST" action="" class="no-double-submit">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Adjustment Reference #</label>
                        <input type="text" name="adjustment_no" class="form-control font-monospace bg-light" value="<?= e($nextAdjNo) ?>" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Date &amp; Time</label>
                        <input type="datetime-local" name="adjustment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product <span class="text-danger">*</span></label>
                        <select name="product_id" id="adjProduct" class="form-select" required onchange="onAdjProductChange()">
                            <option value="">Select Product...</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= $p['id'] ?>" data-stock="<?= (float)$p['current_stock'] ?>" data-unit="<?= e($p['unit_short']) ?>" <?= ($preselectProductId === (int)$p['id']) ? 'selected' : '' ?>>
                                    <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — Current: <?= (float)$p['current_stock'] ?> <?= e($p['unit_short']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3 p-2 bg-light rounded border text-muted small" id="currentStockNote">
                        Current Recorded Stock: <strong class="text-dark" id="dispCurrentStock">-</strong>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Adjustment Type</label>
                            <select name="adjustment_type" class="form-select">
                                <option value="PHYSICAL_COUNT">Physical Count Audit</option>
                                <option value="OPENING_STOCK">Opening Stock Setup</option>
                                <option value="DAMAGED_CORRECTION">Damaged Stock Write-off</option>
                                <option value="MISSING_STOCK">Missing / Unaccounted</option>
                                <option value="OTHER_APPROVED">Other Admin Approved</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Action <span class="text-danger">*</span></label>
                            <select name="action" id="adjAction" class="form-select fw-bold" required onchange="calculateAdjNew()">
                                <option value="ADD" class="text-success">+ ADD Stock (Found / Correction)</option>
                                <option value="SUBTRACT" class="text-danger">- SUBTRACT Stock (Damaged / Missing)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Quantity to Adjust <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="adjusted_quantity" id="adjQty" class="form-control fw-bold" placeholder="0.00" required oninput="calculateAdjNew()">
                    </div>

                    <div class="mb-3 p-2 bg-primary-subtle rounded border border-primary-subtle small">
                        Projected New Balance: <strong class="text-primary fs-6" id="dispNewBalance">-</strong>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason for Adjustment <span class="text-danger">*</span></label>
                        <textarea name="reason" class="form-control" rows="2" placeholder="e.g. Physical inventory count verified 2 extra units in shelf A4..." required></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-shield-check me-1"></i> Authorize &amp; Commit Adjustment
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Recent Adjustments Ledger -->
    <div class="col-lg-7">
        <div class="erp-card">
            <div class="erp-card-header">
                <h6 class="erp-card-title"><i class="bi bi-clock-history text-secondary me-2"></i>Recent Stock Adjustments Ledger</h6>
                <span class="badge bg-light text-muted border"><?= count($recentAdjustments) ?> records</span>
            </div>
            <div class="erp-card-body p-0">
                <div class="table-responsive" style="max-height: 520px; overflow-y: auto;">
                    <table class="table erp-table">
                        <thead>
                            <tr>
                                <th>Date &amp; No</th>
                                <th>Product Details</th>
                                <th>Type</th>
                                <th class="text-end">Previous</th>
                                <th class="text-center">Adjustment</th>
                                <th class="text-end">New Stock</th>
                                <th>Reason &amp; Approver</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentAdjustments)): ?>
                                <tr><td colspan="7" class="text-center py-5 text-muted">No stock adjustments recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentAdjustments as $adj): ?>
                                    <tr>
                                        <td>
                                            <div class="font-monospace fw-semibold"><?= e($adj['adjustment_no']) ?></div>
                                            <span class="small text-muted"><?= formatDateTime($adj['adjustment_date']) ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= e($adj['product_name']) ?></div>
                                            <span class="text-muted small"><?= e($adj['sku']) ?></span>
                                        </td>
                                        <td class="small">
                                            <span class="badge bg-light text-dark border">
                                                <?= e(str_replace('_', ' ', $adj['adjustment_type'])) ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-muted small"><?= (float)$adj['previous_qty'] ?></td>
                                        <td class="text-center">
                                            <?php if ($adj['action'] === 'ADD'): ?>
                                                <span class="badge bg-success text-white fw-bold">+<?= (float)$adj['adjusted_qty'] ?> <?= e($adj['unit_short']) ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-danger text-white fw-bold">-<?= (float)$adj['adjusted_qty'] ?> <?= e($adj['unit_short']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark"><?= (float)$adj['new_qty'] ?></td>
                                        <td class="small">
                                            <div class="text-secondary"><?= e($adj['reason']) ?></div>
                                            <span class="text-muted" style="font-size: 0.75rem;">Approved by: @<?= e($adj['approved_by_username']) ?></span>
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

<script>
let currentStockVal = 0;
let currentUnitStr = '';

function onAdjProductChange() {
    const sel = document.getElementById('adjProduct');
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.value) {
        currentStockVal = parseFloat(opt.getAttribute('data-stock')) || 0;
        currentUnitStr = opt.getAttribute('data-unit') || '';
        document.getElementById('dispCurrentStock').textContent = currentStockVal + ' ' + currentUnitStr;
    } else {
        currentStockVal = 0;
        document.getElementById('dispCurrentStock').textContent = '-';
    }
    calculateAdjNew();
}

function calculateAdjNew() {
    const action = document.getElementById('adjAction').value;
    const qty = parseFloat(document.getElementById('adjQty').value) || 0;
    let newBal = currentStockVal;

    if (action === 'ADD') {
        newBal = currentStockVal + qty;
    } else {
        newBal = currentStockVal - qty;
    }

    const disp = document.getElementById('dispNewBalance');
    disp.textContent = newBal.toFixed(2) + ' ' + currentUnitStr;
    if (newBal < 0) {
        disp.className = 'text-danger fs-6';
        disp.textContent += ' (ERROR: Negative stock forbidden!)';
    } else {
        disp.className = 'text-primary fs-6';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    onAdjProductChange();
});
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
