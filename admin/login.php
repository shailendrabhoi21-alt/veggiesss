<?php
require_once __DIR__ . '/includes/auth.php';
$pdo = getDB();

if (!adminExists($pdo)) {
    redirect(BASE_URL . '/admin/setup.php');
}

if (currentAdmin()) {
    redirect(BASE_URL . '/admin/index.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            $error = 'Invalid administrator email or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['name'];
            redirect(BASE_URL . '/admin/index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Admin Login — Shantilal &amp; Son's</title>
    <link rel="stylesheet" href="<?= ASSETS_WEB_PATH ?>css/admin.css">
</head>
<body>
<div class="admin-login-wrap">
    <div class="admin-login-card">
        <div style="text-align:center; margin-bottom:1.35rem;">
            <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="Shantilal &amp; Son's" style="width:52px; height:52px; border-radius:14px; margin:0 auto;">
            <h2 style="margin:0.5rem 0 0.25rem;">Shantilal &amp; Son's Admin</h2>
            <p style="margin:0; color:var(--ad-muted); font-size:0.88rem;">Fresh Sabzi, Fresh Life &bull; Vastrapur, Ahmedabad</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
            <?= csrfField() ?>
            <div class="form-group">
                <label for="email">Admin Email</label>
                <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%; padding:0.75rem;">Log In to Dashboard</button>
        </form>

        <div style="text-align:center; margin-top:1.15rem; font-size:0.85rem;">
            <a href="<?= BASE_URL ?>/index.php" style="color:var(--ad-primary); font-weight:700;">&larr; Back to Shantilal &amp; Son's Store</a>
        </div>
    </div>
</div>
</body>
</html>
