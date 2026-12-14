<?php
require_once __DIR__ . '/config/app.php';

if (isCustomerLoggedIn()) {
    redirect(BASE_URL . '/index.php');
}

$error = '';
$identifier = '';
$redirectTo = trim((string)($_GET['redirect'] ?? $_POST['redirect'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Please enter your email or mobile number and password.';
    } else {
        $pdo = getDB();
        $mobileNormalized = normalizeIndianMobile($identifier);
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE email = ? OR mobile = ? LIMIT 1');
        $stmt->execute([strtolower($identifier), $mobileNormalized ?? $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid login credentials. Please try again.';
        } elseif (!(int)$user['is_active']) {
            $error = 'Your account has been suspended. Please contact store support.';
        } else {
            session_regenerate_id(true);
            $_SESSION['customer_id'] = (int)$user['id'];
            $_SESSION['customer_name'] = $user['full_name'];
            setFlash('success', 'Welcome back, ' . $user['full_name'] . '!');
            $safeTarget = ($redirectTo !== '' && str_starts_with($redirectTo, BASE_URL . '/'))
                ? $redirectTo
                : BASE_URL . '/shop.php';
            redirect($safeTarget);
        }
    }
}

$pageTitle = "Customer Login — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width: 460px;">
        <div class="card">
            <h2 style="margin-top:0; color:var(--green-950);">Customer Login</h2>
            <p style="color:var(--gray-600); margin-bottom:1.25rem;">
                Sign in with your registered email or 10-digit mobile number.
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">

                <div class="form-group">
                    <label for="identifier">Email or Mobile Number</label>
                    <input type="text" id="identifier" name="identifier" class="form-control"
                           placeholder="name@example.com or 9876543210" value="<?= e($identifier) ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">Log In</button>
            </form>

            <p style="text-align:center; margin-top:1.25rem; font-size:0.92rem; color:var(--gray-600);">
                New to Shantilal &amp; Son's?
                <a href="<?= BASE_URL ?>/register.php<?= $redirectTo !== '' ? '?redirect=' . urlencode($redirectTo) : '' ?>"
                   style="color:var(--green-700); font-weight:700;">Create an Account</a>
            </p>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
