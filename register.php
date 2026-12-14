<?php
require_once __DIR__ . '/config/app.php';

if (isCustomerLoggedIn()) {
    redirect(BASE_URL . '/index.php');
}

$errors = [];
$old = [
    'full_name'    => '',
    'email'        => '',
    'mobile'       => '',
    'address_line' => '',
    'landmark'     => '',
    'city'         => '',
    'pincode'      => '',
];

$redirectTo = trim((string)($_GET['redirect'] ?? $_POST['redirect'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $old['full_name']    = trim((string)($_POST['full_name'] ?? ''));
    $old['email']        = strtolower(trim((string)($_POST['email'] ?? '')));
    $old['mobile']       = trim((string)($_POST['mobile'] ?? ''));
    $old['address_line'] = trim((string)($_POST['address_line'] ?? ''));
    $old['landmark']     = trim((string)($_POST['landmark'] ?? ''));
    $old['city']         = trim((string)($_POST['city'] ?? ''));
    $old['pincode']      = trim((string)($_POST['pincode'] ?? ''));
    $password            = (string)($_POST['password'] ?? '');
    $confirmPassword     = (string)($_POST['confirm_password'] ?? '');

    if (strlen($old['full_name']) < 2) {
        $errors['full_name'] = 'Please enter your full name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    $normalizedMobile = normalizeIndianMobile($old['mobile']);
    if ($normalizedMobile === null) {
        $errors['mobile'] = 'Enter a valid 10-digit Indian mobile number (starts with 6-9).';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }
    if ($old['pincode'] !== '' && !preg_match('/^\d{6}$/', $old['pincode'])) {
        $errors['pincode'] = 'Pincode must be 6 digits.';
    }

    if (empty($errors)) {
        $pdo = getDB();
        $chk = $pdo->prepare('SELECT id FROM customers WHERE email = ? OR mobile = ? LIMIT 1');
        $chk->execute([$old['email'], $normalizedMobile]);
        if ($chk->fetch()) {
            $errors['email'] = 'An account with this email or mobile number already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare('
                INSERT INTO customers (full_name, email, mobile, password_hash, address_line, landmark, city, pincode)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([
                $old['full_name'],
                $old['email'],
                $normalizedMobile,
                $hash,
                $old['address_line'] ?: null,
                $old['landmark'] ?: null,
                $old['city'] ?: null,
                $old['pincode'] ?: null,
            ]);

            session_regenerate_id(true);
            $_SESSION['customer_id'] = (int)$pdo->lastInsertId();
            $_SESSION['customer_name'] = $old['full_name'];

            setFlash('success', "Welcome to Shantilal & Son's, " . $old['full_name'] . '! Your account is ready.');
            $safeTarget = ($redirectTo !== '' && str_starts_with($redirectTo, BASE_URL . '/'))
                ? $redirectTo
                : BASE_URL . '/shop.php';
            redirect($safeTarget);
        }
    }
}

$pageTitle = "Create Account — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width: 680px;">
        <div class="card">
            <h2 style="margin-top:0; color:var(--green-950);">Create Your Shantilal &amp; Son's Account</h2>
            <p style="color:var(--gray-600); margin-bottom:1.4rem;">
                Save your delivery address, track orders live, and reorder daily sabzi in seconds.
            </p>

            <form method="post" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" required>
                        <?php if (!empty($errors['full_name'])): ?><span class="form-error"><?= e($errors['full_name']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="mobile">Indian Mobile Number *</label>
                        <input type="tel" id="mobile" name="mobile" class="form-control" placeholder="e.g. 9876543210" value="<?= e($old['mobile']) ?>" required>
                        <?php if (!empty($errors['mobile'])): ?><span class="form-error"><?= e($errors['mobile']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group full">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" class="form-control" placeholder="name@example.com" value="<?= e($old['email']) ?>" required>
                        <?php if (!empty($errors['email'])): ?><span class="form-error"><?= e($errors['email']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="password">Password (min 6 chars) *</label>
                        <input type="password" id="password" name="password" class="form-control" required minlength="6">
                        <?php if (!empty($errors['password'])): ?><span class="form-error"><?= e($errors['password']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
                        <?php if (!empty($errors['confirm_password'])): ?><span class="form-error"><?= e($errors['confirm_password']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group full">
                        <label for="address_line">Default Delivery Address (Flat / House / Street)</label>
                        <input type="text" id="address_line" name="address_line" class="form-control" placeholder="Flat 302, Sunrise Residency, Vastrapur" value="<?= e($old['address_line']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" class="form-control" placeholder="Ahmedabad" value="<?= e($old['city']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="pincode">Pincode</label>
                        <input type="text" id="pincode" name="pincode" class="form-control" placeholder="380015" maxlength="6" value="<?= e($old['pincode']) ?>">
                        <?php if (!empty($errors['pincode'])): ?><span class="form-error"><?= e($errors['pincode']) ?></span><?php endif; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width:100%; margin-top:0.5rem;">
                    Create Account &rarr;
                </button>
            </form>

            <p style="text-align:center; margin-top:1.2rem; font-size:0.92rem; color:var(--gray-600);">
                Already have an account?
                <a href="<?= BASE_URL ?>/login.php<?= $redirectTo !== '' ? '?redirect=' . urlencode($redirectTo) : '' ?>"
                   style="color:var(--green-700); font-weight:700;">Log In Here</a>
            </p>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
