<?php
/**
 * ShreeRamSoft Inventory ERP
 * Category Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/app.php';
require_login();

$pageTitle = 'Product Categories';
$db = getDB();

// Handle Form Submission (Add or Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? 'add';
    $name = sanitizeInput($_POST['name'] ?? '');
    $code = strtoupper(sanitizeInput($_POST['code'] ?? ''));
    $desc = sanitizeInput($_POST['description'] ?? '');
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $catId = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;

    if (empty($name)) {
        setFlashMessage('danger', 'Category name is required.');
    } else {
        try {
            if ($action === 'edit' && $catId) {
                // Check duplicate
                $stmtChk = $db->prepare("SELECT id FROM categories WHERE name = ? AND id != ?");
                $stmtChk->execute([$name, $catId]);
                if ($stmtChk->fetch()) {
                    setFlashMessage('danger', "A category named '{$name}' already exists.");
                } else {
                    $stmt = $db->prepare("UPDATE categories SET name = ?, code = ?, description = ?, status = ? WHERE id = ?");
                    $stmt->execute([$name, $code, $desc, $status, $catId]);
                    logAudit('UPDATE_CATEGORY', 'categories', $catId, "Updated category: {$name}");
                    setFlashMessage('success', "Category '{$name}' updated successfully.");
                }
            } else {
                // Check duplicate
                $stmtChk = $db->prepare("SELECT id FROM categories WHERE name = ?");
                $stmtChk->execute([$name]);
                if ($stmtChk->fetch()) {
                    setFlashMessage('danger', "A category named '{$name}' already exists.");
                } else {
                    $stmt = $db->prepare("INSERT INTO categories (name, code, description, status) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$name, $code, $desc, $status]);
                    $newId = (int)$db->lastInsertId();
                    logAudit('CREATE_CATEGORY', 'categories', $newId, "Created category: {$name}");
                    setFlashMessage('success', "Category '{$name}' added successfully.");
                }
            }
        } catch (Exception $e) {
            setFlashMessage('danger', "Database error: " . $e->getMessage());
        }
    }
    redirect(BASE_URL . 'modules/categories/index.php');
}

// Fetch all categories with product counts
$categories = $db->query("
    SELECT c.*, COUNT(p.id) as product_count 
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id AND p.status != 'archived'
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll();

require_once ROOT_PATH . 'includes/header.php';
require_once ROOT_PATH . 'includes/sidebar.php';
require_once ROOT_PATH . 'includes/navbar.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
    <div>
        <h4 class="fw-bold mb-1">Product Categories</h4>
        <p class="text-muted small mb-0">Organize computer parts, laptops, networking, and accessories</p>
    </div>
    <div class="d-flex gap-2">
        <input type="text" class="form-control form-control-sm" placeholder="Quick search..." data-table-search="#categories-table" style="max-width: 200px;">
        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="openAddModal()">
            <i class="bi bi-plus-lg me-1"></i> Add Category
        </button>
    </div>
</div>

<div class="erp-card">
    <div class="erp-card-body p-0">
        <div class="table-responsive">
            <table class="table erp-table" id="categories-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">#</th>
                        <th>Category Name</th>
                        <th>Code</th>
                        <th>Description</th>
                        <th class="text-center">Products</th>
                        <th class="text-center">Status</th>
                        <th class="text-end" style="width: 120px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">No categories defined yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($categories as $idx => $cat): ?>
                            <tr>
                                <td class="text-muted"><?= $idx + 1 ?></td>
                                <td class="fw-bold text-dark"><?= e($cat['name']) ?></td>
                                <td>
                                    <?php if (!empty($cat['code'])): ?>
                                        <span class="badge bg-light text-dark border font-monospace"><?= e($cat['code']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted small"><?= e($cat['description'] ?? '-') ?></td>
                                <td class="text-center">
                                    <a href="<?= BASE_URL ?>modules/products/index.php?category_id=<?= $cat['id'] ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none">
                                        <?= (int)$cat['product_count'] ?> products
                                    </a>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $cat['status'] === 'active' ? 'success' : 'secondary' ?>-subtle text-<?= $cat['status'] === 'active' ? 'success' : 'secondary' ?> border">
                                        <?= ucfirst(e($cat['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary btn-action-icon me-1" 
                                            onclick='openEditModal(<?= json_encode($cat) ?>)' title="Edit Category">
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

<!-- Modal for Add / Edit Category -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST" action="" class="no-double-submit">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="modal-action" value="add">
                <input type="hidden" name="category_id" id="modal-cat-id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modal-title">Add Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="modal-name" class="form-control" placeholder="e.g. SSD, RAM, Processor, Laptop Battery" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Short Code</label>
                        <input type="text" name="code" id="modal-code" class="form-control" placeholder="e.g. SSD, CPU, RAM">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Description</label>
                        <textarea name="description" id="modal-desc" class="form-control" rows="2" placeholder="Brief details about items in this category..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" id="modal-status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-medium" id="modal-submit-btn">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('modal-action').value = 'add';
    document.getElementById('modal-cat-id').value = '';
    document.getElementById('modal-title').textContent = 'Add Category';
    document.getElementById('modal-submit-btn').textContent = 'Save Category';
    document.getElementById('modal-name').value = '';
    document.getElementById('modal-code').value = '';
    document.getElementById('modal-desc').value = '';
    document.getElementById('modal-status').value = 'active';
}

function openEditModal(cat) {
    document.getElementById('modal-action').value = 'edit';
    document.getElementById('modal-cat-id').value = cat.id;
    document.getElementById('modal-title').textContent = 'Edit Category: ' + cat.name;
    document.getElementById('modal-submit-btn').textContent = 'Update Category';
    document.getElementById('modal-name').value = cat.name;
    document.getElementById('modal-code').value = cat.code || '';
    document.getElementById('modal-desc').value = cat.description || '';
    document.getElementById('modal-status').value = cat.status;
    const modal = new bootstrap.Modal(document.getElementById('categoryModal'));
    modal.show();
}
</script>

<?php require_once ROOT_PATH . 'includes/footer.php'; ?>
