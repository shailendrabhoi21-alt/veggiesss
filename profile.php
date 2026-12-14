<?php
require_once __DIR__ . '/config/app.php';
$customer = requireCustomerLogin(BASE_URL . '/profile.php');
$pdo = getDB();

$errors = [];
$form = $customer;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $form['full_name']    = trim((string)($_POST['full_name'] ?? ''));
    $form['mobile']       = trim((string)($_POST['mobile'] ?? ''));
    $form['address_line'] = trim((string)($_POST['address_line'] ?? ''));
    $form['landmark']     = trim((string)($_POST['landmark'] ?? ''));
    $form['city']         = trim((string)($_POST['city'] ?? ''));
    $form['pincode']      = trim((string)($_POST['pincode'] ?? ''));

    if (strlen($form['full_name']) < 2) {
        $errors['full_name'] = 'Full name is required.';
    }
    $normalizedMobile = normalizeIndianMobile($form['mobile']);
    if ($normalizedMobile === null) {
        $errors['mobile'] = 'Enter a valid 10-digit Indian mobile number.';
    }
    if ($form['pincode'] !== '' && !preg_match('/^\d{6}$/', $form['pincode'])) {
        $errors['pincode'] = 'Pincode must be 6 digits.';
    }

    if (empty($errors)) {
        $dup = $pdo->prepare('SELECT id FROM customers WHERE mobile = ? AND id != ?');
        $dup->execute([$normalizedMobile, (int)$customer['id']]);
        if ($dup->fetch()) {
            $errors['mobile'] = 'Another account already uses this mobile number.';
        } else {
            $upd = $pdo->prepare('
                UPDATE customers
                SET full_name = ?, mobile = ?, address_line = ?, landmark = ?, city = ?, pincode = ?
                WHERE id = ?
            ');
            $upd->execute([
                $form['full_name'],
                $normalizedMobile,
                $form['address_line'] ?: null,
                $form['landmark'] ?: null,
                $form['city'] ?: null,
                $form['pincode'] ?: null,
                (int)$customer['id'],
            ]);
            $_SESSION['customer_name'] = $form['full_name'];
            setFlash('success', 'Profile & delivery address updated.');
            redirect(BASE_URL . '/profile.php');
        }
    }
}

$pageTitle = "My Profile — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width: 680px;">
        <div class="card">
            <h2 style="margin-top:0;">My Account &amp; Saved Delivery Address</h2>
            <p style="color:var(--gray-600);">Registered Email: <strong><?= e($customer['email']) ?></strong></p>

            <form method="post" novalidate>
                <?= csrfField() ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($form['full_name']) ?>" required>
                        <?php if (!empty($errors['full_name'])): ?><span class="form-error"><?= e($errors['full_name']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="mobile">Mobile Number *</label>
                        <input type="tel" id="mobile" name="mobile" class="form-control" value="<?= e($form['mobile']) ?>" required>
                        <?php if (!empty($errors['mobile'])): ?><span class="form-error"><?= e($errors['mobile']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group full">
                        <label for="address_line">Delivery Address</label>
                        <input type="text" id="address_line" name="address_line" class="form-control" value="<?= e($form['address_line']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="landmark">Landmark</label>
                        <input type="text" id="landmark" name="landmark" class="form-control" value="<?= e($form['landmark']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" id="city" name="city" class="form-control" value="<?= e($form['city']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="pincode">Pincode</label>
                        <input type="text" id="pincode" name="pincode" class="form-control" maxlength="6" value="<?= e($form['pincode']) ?>">
                        <?php if (!empty($errors['pincode'])): ?><span class="form-error"><?= e($errors['pincode']) ?></span><?php endif; ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </form>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
