<?php
require_once __DIR__ . '/includes/auth.php';
$pdo = getDB();

// Permanently lock setup once at least one admin account exists
if (adminExists($pdo)) {
    redirect(BASE_URL . '/admin/login.php');
}

$errors = [];
$name = 'Store Owner';
$email = 'admin@shantilalsons.in';
$seedDemoCustomer = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $seedDemoCustomer = isset($_POST['seed_demo_customer']);

    if (strlen($name) < 2) {
        $errors[] = 'Admin name must be at least 2 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid admin email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Admin password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO admins (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
        $stmt->execute([$name, $email, $hash]);
        $adminId = (int)$pdo->lastInsertId();

        if ($seedDemoCustomer) {
            $chkCust = $pdo->prepare('SELECT id FROM customers WHERE email = ? OR mobile = ?');
            $chkCust->execute(['rahul@example.com', '9876543210']);
            if (!$chkCust->fetch()) {
                $custHash = password_hash('Customer@123', PASSWORD_DEFAULT);
                $pdo->prepare('
                    INSERT INTO customers (full_name, email, mobile, password_hash, address_line, landmark, city, pincode)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ')->execute([
                    'Rahul Sharma',
                    'rahul@example.com',
                    '9876543210',
                    $custHash,
                    'Flat 402, Lotus Residency, Vastrapur Lake Road',
                    'Near Alpha One Mall',
                    'Ahmedabad',
                    '380015',
                ]);
            }
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = $adminId;
        $_SESSION['admin_name'] = $name;

        setFlash('success', 'Initial Admin account created! Setup is now locked for security.');
        redirect(BASE_URL . '/admin/index.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Initial Admin Setup — Shantilal &amp; Son's</title>
    <link rel="stylesheet" href="<?= ASSETS_WEB_PATH ?>css/admin.css">
</head>
<body>
<div class="admin-login-wrap">
    <div class="admin-login-card">
        <div style="text-align:center; margin-bottom:1.25rem;">
            <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="Shantilal &amp; Son's" style="width:52px; height:52px; border-radius:14px; margin:0 auto;">
            <h2 style="margin:0.45rem 0 0.25rem;">First-Time Admin Setup</h2>
            <p style="margin:0; color:var(--ad-muted); font-size:0.88rem;">
                Create your secure Shantilal &amp; Son's administrator account. This page locks automatically once created.
            </p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $err): ?>
                    <div><?= e($err) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="name">Admin Name</label>
                <input type="text" id="name" name="name" class="form-control" value="<?= e($name) ?>" required>
            </div>
            <div class="form-group">
                <label for="email">Admin Email</label>
                <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Create Password (min 6 chars)</label>
                <input type="password" id="password" name="password" class="form-control" minlength="6" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6" required>
            </div>
            <label style="display:flex; align-items:center; gap:0.5rem; font-size:0.84rem; margin-bottom:1rem; cursor:pointer;">
                <input type="checkbox" name="seed_demo_customer" <?= $seedDemoCustomer ? 'checked' : '' ?>>
                Also create demo customer (<code>rahul@example.com</code> / <code>Customer@123</code>)
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem;">
                Complete Setup &amp; Open Dashboard
            </button>
        </form>
    </div>
</div>
</body>
</html>
