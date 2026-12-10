<?php
/**
 * ShreeRamSoft Inventory ERP
 * Supplier Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Suppliers';
$db = getDB();

// Handle Add / Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $name = sanitizeInput($_POST['name'] ?? '');
    $company = sanitizeInput($_POST['company_name'] ?? '');
    $contact = sanitizeInput($_POST['contact_person'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $address = sanitizeInput($_POST['address'] ?? '');
    $gst = strtoupper(sanitizeInput($_POST['gst_number'] ?? ''));
    $openingBal = (float)($_POST['opening_balance'] ?? 0.00);
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $suppId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;

    if (empty($name) || empty($phone)) {
        setFlashMessage('danger', 'Supplier name and contact phone are required.');
    } else {
        try {
            if ($action === 'edit' && $suppId) {
                $stmt = $db->prepare("
                    UPDATE suppliers SET 
                        name = ?, company_name = ?, contact_person = ?, phone = ?, 
                        email = ?, address = ?, gst_number = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $company, $contact, $phone, $email, $address, $gst, $status, $suppId]);
                logAudit('UPDATE_SUPPLIER', 'suppliers', $suppId, "Updated supplier: {$name}");
                setFlashMessage('success', "Supplier '{$name}' updated successfully.");
            } else {
                $suppCode = generateCode('SUP-', 'suppliers', 'supplier_code');
                $stmt = $db->prepare("
                    INSERT INTO suppliers (
                        supplier_code, name, company_name, contact_person, phone, 
                        email, address, gst_number, opening_balance, current_balance, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$suppCode, $name, $company, $contact, $phone, $email, $address, $gst, $openingBal, $openingBal, $status]);
                $newId = (int)$db->lastInsertId();
                logAudit('CREATE_SUPPLIER', 'suppliers', $newId, "Created supplier: {$name} ({$suppCode})");
                setFlashMessage('success', "Supplier '{$name}' added with code {$suppCode}.");
            }
        } catch (Exception $e) {
            setFlashMessage('danger', "Database error: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/suppliers/index.php');
}

// Fetch suppliers with purchase totals
$suppliers = $db->query("
    SELECT 
        s.*,
        COUNT(DISTINCT p.id) as total_purchases,
        COALESCE(SUM(p.grand_total), 0) as total_purchased_amount,
        COALESCE(SUM(p.grand_total - p.paid_amount), 0) as outstanding_balance
    FROM suppliers s
    LEFT JOIN purchases p ON p.supplier_id = s.id
    GROUP BY s.id
    ORDER BY s.name ASC
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Supplier Directory</h4>
        <p class="text-muted small mb-0">Vendors and hardware distributors for purchases and returns</p>
    </div>
    <div class="d-flex gap-2">
        <input type="text" class="form-control form-control-sm" placeholder="Search suppliers..." data-table-search="#suppliers-table" style="max-width: 200px;">
        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#supplierModal" onclick="openAddSupplier()">
            <i class="bi bi-plus-lg me-1"></i> Add Supplier
        </button>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="suppliers-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Supplier / Company</th>
                        <th>Contact Person</th>
                        <th>Phone / Email</th>
                        <th>GSTIN</th>
                        <th class="text-end">Total Purchases</th>
                        <th class="text-end">Balance Due</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 120px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($suppliers)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted">No suppliers registered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($suppliers as $s): ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= e($s['supplier_code']) ?></span></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($s['name']) ?></div>
                                    <?php if (!empty($s['company_name'])): ?>
                                        <span class="text-muted small"><?= e($s['company_name']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($s['contact_person'] ?? '-') ?></td>
                                <td>
                                    <div><i class="bi bi-telephone text-muted me-1"></i><?= e($s['phone']) ?></div>
                                    <?php if (!empty($s['email'])): ?>
                                        <div class="small text-muted"><i class="bi bi-envelope text-muted me-1"></i><?= e($s['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace small"><?= e($s['gst_number'] ?? '-') ?></td>
                                <td class="text-end fw-medium"><?= formatCurrency($s['total_purchased_amount']) ?></td>
                                <td class="text-end fw-bold text-<?= ($s['outstanding_balance'] > 0) ? 'danger' : 'success' ?>">
                                    <?= formatCurrency($s['outstanding_balance']) ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $s['status'] === 'active' ? 'success' : 'secondary' ?>-subtle text-<?= $s['status'] === 'active' ? 'success' : 'secondary' ?>">
                                        <?= ucfirst(e($s['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon me-1" onclick='openEditSupplier(<?= json_encode($s) ?>)' title="Edit Supplier">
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

<!-- Add / Edit Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="supp-action" value="add">
                <input type="hidden" name="supplier_id" id="supp-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="supp-modal-title">Add Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Supplier / Firm Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="supp-name" class="form-control" placeholder="e.g. ABC Computers Wholesale" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Company / Registered Name</label>
                            <input type="text" name="company_name" id="supp-company" class="form-control" placeholder="e.g. ABC Infotech Pvt Ltd">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" id="supp-contact" class="form-control" placeholder="e.g. Ramesh Gupta">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Phone Number <span class="text-danger">*</span></label>
                            <input type="text" name="phone" id="supp-phone" class="form-control" placeholder="e.g. 9820012345" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" id="supp-email" class="form-control" placeholder="orders@supplier.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">GSTIN Number</label>
                            <input type="text" name="gst_number" id="supp-gst" class="form-control font-monospace text-uppercase" placeholder="27AAACA1234F1Z1">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Business Address</label>
                            <textarea name="address" id="supp-address" class="form-control" rows="2" placeholder="Market, street, city..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="supp-status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="supp-submit-btn">Save Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddSupplier() {
    document.getElementById('supp-action').value = 'add';
    document.getElementById('supp-id').value = '';
    document.getElementById('supp-modal-title').textContent = 'Add Supplier';
    document.getElementById('supp-submit-btn').textContent = 'Save Supplier';
    document.getElementById('supp-name').value = '';
    document.getElementById('supp-company').value = '';
    document.getElementById('supp-contact').value = '';
    document.getElementById('supp-phone').value = '';
    document.getElementById('supp-email').value = '';
    document.getElementById('supp-gst').value = '';
    document.getElementById('supp-address').value = '';
    document.getElementById('supp-status').value = 'active';
}

function openEditSupplier(s) {
    document.getElementById('supp-action').value = 'edit';
    document.getElementById('supp-id').value = s.id;
    document.getElementById('supp-modal-title').textContent = 'Edit Supplier: ' + s.name;
    document.getElementById('supp-submit-btn').textContent = 'Update Supplier';
    document.getElementById('supp-name').value = s.name;
    document.getElementById('supp-company').value = s.company_name || '';
    document.getElementById('supp-contact').value = s.contact_person || '';
    document.getElementById('supp-phone').value = s.phone;
    document.getElementById('supp-email').value = s.email || '';
    document.getElementById('supp-gst').value = s.gst_number || '';
    document.getElementById('supp-address').value = s.address || '';
    document.getElementById('supp-status').value = s.status;
    const modal = new bootstrap.Modal(document.getElementById('supplierModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
