<?php
/**
 * ShreeRamSoft Inventory ERP
 * User Management (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();
require_role([ROLE_ADMIN]);

$pageTitle = 'User Management';
$db = getDB();
$currentUser = current_user();

// Handle Add / Edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $userId = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
    $username = sanitizeInput($_POST['username'] ?? '');
    $fullName = sanitizeInput($_POST['full_name'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $role = in_array($_POST['role'] ?? '', [ROLE_ADMIN, ROLE_ENGINEER, ROLE_STAFF], true) ? $_POST['role'] : ROLE_STAFF;
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $password = (string)($_POST['password'] ?? '');

    if (empty($username) || empty($fullName)) {
        setFlashMessage('danger', 'Username and Full Name are required.');
    } else {
        try {
            if ($action === 'edit' && $userId) {
                // Check duplicate username
                $stmtChk = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $stmtChk->execute([$username, $userId]);
                if ($stmtChk->fetch()) {
                    setFlashMessage('danger', "Username '{$username}' is already in use.");
                } else {
                    if (!empty($password)) {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $stmt = $db->prepare("
                            UPDATE users SET username = ?, password_hash = ?, full_name = ?, email = ?, phone = ?, role = ?, status = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([$username, $hash, $fullName, $email, $phone, $role, $status, $userId]);
                    } else {
                        $stmt = $db->prepare("
                            UPDATE users SET username = ?, full_name = ?, email = ?, phone = ?, role = ?, status = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([$username, $fullName, $email, $phone, $role, $status, $userId]);
                    }
                    logAudit('UPDATE_USER', 'users', $userId, "Updated user: {$username} ({$role})");
                    setFlashMessage('success', "User '{$username}' updated successfully.");
                }
            } else {
                // Add new user
                if (empty($password)) {
                    setFlashMessage('danger', 'Password is required when creating a new user.');
                } else {
                    $stmtChk = $db->prepare("SELECT id FROM users WHERE username = ?");
                    $stmtChk->execute([$username]);
                    if ($stmtChk->fetch()) {
                        setFlashMessage('danger', "Username '{$username}' is already taken.");
                    } else {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $stmt = $db->prepare("
                            INSERT INTO users (username, password_hash, full_name, email, phone, role, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$username, $hash, $fullName, $email, $phone, $role, $status]);
                        $newId = (int)$db->lastInsertId();
                        logAudit('CREATE_USER', 'users', $newId, "Created user: {$username} ({$role})");
                        setFlashMessage('success', "User '{$username}' created successfully.");
                    }
                }
            }
        } catch (Exception $e) {
            setFlashMessage('danger', "Failed to save user: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/users/index.php');
}

$users = $db->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">User &amp; Role Management</h4>
        <p class="text-muted small mb-0">Manage administrative credentials, role authorizations (Admin, Engineer, Staff), and access status</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddUser()">
            <i class="bi bi-person-plus me-1"></i> Add New User
        </button>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Username</th>
                        <th>Full Name</th>
                        <th>Role</th>
                        <th>Contact</th>
                        <th>Last Login</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php 
                            $roleBadge = match($u['role']) {
                                ROLE_ADMIN => 'bg-danger text-white',
                                ROLE_ENGINEER => 'bg-primary text-white',
                                default => 'bg-success text-white'
                            };
                        ?>
                        <tr>
                            <td><?= $u['id'] ?></td>
                            <td>
                                <span class="fw-bold text-dark font-monospace">@<?= e($u['username']) ?></span>
                            </td>
                            <td><?= e($u['full_name']) ?></td>
                            <td>
                                <span class="badge <?= $roleBadge ?> badge-role">
                                    <?= strtoupper(e($u['role'])) ?>
                                </span>
                            </td>
                            <td class="small text-muted">
                                <?= e($u['phone'] ?? '-') ?><br>
                                <?= e($u['email'] ?? '') ?>
                            </td>
                            <td class="small text-muted"><?= formatDateTime($u['last_login']) ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= ($u['status'] === 'active') ? 'success' : 'secondary' ?>-subtle text-<?= ($u['status'] === 'active') ? 'success' : 'secondary' ?>">
                                    <?= ucfirst(e($u['status'])) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon me-1" onclick='openEditUser(<?= json_encode($u) ?>)' title="Edit User">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add / Edit User Modal -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="user-action" value="add">
                <input type="hidden" name="user_id" id="user-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="user-modal-title">Add User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Username <span class="text-danger">*</span></label>
                        <input type="text" name="username" id="user-username" class="form-control font-monospace" placeholder="e.g. rahul" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="user-fullname" class="form-control" placeholder="e.g. Rahul Sharma" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Role <span class="text-danger">*</span></label>
                            <select name="role" id="user-role" class="form-select" required>
                                <option value="staff">Shop Staff</option>
                                <option value="engineer">Engineer</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="user-status" class="form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Mobile</label>
                            <input type="text" name="phone" id="user-phone" class="form-control" placeholder="Phone">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="user-email" class="form-control" placeholder="Email">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" id="pwdLabel">Password <span class="text-danger">*</span></label>
                        <input type="password" name="password" id="user-password" class="form-control" placeholder="Enter password">
                        <span class="text-muted" style="font-size: 0.75rem;" id="pwdHelp">Leave blank when editing to keep existing password.</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="user-submit-btn">Save User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddUser() {
    document.getElementById('user-action').value = 'add';
    document.getElementById('user-id').value = '';
    document.getElementById('user-modal-title').textContent = 'Add New User';
    document.getElementById('user-submit-btn').textContent = 'Create User';
    document.getElementById('user-username').value = '';
    document.getElementById('user-fullname').value = '';
    document.getElementById('user-role').value = 'staff';
    document.getElementById('user-status').value = 'active';
    document.getElementById('user-phone').value = '';
    document.getElementById('user-email').value = '';
    document.getElementById('user-password').value = '';
    document.getElementById('user-password').required = true;
    document.getElementById('pwdHelp').style.display = 'none';
}

function openEditUser(u) {
    document.getElementById('user-action').value = 'edit';
    document.getElementById('user-id').value = u.id;
    document.getElementById('user-modal-title').textContent = 'Edit User: @' + u.username;
    document.getElementById('user-submit-btn').textContent = 'Update User';
    document.getElementById('user-username').value = u.username;
    document.getElementById('user-fullname').value = u.full_name;
    document.getElementById('user-role').value = u.role;
    document.getElementById('user-status').value = u.status;
    document.getElementById('user-phone').value = u.phone || '';
    document.getElementById('user-email').value = u.email || '';
    document.getElementById('user-password').value = '';
    document.getElementById('user-password').required = false;
    document.getElementById('pwdHelp').style.display = 'block';
    const modal = new bootstrap.Modal(document.getElementById('userModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
