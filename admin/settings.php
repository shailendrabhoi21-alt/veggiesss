<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

$settings = getSettings(true);
$errors = [];

$textKeys = [
    'store_name',
    'business_type',
    'store_tagline',
    'shop_description',
    'store_phone',
    'alternate_phone',
    'store_email',
    'whatsapp_number',
    'shop_number',
    'building_name',
    'road_name',
    'landmark_1',
    'landmark_2',
    'opposite_landmark',
    'area',
    'city',
    'state',
    'pincode',
    'country',
    'store_address',
    'google_maps_url',
    'google_maps_embed_url',
    'delivery_charge',
    'free_delivery_above',
    'min_lead_hours',
    'service_areas',
    'upi_id',
    'upi_merchant_name',
];

$toggleKeys = [
    'show_phone',
    'show_email',
    'show_address',
    'show_whatsapp',
    'show_location_button',
];

$form = $settings;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    foreach ($textKeys as $k) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    foreach ($toggleKeys as $tk) {
        $form[$tk] = isset($_POST[$tk]) ? '1' : '0';
    }

    // Validation
    if (strlen($form['store_name']) < 2) {
        $errors['store_name'] = 'Shop Name is required (at least 2 characters).';
    }
    if (strlen($form['business_type']) < 2) {
        $errors['business_type'] = 'Business Type is required.';
    }

    $primaryDigits = preg_replace('/\D+/', '', $form['store_phone']);
    if ($primaryDigits === '' || strlen($primaryDigits) < 10 || strlen($primaryDigits) > 13) {
        $errors['store_phone'] = 'Enter a valid Primary Mobile Number (10-digit Indian mobile or with +91).';
    }

    if ($form['alternate_phone'] !== '') {
        $altDigits = preg_replace('/\D+/', '', $form['alternate_phone']);
        if (strlen($altDigits) < 10 || strlen($altDigits) > 13) {
            $errors['alternate_phone'] = 'Alternate Mobile Number must be 10–13 digits.';
        }
    }

    if (!filter_var($form['store_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['store_email'] = 'Please enter a valid Gmail / Business Email address.';
    }

    if ($form['whatsapp_number'] !== '') {
        $waDigits = preg_replace('/\D+/', '', $form['whatsapp_number']);
        if (strlen($waDigits) === 10) {
            $waDigits = '91' . $waDigits;
        }
        if (strlen($waDigits) < 10 || strlen($waDigits) > 15) {
            $errors['whatsapp_number'] = 'WhatsApp Number must be a valid 10-digit Indian mobile or include country code (e.g. 919898150223).';
        } else {
            $form['whatsapp_number'] = $waDigits;
        }
    }

    if ($form['pincode'] === '' || !preg_match('/^\d{6}$/', $form['pincode'])) {
        $errors['pincode'] = 'PIN Code must be 6 digits.';
    }
    if ($form['area'] === '' || $form['city'] === '' || $form['state'] === '' || $form['country'] === '') {
        $errors['store_address'] = 'Area, City, State, and Country are required.';
    }

    if ($form['store_address'] === '') {
        $form['store_address'] = composeFullShopAddress($form);
    }
    if (strlen($form['store_address']) < 10) {
        $errors['store_address'] = 'Please provide a complete shop address.';
    }

    if ($form['google_maps_url'] !== '' && !isValidGoogleMapsUrl($form['google_maps_url'])) {
        $errors['google_maps_url'] = 'Google Maps Direct URL must be a valid http:// or https:// link.';
    }
    if ($form['google_maps_embed_url'] !== '' && !isValidGoogleMapsEmbedUrl($form['google_maps_embed_url'])) {
        $errors['google_maps_embed_url'] = 'Google Maps Embed URL must be a valid https:// Google Maps URL.';
    }

    if (empty($errors)) {
        $form['delivery_charge'] = number_format(max(0, (float)$form['delivery_charge']), 2, '.', '');
        $form['free_delivery_above'] = number_format(max(0, (float)$form['free_delivery_above']), 2, '.', '');
        $form['min_lead_hours'] = (string)max(2.0, min(24.0, (float)$form['min_lead_hours']));

        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('
                INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ');
            foreach ($textKeys as $k) {
                $upd->execute([$k, $form[$k]]);
            }
            foreach ($toggleKeys as $tk) {
                $upd->execute([$tk, $form[$tk]]);
            }
            $upd->execute(['store_settings_v2', '1']);
            $pdo->commit();

            setFlash('success', 'Store Settings updated successfully! All customer pages now reflect the latest information.');
            redirect(BASE_URL . '/admin/settings.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['general'] = 'Failed to save settings: ' . $e->getMessage();
        }
    }
}

$mapsActive = ($form['show_location_button'] ?? '1') === '1' && isValidGoogleMapsUrl($form['google_maps_url'] ?? '');

$adminTitle = "Store Settings — Shantilal & Son's Admin";
$adminHeading = 'Store Settings & Business Information';
require __DIR__ . '/includes/layout_top.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <strong>Please fix the following validation errors:</strong>
        <ul style="margin:0.4rem 0 0 1.2rem; padding:0;">
            <?php foreach ($errors as $msg): ?>
                <li><?= e($msg) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" id="storeSettingsForm" novalidate>
    <?= csrfField() ?>

    <!-- A. Business Information -->
    <div class="panel">
        <div class="panel-head">
            <h2>🏪 A. Business Information</h2>
            <span class="badge badge-green">Active Store Profile</span>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="store_name">Shop Name *</label>
                <input type="text" id="store_name" name="store_name" class="form-control"
                       value="<?= e($form['store_name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="business_type">Business Type *</label>
                <input type="text" id="business_type" name="business_type" class="form-control"
                       value="<?= e($form['business_type'] ?? 'Fresh Vegetable Shop') ?>" required>
            </div>
            <div class="form-group">
                <label for="store_tagline">Tagline</label>
                <input type="text" id="store_tagline" name="store_tagline" class="form-control"
                       value="<?= e($form['store_tagline'] ?? 'Fresh Sabzi, Fresh Life') ?>">
            </div>
            <div class="form-group">
                <label>Business Logo (Active S&amp;S Leaf Emblem)</label>
                <div style="display:flex; align-items:center; gap:0.75rem; padding:0.45rem 0.75rem; border:1px solid var(--ad-border); border-radius:8px; background:#f8fafc;">
                    <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="S&amp;S Logo" style="width:36px; height:36px; border-radius:9px;">
                    <span style="font-size:0.82rem; color:var(--ad-muted);">
                        Original <code>images/logo-shantilal.svg</code> preserved across storefront &amp; admin.
                    </span>
                </div>
            </div>
            <div class="form-group full">
                <label for="shop_description">Shop Description</label>
                <textarea id="shop_description" name="shop_description" rows="2" class="form-control"><?= e($form['shop_description'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <!-- B. Contact Information -->
    <div class="panel">
        <div class="panel-head"><h2>📞 B. Contact Information</h2></div>
        <div class="form-grid">
            <div class="form-group">
                <label for="store_phone">Primary Mobile Number *</label>
                <input type="tel" id="store_phone" name="store_phone" class="form-control"
                       placeholder="9898150223" value="<?= e($form['store_phone'] ?? '') ?>" required>
                <small style="color:var(--ad-muted);">Used for clickable <code>tel:</code> links on customer website.</small>
            </div>
            <div class="form-group">
                <label for="alternate_phone">Alternate Mobile Number (Optional)</label>
                <input type="tel" id="alternate_phone" name="alternate_phone" class="form-control"
                       placeholder="Optional secondary contact" value="<?= e($form['alternate_phone'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="store_email">Gmail / Business Email *</label>
                <input type="email" id="store_email" name="store_email" class="form-control"
                       placeholder="shantilalsveggies@gmail.com" value="<?= e($form['store_email'] ?? '') ?>" required>
                <small style="color:var(--ad-muted);">Used for clickable <code>mailto:</code> links on customer website.</small>
            </div>
            <div class="form-group">
                <label for="whatsapp_number">WhatsApp Number (Optional, with 91 country code)</label>
                <input type="text" id="whatsapp_number" name="whatsapp_number" class="form-control"
                       placeholder="919898150223" value="<?= e($form['whatsapp_number'] ?? '') ?>">
                <small style="color:var(--ad-muted);">Leave empty to disable WhatsApp chat/order buttons.</small>
            </div>
        </div>
    </div>

    <!-- C. Shop Address -->
    <div class="panel">
        <div class="panel-head">
            <h2>📍 C. Shop Address</h2>
            <button type="button" id="autoComposeAddrBtn" class="btn btn-outline btn-sm">↻ Auto-Generate Complete Address</button>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label for="shop_number">Shop Number</label>
                <input type="text" id="shop_number" name="shop_number" class="form-control js-addr-part" value="<?= e($form['shop_number'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="building_name">Building / Complex Name</label>
                <input type="text" id="building_name" name="building_name" class="form-control js-addr-part" value="<?= e($form['building_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="road_name">Road / Street Name</label>
                <input type="text" id="road_name" name="road_name" class="form-control js-addr-part" value="<?= e($form['road_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="landmark_1">Nearby Landmark 1</label>
                <input type="text" id="landmark_1" name="landmark_1" class="form-control js-addr-part" value="<?= e($form['landmark_1'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="landmark_2">Nearby Landmark 2</label>
                <input type="text" id="landmark_2" name="landmark_2" class="form-control js-addr-part" value="<?= e($form['landmark_2'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="opposite_landmark">Opposite Landmark</label>
                <input type="text" id="opposite_landmark" name="opposite_landmark" class="form-control js-addr-part" value="<?= e($form['opposite_landmark'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label for="area">Area *</label>
                <input type="text" id="area" name="area" class="form-control js-addr-part" value="<?= e($form['area'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="city">City *</label>
                <input type="text" id="city" name="city" class="form-control js-addr-part" value="<?= e($form['city'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="state">State *</label>
                <input type="text" id="state" name="state" class="form-control js-addr-part" value="<?= e($form['state'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="pincode">PIN Code (6 digits) *</label>
                <input type="text" id="pincode" name="pincode" maxlength="6" class="form-control js-addr-part" value="<?= e($form['pincode'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="country">Country *</label>
                <input type="text" id="country" name="country" class="form-control js-addr-part" value="<?= e($form['country'] ?? 'India') ?>" required>
            </div>
            <div class="form-group full">
                <label for="store_address">Complete Address (Displayed on Customer Website) *</label>
                <textarea id="store_address" name="store_address" rows="2" class="form-control" required><?= e($form['store_address'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <!-- D. Google Maps Settings -->
    <div class="panel">
        <div class="panel-head">
            <h2>🗺️ D. Google Maps Settings</h2>
            <span class="badge <?= $mapsActive ? 'badge-green' : 'badge-amber' ?>">
                <?= $mapsActive ? 'Location Button Active' : 'Location Button Inactive (No Valid URL)' ?>
            </span>
        </div>
        <div class="form-grid">
            <div class="form-group full">
                <label for="google_maps_url">Google Maps Direct URL (Optional)</label>
                <input type="url" id="google_maps_url" name="google_maps_url" class="form-control"
                       placeholder="https://maps.google.com/?q=..." value="<?= e($form['google_maps_url'] ?? '') ?>">
                <small style="color:var(--ad-muted);">
                    Leave empty if not ready. Until a valid Google Maps link is saved, no navigation button will be shown to customers.
                </small>
            </div>
            <div class="form-group full">
                <label for="google_maps_embed_url">Optional Google Maps Embed URL (iframe src)</label>
                <input type="url" id="google_maps_embed_url" name="google_maps_embed_url" class="form-control"
                       placeholder="https://www.google.com/maps/embed?pb=..." value="<?= e($form['google_maps_embed_url'] ?? '') ?>">
            </div>
        </div>
    </div>

    <!-- E. Business Display Settings -->
    <div class="panel">
        <div class="panel-head"><h2>👁️ E. Business Display Settings</h2></div>
        <p style="font-size:0.86rem; color:var(--ad-muted); margin-top:0;">
            Control which contact and location elements appear on the customer website.
        </p>
        <div class="settings-toggle-grid">
            <label class="settings-toggle-card">
                <input type="checkbox" name="show_phone" value="1" <?= ($form['show_phone'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Show Phone Number</strong><small>Displays clickable <code>tel:</code> phone links</small></span>
            </label>
            <label class="settings-toggle-card">
                <input type="checkbox" name="show_email" value="1" <?= ($form['show_email'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Show Email</strong><small>Displays clickable <code>mailto:</code> Gmail link</small></span>
            </label>
            <label class="settings-toggle-card">
                <input type="checkbox" name="show_address" value="1" <?= ($form['show_address'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Show Address</strong><small>Displays complete Vastrapur shop address</small></span>
            </label>
            <label class="settings-toggle-card">
                <input type="checkbox" name="show_whatsapp" value="1" <?= ($form['show_whatsapp'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Show WhatsApp</strong><small>Shows WhatsApp support &amp; ordering buttons</small></span>
            </label>
            <label class="settings-toggle-card">
                <input type="checkbox" name="show_location_button" value="1" <?= ($form['show_location_button'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Show Location Button</strong><small>Only activates when Google Maps URL is set</small></span>
            </label>
        </div>
    </div>

    <!-- F. Delivery, Service Area & UPI Settings (Preserved) -->
    <div class="panel">
        <div class="panel-head"><h2>🚚 F. Delivery, 10 km Service Areas &amp; UPI Settings</h2></div>
        <div class="form-grid">
            <div class="form-group">
                <label for="delivery_charge">Home Delivery Charge (₹)</label>
                <input type="number" step="0.01" min="0" id="delivery_charge" name="delivery_charge" class="form-control"
                       value="<?= e($form['delivery_charge'] ?? '30.00') ?>" required>
            </div>
            <div class="form-group">
                <label for="free_delivery_above">Free Home Delivery Above (₹) — 0 to disable</label>
                <input type="number" step="0.01" min="0" id="free_delivery_above" name="free_delivery_above" class="form-control"
                       value="<?= e($form['free_delivery_above'] ?? '499.00') ?>" required>
            </div>
            <div class="form-group">
                <label for="min_lead_hours">Minimum Order Lead Time (Hours, min 2 hrs)</label>
                <input type="number" step="0.5" min="2" max="24" id="min_lead_hours" name="min_lead_hours" class="form-control"
                       value="<?= e($form['min_lead_hours'] ?? '2.5') ?>" required>
            </div>
            <div class="form-group">
                <label for="upi_id">Shop UPI ID (for UPI Payment Option)</label>
                <input type="text" id="upi_id" name="upi_id" class="form-control"
                       value="<?= e($form['upi_id'] ?? 'shantilalsons@upi') ?>">
            </div>
            <div class="form-group">
                <label for="upi_merchant_name">UPI Merchant Display Name</label>
                <input type="text" id="upi_merchant_name" name="upi_merchant_name" class="form-control"
                       value="<?= e($form['upi_merchant_name'] ?? "Shantilal & Son's") ?>">
            </div>
            <div class="form-group full">
                <label for="service_areas">Eligible Areas within ~10 km of Vastrapur (comma or new-line separated)</label>
                <textarea id="service_areas" name="service_areas" rows="4" class="form-control" required><?= e($form['service_areas'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="settings-action-bar">
        <button type="submit" class="btn btn-primary">💾 Save Changes</button>
        <a href="<?= BASE_URL ?>/admin/settings.php" id="cancelSettingsBtn" class="btn btn-ghost">✕ Cancel Changes</a>
    </div>
</form>

<script>
(function () {
    const form = document.getElementById('storeSettingsForm');
    const cancelBtn = document.getElementById('cancelSettingsBtn');
    const autoBtn = document.getElementById('autoComposeAddrBtn');
    let isDirty = false;
    let isSubmitting = false;

    if (form) {
        form.querySelectorAll('input, textarea, select').forEach((el) => {
            el.addEventListener('input', () => { isDirty = true; });
            el.addEventListener('change', () => { isDirty = true; });
        });
        form.addEventListener('submit', () => { isSubmitting = true; });
    }

    if (cancelBtn) {
        cancelBtn.addEventListener('click', (e) => {
            if (isDirty && !confirm('You have unsaved changes. Are you sure you want to discard them?')) {
                e.preventDefault();
            } else {
                isDirty = false;
            }
        });
    }

    window.addEventListener('beforeunload', (e) => {
        if (isDirty && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    if (autoBtn) {
        autoBtn.addEventListener('click', () => {
            const val = (id) => (document.getElementById(id)?.value || '').trim();
            const parts = [];
            if (val('shop_number')) parts.push(val('shop_number'));
            if (val('building_name')) parts.push(val('building_name'));
            if (val('road_name')) parts.push(val('road_name'));
            const lm = [val('landmark_1'), val('landmark_2')].filter(Boolean);
            if (lm.length) parts.push('Near ' + lm.join(' & '));
            if (val('opposite_landmark')) parts.push('Opposite ' + val('opposite_landmark'));
            if (val('area')) parts.push(val('area'));
            if (val('city')) parts.push(val('city'));
            const st = val('state');
            const pin = val('pincode');
            if (st && pin) parts.push(st + ' – ' + pin);
            else if (st) parts.push(st);
            else if (pin) parts.push(pin);
            if (val('country')) parts.push(val('country'));

            const addrField = document.getElementById('store_address');
            if (addrField && parts.length) {
                addrField.value = parts.join(', ') + '.';
                isDirty = true;
            }
        });
    }
})();
</script>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
