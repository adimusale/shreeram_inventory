<?php
/**
 * ShreeRamSoft Inventory ERP
 * Secure Login Portal
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';

// Redirect if already logged in
if (is_logged_in()) {
    redirect(BASE_URL . 'dashboard.php');
}

$error = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $username = sanitizeInput($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $usernameVal = $username;

    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            // Prevent session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['last_activity'] = time();

            // Check if user is linked to an engineer
            if ($user['role'] === ROLE_ENGINEER) {
                $stmtEng = $db->prepare("SELECT id, name FROM engineers WHERE user_id = ? LIMIT 1");
                $stmtEng->execute([$user['id']]);
                $eng = $stmtEng->fetch();
                if ($eng) {
                    $_SESSION['engineer_id'] = (int)$eng['id'];
                    $_SESSION['engineer_name'] = $eng['name'];
                }
            }

            // Update last login
            $stmtUpdate = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmtUpdate->execute([$user['id']]);

            // Audit log
            logAudit('USER_LOGIN', 'users', (int)$user['id'], "User '{$user['username']}' logged in successfully.");

            setFlashMessage('success', "Welcome back, {$user['full_name']}!");

            $returnUrl = $_GET['return'] ?? BASE_URL . 'dashboard.php';
            redirect($returnUrl);
        } else {
            $error = 'Invalid username or password. Please verify your credentials.';
            logAudit('LOGIN_FAILED', 'users', null, "Failed login attempt for username: '{$username}'.");
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — <?= e(APP_NAME) ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 1.5rem;
        }
        .login-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
            width: 100%;
            max-width: 440px;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .login-header {
            background: #090d16;
            color: #ffffff;
            padding: 2.25rem 2rem 1.75rem;
            text-align: center;
            border-bottom: 3px solid #2563eb;
        }
        .brand-icon {
            width: 56px;
            height: 56px;
            background: #1e293b;
            border: 2px solid #38bdf8;
            color: #38bdf8;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.85rem;
            margin-bottom: 0.75rem;
        }
        .btn-quick-fill {
            font-size: 0.75rem;
            border-radius: 6px;
            padding: 0.35rem 0.6rem;
            text-align: left;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <div class="brand-icon">
            <i class="bi bi-cpu-fill"></i>
        </div>
        <h4 class="fw-bold mb-1">ShreeRamSoft ERP</h4>
        <p class="text-secondary small mb-0">Computer &amp; Laptop Shop Inventory System</p>
    </div>

    <div class="p-4 p-sm-4">
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show small d-flex align-items-center mb-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
                <div><?= e($error) ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['expired'])): ?>
            <div class="alert alert-warning small mb-3">
                <i class="bi bi-clock-history me-1"></i> Your session expired. Please sign in again.
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="no-double-submit">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label small fw-semibold text-secondary">Username</label>
                <div class="input-group">
                    <span class="input-group-text bg-light text-muted"><i class="bi bi-person"></i></span>
                    <input type="text" name="username" id="username" class="form-control" placeholder="Enter username" value="<?= e($usernameVal) ?>" required autofocus>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold text-secondary">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light text-muted"><i class="bi bi-key"></i></span>
                    <input type="password" name="password" id="password" class="form-control" placeholder="Enter password" required>
                    <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn">
                        <i class="bi bi-eye" id="toggleIcon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mb-3">
                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In to ERP
            </button>
        </form>

        <!-- Quick Demo Credentials Box -->
        <div class="mt-4 pt-3 border-top">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted" style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase;">
                    <i class="bi bi-shield-check me-1"></i> Quick Test Logins
                </span>
                <span class="text-muted" style="font-size: 0.7rem;">Click to fill</span>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <button type="button" class="btn btn-outline-danger w-100 btn-quick-fill" onclick="fillLogin('admin', 'Admin@123')">
                        <strong>Admin</strong><br><span class="text-muted">admin</span>
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn btn-outline-primary w-100 btn-quick-fill" onclick="fillLogin('rahul', 'Rahul@123')">
                        <strong>Eng. Rahul</strong><br><span class="text-muted">rahul</span>
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn btn-outline-primary w-100 btn-quick-fill" onclick="fillLogin('amit', 'Amit@123')">
                        <strong>Eng. Amit</strong><br><span class="text-muted">amit</span>
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn btn-outline-success w-100 btn-quick-fill" onclick="fillLogin('staff', 'Staff@123')">
                        <strong>Shop Staff</strong><br><span class="text-muted">staff</span>
                    </button>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
    // Password toggle
    const toggleBtn = document.getElementById('togglePasswordBtn');
    const pwdInput = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');
    if (toggleBtn && pwdInput) {
        toggleBtn.addEventListener('click', function() {
            if (pwdInput.type === 'password') {
                pwdInput.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                pwdInput.type = 'password';
                icon.className = 'bi bi-eye';
            }
        });
    }

    // Quick fill helper
    function fillLogin(u, p) {
        document.getElementById('username').value = u;
        document.getElementById('password').value = p;
    }
</script>

</body>
</html>
