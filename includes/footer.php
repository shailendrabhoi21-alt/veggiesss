</main>

<?php require __DIR__ . '/cart_drawer.php'; ?>

<div class="toast-wrap" id="toastWrap"></div>

<?php
$waEnabled = isWhatsappEnabled($settings);
$showPhone = ($settings['show_phone'] ?? '1') === '1';
$showEmail = ($settings['show_email'] ?? '1') === '1';
$showAddress = ($settings['show_address'] ?? '1') === '1';
$showLocationBtn = $showAddress && ($settings['show_location_button'] ?? '1') === '1' && isValidGoogleMapsUrl($settings['google_maps_url'] ?? '');
$telHref = $showPhone ? formatTelHref($settings['store_phone'] ?? '') : null;
$altTelHref = $showPhone ? formatTelHref($settings['alternate_phone'] ?? '') : null;
$emailVal = trim((string)($settings['store_email'] ?? ''));
$areaCity = trim(($settings['area'] ?? 'Vastrapur') . ', ' . ($settings['city'] ?? 'Ahmedabad'), ', ');
?>

<?php if ($waEnabled): ?>
<a href="<?= e(whatsappOrderUrl("Namaste " . ($settings['store_name'] ?? "Shantilal & Son's") . "! I would like to place a vegetable order.", $settings)) ?>"
   target="_blank" rel="noopener" class="whatsapp-float" id="whatsappFloatBtn" title="Order via WhatsApp">
   <span>💬</span> <span class="wa-float-label">WhatsApp Order</span>
</a>
<?php endif; ?>

<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div style="display:flex; align-items:center; gap:0.65rem; margin-bottom:0.65rem;">
                    <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="<?= e($settings['store_name'] ?? "Shantilal & Son's") ?>" style="width:36px; height:36px; border-radius:10px;">
                    <div>
                        <h4 style="margin:0;"><?= e($settings['store_name'] ?? "Shantilal & Son's") ?></h4>
                        <span style="font-size:0.78rem; color:#86efac; font-weight:700;">
                            <?= e($settings['business_type'] ?? 'Fresh Vegetable Shop') ?> &bull; <?= e($settings['store_tagline'] ?: 'Fresh Sabzi, Fresh Life') ?>
                        </span>
                    </div>
                </div>
                <p style="font-size: 0.9rem; color: #94a3b8;">
                    <?= e($settings['shop_description'] ?: ($settings['store_tagline'] ?? 'Fresh Sabzi, Fresh Life')) ?>
                </p>
                <p style="font-size: 0.86rem; color: #86efac;">
                    Home Delivery &bull; Shop Pickup &bull; UPI &bull; Cash on Delivery
                </p>
            </div>
            <div>
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                    <li><a href="<?= BASE_URL ?>/shop.php">All Vegetables</a></li>
                    <li><a href="<?= BASE_URL ?>/cart.php">Shopping Cart</a></li>
                    <li><a href="<?= BASE_URL ?>/my_orders.php">Order History</a></li>
                </ul>
            </div>
            <div>
                <h4>Customer Care</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>/login.php">Customer Login</a></li>
                    <li><a href="<?= BASE_URL ?>/register.php">Create Account</a></li>
                    <li><a href="<?= BASE_URL ?>/profile.php">Saved Address</a></li>
                    <li><a href="<?= BASE_URL ?>/admin/login.php">Store Admin Login</a></li>
                </ul>
            </div>
            <div>
                <h4>Visit &amp; Contact</h4>
                <ul>
                    <?php if ($showAddress && !empty($settings['store_address'])): ?>
                        <li>📍 <?= e($settings['store_address']) ?></li>
                    <?php endif; ?>
                    <?php if ($showLocationBtn): ?>
                        <li>
                            <a href="<?= e($settings['google_maps_url']) ?>" target="_blank" rel="noopener" style="color:#86efac; font-weight:700;">
                                🗺️ Open Shop Location in Google Maps &rarr;
                            </a>
                        </li>
                    <?php endif; ?>
                    <li>🚚 Home Delivery &amp; 🏪 Shop Pickup</li>
                    <?php if ($telHref !== null): ?>
                        <li>
                            📞 <a href="<?= e($telHref) ?>" style="color:#e2e8f0; font-weight:600;"><?= e($settings['store_phone']) ?></a>
                            <?php if ($altTelHref !== null): ?>
                                / <a href="<?= e($altTelHref) ?>" style="color:#e2e8f0; font-weight:600;"><?= e($settings['alternate_phone']) ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endif; ?>
                    <?php if ($showEmail && $emailVal !== ''): ?>
                        <li>✉️ <a href="mailto:<?= e($emailVal) ?>" style="color:#e2e8f0; font-weight:600;"><?= e($emailVal) ?></a></li>
                    <?php endif; ?>
                    <?php if ($waEnabled): ?>
                        <li>
                            💬 <a href="<?= e(whatsappOrderUrl("Namaste " . ($settings['store_name'] ?? "Shantilal & Son's") . "!", $settings)) ?>"
                                  target="_blank" rel="noopener" style="color:#86efac; font-weight:600;">Chat on WhatsApp</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e($settings['store_name'] ?? "Shantilal & Son's") ?> &bull; <?= e($areaCity) ?>. All rights reserved.</span>
            <span><?= e($settings['store_tagline'] ?: 'Fresh Sabzi, Fresh Life') ?> &bull; Home Delivery &amp; Shop Pickup</span>
        </div>
    </div>
</footer>

<script src="<?= ASSETS_WEB_PATH ?>js/main.js"></script>
</body>
</html>
