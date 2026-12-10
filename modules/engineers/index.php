<?php
/**
 * ShreeRamSoft Inventory ERP
 * Engineer Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Engineers & Service Technicians';
$db = getDB();

// Handle Add / Edit Engineer
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_role([ROLE_ADMIN]);

    $action = $_POST['action'] ?? 'add';
    $name = sanitizeInput($_POST['name'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $address = sanitizeInput($_POST['address'] ?? '');
    $joiningDate = sanitizeInput($_POST['joining_date'] ?? date('Y-m-d'));
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $engId = !empty($_POST['engineer_id']) ? (int)$_POST['engineer_id'] : null;

    // Optional user login account creation
    $createLogin = !empty($_POST['create_login']);
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (empty($name) || empty($phone)) {
        setFlashMessage('danger', 'Engineer name and mobile number are required.');
    } else {
        $db->beginTransaction();
        try {
            if ($action === 'edit' && $engId) {
                $stmt = $db->prepare("
                    UPDATE engineers SET 
                        name = ?, phone = ?, email = ?, address = ?, 
                        joining_date = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $phone, $email, $address, $joiningDate, $status, $engId]);
                logAudit('UPDATE_ENGINEER', 'engineers', $engId, "Updated engineer: {$name}");
                setFlashMessage('success', "Engineer '{$name}' updated successfully.");
            } else {
                $engCode = generateCode('ENG-', 'engineers', 'engineer_code', 3);
                $userId = null;

                if ($createLogin && !empty($username) && !empty($password)) {
                    // Check duplicate username
                    $stmtChkU = $db->prepare("SELECT id FROM users WHERE username = ?");
                    $stmtChkU->execute([$username]);
                    if ($stmtChkU->fetch()) {
                        throw new InvalidArgumentException("Username '{$username}' is already taken.");
                    }
                    $pwdHash = password_hash($password, PASSWORD_BCRYPT);
                    $stmtUser = $db->prepare("
                        INSERT INTO users (username, password_hash, full_name, email, phone, role, status)
                        VALUES (?, ?, ?, ?, ?, 'engineer', 'active')
                    ");
                    $stmtUser->execute([$username, $pwdHash, $name, $email, $phone]);
                    $userId = (int)$db->lastInsertId();
                }

                $stmt = $db->prepare("
                    INSERT INTO engineers (
                        user_id, engineer_code, name, phone, email, address, joining_date, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $engCode, $name, $phone, $email, $address, $joiningDate, $status]);
                $newEngId = (int)$db->lastInsertId();

                $db->commit();
                logAudit('CREATE_ENGINEER', 'engineers', $newEngId, "Created engineer: {$name} ({$engCode})");
                setFlashMessage('success', "Engineer '{$name}' registered with ID {$engCode}.");
            }
        } catch (Exception $e) {
            $db->rollBack();
            setFlashMessage('danger', "Failed to save engineer: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/engineers/index.php');
}

// Fetch all engineers with sales and stock-out stats
$engineers = $db->query("
    SELECT 
        e.*,
        u.username as login_username,
        COUNT(DISTINCT so.id) as total_stock_outs,
        COALESCE(SUM(so.base_qty), 0) as total_units_issued,
        COALESCE(SUM(s.grand_total), 0) as total_sales_revenue
    FROM engineers e
    LEFT JOIN users u ON u.id = e.user_id
    LEFT JOIN stock_outs so ON so.engineer_id = e.id
    LEFT JOIN sales s ON s.engineer_id = e.id
    GROUP BY e.id
    ORDER BY e.name ASC
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Engineer Management</h4>
        <p class="text-muted small mb-0">Hardware engineers, service technicians, and sales reps responsible for inventory dispatch</p>
    </div>
    <div class="d-flex gap-2">
        <input type="text" class="form-control form-control-sm" placeholder="Search engineers..." data-table-search="#engineers-table" style="max-width: 200px;">
        <?php if (is_admin()): ?>
            <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#engineerModal" onclick="openAddEngineer()">
                <i class="bi bi-person-plus me-1"></i> Register Engineer
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="engineers-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Engineer Name</th>
                        <th>Mobile / Phone</th>
                        <th>Email</th>
                        <th>Login Account</th>
                        <th class="text-center">Total Issues</th>
                        <th class="text-center">Units Dispatched</th>
                        <th class="text-end">Sales Value (₹)</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 120px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($engineers)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted">No engineers found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($engineers as $eng): ?>
                            <tr>
                                <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace"><?= e($eng['engineer_code']) ?></span></td>
                                <td>
                                    <a href="<?= BASE_URL ?>modules/engineers/view.php?id=<?= $eng['id'] ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($eng['name']) ?>
                                    </a>
                                </td>
                                <td><i class="bi bi-telephone text-muted me-1"></i><?= e($eng['phone']) ?></td>
                                <td class="small text-muted"><?= e($eng['email'] ?? '-') ?></td>
                                <td>
                                    <?php if (!empty($eng['login_username'])): ?>
                                        <span class="badge bg-light text-dark border"><i class="bi bi-person-check text-success me-1"></i>@<?= e($eng['login_username']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted">No Login</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= (int)$eng['total_stock_outs'] ?></td>
                                <td class="text-center fw-bold text-dark"><?= number_format((float)$eng['total_units_issued'], 1) ?></td>
                                <td class="text-end fw-bold text-success"><?= formatCurrency($eng['total_sales_revenue']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $eng['status'] === 'active' ? 'success' : 'secondary' ?>-subtle text-<?= $eng['status'] === 'active' ? 'success' : 'secondary' ?>">
                                        <?= ucfirst(e($eng['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="<?= BASE_URL ?>modules/engineers/view.php?id=<?= $eng['id'] ?>" class="btn btn-sm btn-outline-primary btn-action-icon me-1" title="View Profile & Ledger">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <?php if (is_admin()): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon" onclick='openEditEngineer(<?= json_encode($eng) ?>)' title="Edit Details">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal for Register / Edit Engineer -->
<div class="modal fade" id="engineerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="eng-action" value="add">
                <input type="hidden" name="engineer_id" id="eng-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="eng-modal-title">Register Engineer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="eng-name" class="form-control" placeholder="e.g. Rahul Sharma" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                            <input type="text" name="phone" id="eng-phone" class="form-control" placeholder="e.g. 9876543211" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" id="eng-email" class="form-control" placeholder="rahul@shreeramsoft.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Joining Date</label>
                            <input type="date" name="joining_date" id="eng-joining" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Residential / Contact Address</label>
                            <textarea name="address" id="eng-address" class="form-control" rows="2" placeholder="Address..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="eng-status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>

                        <!-- Login Account Box for Add mode -->
                        <div class="col-12" id="loginAccountSection">
                            <div class="p-3 bg-light rounded border">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="create_login" id="createLoginChk" value="1" onchange="toggleLoginInputs()">
                                    <label class="form-check-label fw-semibold small text-primary" for="createLoginChk">
                                        Create ERP Login Account for this Engineer
                                    </label>
                                </div>
                                <div class="row g-2 d-none" id="loginInputsRow">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold">Username</label>
                                        <input type="text" name="username" id="eng-username" class="form-control form-control-sm" placeholder="e.g. rahul">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold">Password</label>
                                        <input type="password" name="password" id="eng-password" class="form-control form-control-sm" placeholder="Initial password">
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="eng-submit-btn">Save Engineer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleLoginInputs() {
    const chk = document.getElementById('createLoginChk');
    const row = document.getElementById('loginInputsRow');
    if (chk.checked) {
        row.classList.remove('d-none');
    } else {
        row.classList.add('d-none');
    }
}

function openAddEngineer() {
    document.getElementById('eng-action').value = 'add';
    document.getElementById('eng-id').value = '';
    document.getElementById('eng-modal-title').textContent = 'Register New Engineer';
    document.getElementById('eng-submit-btn').textContent = 'Register Engineer';
    document.getElementById('eng-name').value = '';
    document.getElementById('eng-phone').value = '';
    document.getElementById('eng-email').value = '';
    document.getElementById('eng-joining').value = '<?= date('Y-m-d') ?>';
    document.getElementById('eng-address').value = '';
    document.getElementById('eng-status').value = 'active';
    document.getElementById('loginAccountSection').classList.remove('d-none');
    document.getElementById('createLoginChk').checked = false;
    toggleLoginInputs();
}

function openEditEngineer(eng) {
    document.getElementById('eng-action').value = 'edit';
    document.getElementById('eng-id').value = eng.id;
    document.getElementById('eng-modal-title').textContent = 'Edit Engineer: ' + eng.name;
    document.getElementById('eng-submit-btn').textContent = 'Update Engineer';
    document.getElementById('eng-name').value = eng.name;
    document.getElementById('eng-phone').value = eng.phone;
    document.getElementById('eng-email').value = eng.email || '';
    document.getElementById('eng-joining').value = eng.joining_date || '<?= date('Y-m-d') ?>';
    document.getElementById('eng-address').value = eng.address || '';
    document.getElementById('eng-status').value = eng.status;
    document.getElementById('loginAccountSection').classList.add('d-none');
    const modal = new bootstrap.Modal(document.getElementById('engineerModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
