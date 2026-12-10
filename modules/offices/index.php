<?php
/**
 * ShreeRamSoft Inventory ERP
 * Office / Client Contract Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Offices & Corporate Clients';
$db = getDB();

// Handle Add / Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $name = sanitizeInput($_POST['name'] ?? '');
    $contact = sanitizeInput($_POST['contact_person'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $address = sanitizeInput($_POST['address'] ?? '');
    $contract = sanitizeInput($_POST['contract_details'] ?? '');
    $remarks = sanitizeInput($_POST['remarks'] ?? '');
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $offId = !empty($_POST['office_id']) ? (int)$_POST['office_id'] : null;

    if (empty($name) || empty($phone)) {
        setFlashMessage('danger', 'Office name and contact phone are required.');
    } else {
        try {
            if ($action === 'edit' && $offId) {
                $stmt = $db->prepare("
                    UPDATE offices SET 
                        name = ?, contact_person = ?, phone = ?, email = ?, 
                        address = ?, contract_details = ?, remarks = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $contact, $phone, $email, $address, $contract, $remarks, $status, $offId]);
                logAudit('UPDATE_OFFICE', 'offices', $offId, "Updated office: {$name}");
                setFlashMessage('success', "Office '{$name}' updated successfully.");
            } else {
                $offCode = generateCode('OFF-', 'offices', 'office_code');
                $stmt = $db->prepare("
                    INSERT INTO offices (
                        office_code, name, contact_person, phone, email, 
                        address, contract_details, remarks, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$offCode, $name, $contact, $phone, $email, $address, $contract, $remarks, $status]);
                $newId = (int)$db->lastInsertId();
                logAudit('CREATE_OFFICE', 'offices', $newId, "Created office: {$name} ({$offCode})");
                setFlashMessage('success', "Office '{$name}' registered with code {$offCode}.");
            }
        } catch (Exception $e) {
            setFlashMessage('danger', "Database error: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/offices/index.php');
}

// Fetch offices with issued equipment count
$offices = $db->query("
    SELECT 
        o.*,
        COUNT(DISTINCT so.id) as total_issues,
        COALESCE(SUM(so.base_qty), 0) as total_units_issued
    FROM offices o
    LEFT JOIN stock_outs so ON so.office_id = o.id
    GROUP BY o.id
    ORDER BY o.name ASC
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Offices &amp; Corporate Clients</h4>
        <p class="text-muted small mb-0">Institutions, corporate branches, and AMC maintenance contracts</p>
    </div>
    <div class="d-flex gap-2">
        <input type="text" class="form-control form-control-sm" placeholder="Search offices..." data-table-search="#offices-table" style="max-width: 200px;">
        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#officeModal" onclick="openAddOffice()">
            <i class="bi bi-building-add me-1"></i> Register Office
        </button>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="offices-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Office / Client Name</th>
                        <th>Contact Person</th>
                        <th>Phone &amp; Email</th>
                        <th>Contract / AMC Info</th>
                        <th class="text-center">Issued Dispatches</th>
                        <th class="text-center">Units Installed</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($offices)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted">No offices registered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($offices as $o): ?>
                            <tr>
                                <td><span class="badge bg-light text-dark border font-monospace"><?= e($o['office_code']) ?></span></td>
                                <td class="fw-bold text-dark"><?= e($o['name']) ?></td>
                                <td><?= e($o['contact_person'] ?? '-') ?></td>
                                <td>
                                    <div><i class="bi bi-telephone text-muted me-1"></i><?= e($o['phone']) ?></div>
                                    <?php if (!empty($o['email'])): ?>
                                        <div class="small text-muted"><i class="bi bi-envelope text-muted me-1"></i><?= e($o['email']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e($o['contract_details'] ?? '-') ?></td>
                                <td class="text-center fw-medium"><?= (int)$o['total_issues'] ?></td>
                                <td class="text-center fw-bold text-primary"><?= number_format((float)$o['total_units_issued'], 1) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $o['status'] === 'active' ? 'success' : 'secondary' ?>-subtle text-<?= $o['status'] === 'active' ? 'success' : 'secondary' ?>">
                                        <?= ucfirst(e($o['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon me-1" onclick='openEditOffice(<?= json_encode($o) ?>)' title="Edit Office">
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
<div class="modal fade" id="officeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="off-action" value="add">
                <input type="hidden" name="office_id" id="off-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="off-modal-title">Register Office</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Office / Organization Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="off-name" class="form-control" placeholder="e.g. Apex Corporate Services" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Person</label>
                            <input type="text" name="contact_person" id="off-contact" class="form-control" placeholder="e.g. Mr. Vivek Deshmukh">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Contact Phone <span class="text-danger">*</span></label>
                            <input type="text" name="phone" id="off-phone" class="form-control" placeholder="e.g. 9844455566" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="off-email" class="form-control" placeholder="it@apexcorp.in">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label small fw-semibold">AMC / Contract Details</label>
                            <input type="text" name="contract_details" id="off-contract" class="form-control" placeholder="e.g. Annual AMC Contract #AMC-2026-09 (45 workstations)">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Office Address</label>
                            <textarea name="address" id="off-address" class="form-control" rows="2" placeholder="Building, tech park, city..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="off-status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Remarks</label>
                            <textarea name="remarks" id="off-remarks" class="form-control" rows="2" placeholder="Special requirements, department locations..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="off-submit-btn">Save Office</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddOffice() {
    document.getElementById('off-action').value = 'add';
    document.getElementById('off-id').value = '';
    document.getElementById('off-modal-title').textContent = 'Register Office';
    document.getElementById('off-submit-btn').textContent = 'Save Office';
    document.getElementById('off-name').value = '';
    document.getElementById('off-contact').value = '';
    document.getElementById('off-phone').value = '';
    document.getElementById('off-email').value = '';
    document.getElementById('off-contract').value = '';
    document.getElementById('off-address').value = '';
    document.getElementById('off-remarks').value = '';
    document.getElementById('off-status').value = 'active';
}

function openEditOffice(o) {
    document.getElementById('off-action').value = 'edit';
    document.getElementById('off-id').value = o.id;
    document.getElementById('off-modal-title').textContent = 'Edit Office: ' + o.name;
    document.getElementById('off-submit-btn').textContent = 'Update Office';
    document.getElementById('off-name').value = o.name;
    document.getElementById('off-contact').value = o.contact_person || '';
    document.getElementById('off-phone').value = o.phone;
    document.getElementById('off-email').value = o.email || '';
    document.getElementById('off-contract').value = o.contract_details || '';
    document.getElementById('off-address').value = o.address || '';
    document.getElementById('off-remarks').value = o.remarks || '';
    document.getElementById('off-status').value = o.status;
    const modal = new bootstrap.Modal(document.getElementById('officeModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
