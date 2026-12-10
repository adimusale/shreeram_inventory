<?php
/**
 * ShreeRamSoft Inventory ERP
 * Customer Master Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Customers';
$db = getDB();

// Handle Add / Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $name = sanitizeInput($_POST['name'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $address = sanitizeInput($_POST['address'] ?? '');
    $gst = strtoupper(sanitizeInput($_POST['gst_number'] ?? ''));
    $openingBal = (float)($_POST['opening_balance'] ?? 0.00);
    $custId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;

    if (empty($name) || empty($phone)) {
        setFlashMessage('danger', 'Customer name and phone number are required.');
    } else {
        try {
            if ($action === 'edit' && $custId) {
                $stmt = $db->prepare("UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, gst_number = ? WHERE id = ?");
                $stmt->execute([$name, $phone, $email, $address, $gst, $custId]);
                logAudit('UPDATE_CUSTOMER', 'customers', $custId, "Updated customer: {$name}");
                setFlashMessage('success', "Customer '{$name}' updated successfully.");
            } else {
                $custCode = generateCode('CUST-', 'customers', 'customer_code');
                $stmt = $db->prepare("
                    INSERT INTO customers (customer_code, name, phone, email, address, gst_number, opening_balance, current_balance)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$custCode, $name, $phone, $email, $address, $gst, $openingBal, $openingBal]);
                $newId = (int)$db->lastInsertId();
                logAudit('CREATE_CUSTOMER', 'customers', $newId, "Created customer: {$name} ({$custCode})");
                setFlashMessage('success', "Customer '{$name}' registered with code {$custCode}.");
            }
        } catch (Exception $e) {
            setFlashMessage('danger', "Database error: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/customers/index.php');
}

// Fetch all customers with invoice stats
$customers = $db->query("
    SELECT 
        c.*,
        COUNT(DISTINCT s.id) as total_invoices,
        COALESCE(SUM(s.grand_total), 0) as total_purchased,
        COALESCE(SUM(s.balance_due), 0) as outstanding_balance
    FROM customers c
    LEFT JOIN sales s ON s.customer_id = c.id
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Customer Directory</h4>
        <p class="text-muted small mb-0">Retail clients, corporate buyers, and account ledgers</p>
    </div>
    <div class="d-flex gap-2">
        <input type="text" class="form-control form-control-sm" placeholder="Search customers..." data-table-search="#customers-table" style="max-width: 200px;">
        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#customerModal" onclick="openAddCustomer()">
            <i class="bi bi-person-plus me-1"></i> Add Customer
        </button>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="customers-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Customer Name</th>
                        <th>Mobile Number</th>
                        <th>Email</th>
                        <th>GSTIN</th>
                        <th class="text-center">Invoices</th>
                        <th class="text-end">Total Purchases</th>
                        <th class="text-end">Balance Due</th>
                        <th class="text-end" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($customers)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted">No customers registered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= e($c['customer_code']) ?></span></td>
                                <td class="fw-bold text-dark"><?= e($c['name']) ?></td>
                                <td><i class="bi bi-telephone text-muted me-1"></i><?= e($c['phone']) ?></td>
                                <td class="small text-muted"><?= e($c['email'] ?? '-') ?></td>
                                <td class="font-monospace small"><?= e($c['gst_number'] ?? '-') ?></td>
                                <td class="text-center"><?= (int)$c['total_invoices'] ?></td>
                                <td class="text-end fw-semibold text-dark"><?= formatCurrency($c['total_purchased']) ?></td>
                                <td class="text-end fw-bold text-<?= ($c['outstanding_balance'] > 0) ? 'danger' : 'success' ?>">
                                    <?= formatCurrency($c['outstanding_balance']) ?>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon me-1" onclick='openEditCustomer(<?= json_encode($c) ?>)' title="Edit Customer">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="cust-action" value="add">
                <input type="hidden" name="customer_id" id="cust-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="cust-modal-title">Add Customer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Customer / Business Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="cust-name" class="form-control" placeholder="e.g. Mahesh Kumar" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                        <input type="text" name="phone" id="cust-phone" class="form-control" placeholder="e.g. 9822233344" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Email Address</label>
                        <input type="email" name="email" id="cust-email" class="form-control" placeholder="customer@email.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">GSTIN (Optional)</label>
                        <input type="text" name="gst_number" id="cust-gst" class="form-control font-monospace text-uppercase" placeholder="27AAAFP1111A1Z5">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Address</label>
                        <textarea name="address" id="cust-address" class="form-control" rows="2" placeholder="Billing / Delivery address..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="cust-submit-btn">Save Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddCustomer() {
    document.getElementById('cust-action').value = 'add';
    document.getElementById('cust-id').value = '';
    document.getElementById('cust-modal-title').textContent = 'Add Customer';
    document.getElementById('cust-submit-btn').textContent = 'Save Customer';
    document.getElementById('cust-name').value = '';
    document.getElementById('cust-phone').value = '';
    document.getElementById('cust-email').value = '';
    document.getElementById('cust-gst').value = '';
    document.getElementById('cust-address').value = '';
}

function openEditCustomer(c) {
    document.getElementById('cust-action').value = 'edit';
    document.getElementById('cust-id').value = c.id;
    document.getElementById('cust-modal-title').textContent = 'Edit Customer: ' + c.name;
    document.getElementById('cust-submit-btn').textContent = 'Update Customer';
    document.getElementById('cust-name').value = c.name;
    document.getElementById('cust-phone').value = c.phone;
    document.getElementById('cust-email').value = c.email || '';
    document.getElementById('cust-gst').value = c.gst_number || '';
    document.getElementById('cust-address').value = c.address || '';
    const modal = new bootstrap.Modal(document.getElementById('customerModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
