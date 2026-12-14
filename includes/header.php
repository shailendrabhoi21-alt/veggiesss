<?php
require_once __DIR__ . '/../config/app.php';
$settings = getSettings();
$customer = currentCustomer();
$cartSummary = getCartSummary();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$flash = getFlash();
$waEnabled = isWhatsappEnabled($settings);
$primaryTelHref = ($settings['show_phone'] ?? '1') === '1' ? formatTelHref($settings['store_phone'] ?? '') : null;
$showTopLocation = ($settings['show_address'] ?? '1') === '1'
    && ($settings['show_location_button'] ?? '1') === '1'
    && isValidGoogleMapsUrl($settings['google_maps_url'] ?? '');
$shopAreaCity = trim(($settings['area'] ?? 'Vastrapur') . ', ' . ($settings['city'] ?? 'Ahmedabad'), ', ');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($pageTitle ?? ($settings['store_name'] ?? "Shantilal & Son's") . ' — ' . ($settings['store_tagline'] ?? 'Fresh Sabzi, Fresh Life')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSETS_WEB_PATH ?>css/style.css">
    <script>
        window.FV_CONFIG = {
            baseUrl: <?= json_encode(BASE_URL) ?>,
            csrfToken: <?= json_encode(csrfToken()) ?>,
            whatsappEnabled: <?= json_encode($waEnabled) ?>,
            whatsappNumber: <?= json_encode(preg_replace('/\D+/', '', $settings['whatsapp_number'] ?? '')) ?>,
            storeName: <?= json_encode($settings['store_name'] ?? "Shantilal & Son's") ?>,
            deliveryCharge: <?= json_encode((float)($settings['delivery_charge'] ?? 30)) ?>,
            freeDeliveryAbove: <?= json_encode((float)($settings['free_delivery_above'] ?? 499)) ?>
        };
    </script>
</head>
<body>
<div class="topbar">
    <div class="container topbar-inner">
        <div>
            🌱 <?= e($shopAreaCity) ?> &bull; Home Delivery &amp; Shop Pickup &bull; Free delivery above <?= formatINR((float)($settings['free_delivery_above'] ?? 499)) ?>
        </div>
        <div class="topbar-links">
            <?php if ($primaryTelHref !== null): ?>
                <a href="<?= e($primaryTelHref) ?>">📞 <?= e($settings['store_phone']) ?></a>
            <?php endif; ?>
            <?php if ($showTopLocation): ?>
                <a href="<?= e($settings['google_maps_url']) ?>" target="_blank" rel="noopener">📍 Location</a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/index.php#contact-shop">Shop Location</a>
            <?php endif; ?>
            <?php if ($waEnabled): ?>
                <a href="<?= e(whatsappOrderUrl("Hi " . ($settings['store_name'] ?? "Shantilal & Son's") . ", I need help with an order.", $settings)) ?>" target="_blank" rel="noopener">WhatsApp Support</a>
            <?php endif; ?>
            <a href="<?= BASE_URL ?>/admin/login.php">Admin Panel</a>
        </div>
    </div>
</div>

<header class="site-header">
    <div class="container nav-wrap">
        <a href="<?= BASE_URL ?>/index.php" class="brand">
            <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="<?= e($settings['store_name'] ?? "Shantilal & Son's") ?> Logo" class="brand-logo">
            <span>
                <?= e($settings['store_name'] ?? "Shantilal & Son's") ?>
                <small><?= e($settings['store_tagline'] ?: 'Fresh Sabzi, Fresh Life') ?></small>
            </span>
        </a>

        <form action="<?= BASE_URL ?>/shop.php" method="get" class="nav-search">
            <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search tomatoes, palak, bhindi, aloo..." aria-label="Search vegetables">
            <button type="submit" aria-label="Search">🔍</button>
        </form>

        <nav class="nav-links" id="navLinks">
            <form action="<?= BASE_URL ?>/shop.php" method="get" class="mobile-nav-search">
                <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search tomatoes, palak, bhindi..." aria-label="Search vegetables on mobile">
                <button type="submit" aria-label="Search">🔍</button>
            </form>
            <a href="<?= BASE_URL ?>/index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a>
            <a href="<?= BASE_URL ?>/shop.php" class="<?= $currentPage === 'shop.php' ? 'active' : '' ?>">Shop Veggies</a>
            <a href="<?= BASE_URL ?>/index.php#contact-shop">Contact &amp; Pickup</a>
            <a href="<?= BASE_URL ?>/my_orders.php" class="<?= $currentPage === 'my_orders.php' ? 'active' : '' ?>">My Orders</a>
            <?php if ($customer): ?>
                <a href="<?= BASE_URL ?>/profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Hi, <?= e(explode(' ', $customer['full_name'])[0]) ?></a>
                <a href="<?= BASE_URL ?>/logout.php">Logout</a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/login.php" class="<?= $currentPage === 'login.php' ? 'active' : '' ?>">Login</a>
                <a href="<?= BASE_URL ?>/register.php" class="<?= $currentPage === 'register.php' ? 'active' : '' ?>">Register</a>
            <?php endif; ?>
        </nav>

        <div class="nav-actions">
            <button type="button" class="cart-trigger" id="openCartDrawer" aria-label="Open shopping cart">
                🛒 <span class="cart-label">Cart</span>
                <span class="cart-badge" id="headerCartBadge"><?= (int)$cartSummary['item_count'] ?></span>
            </button>
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle Menu" aria-expanded="false" aria-controls="navLinks">☰</button>
        </div>
    </div>
</header>

<main>
<?php if ($flash): ?>
    <div class="container" style="margin-top: 1.25rem;">
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    </div>
<?php endif; ?>
