<?php
$adminPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($adminTitle ?? "Admin Dashboard — Shantilal & Son's") ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= ASSETS_WEB_PATH ?>css/admin.css">
</head>
<body>
<div class="admin-backdrop" id="adminBackdrop"></div>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar" aria-hidden="false">
        <div class="admin-brand">
            <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="Shantilal &amp; Son's" style="width:38px; height:38px; border-radius:10px; flex-shrink:0;">
            <div style="flex:1; min-width:0;">
                <strong>Shantilal &amp; Son's</strong>
                <small>Fresh Sabzi, Fresh Life</small>
            </div>
            <button type="button" class="admin-close-btn" id="adminCloseBtn" aria-label="Close Menu">✕</button>
        </div>

        <nav class="admin-nav">
            <a href="<?= BASE_URL ?>/admin/index.php" class="<?= $adminPage === 'index.php' ? 'active' : '' ?>">📊 Dashboard</a>
            <a href="<?= BASE_URL ?>/admin/revenue_analytics.php" class="<?= $adminPage === 'revenue_analytics.php' ? 'active' : '' ?>">📈 Revenue Analytics</a>
            <a href="<?= BASE_URL ?>/admin/products.php" class="<?= $adminPage === 'products.php' ? 'active' : '' ?>">🥕 Vegetables</a>
            <a href="<?= BASE_URL ?>/admin/daily_updates.php" class="<?= $adminPage === 'daily_updates.php' ? 'active' : '' ?>">🏷️ Daily Price &amp; Stock</a>
            <a href="<?= BASE_URL ?>/admin/categories.php" class="<?= $adminPage === 'categories.php' ? 'active' : '' ?>">📂 Categories</a>
            <a href="<?= BASE_URL ?>/admin/orders.php" class="<?= in_array($adminPage, ['orders.php', 'order_detail.php'], true) ? 'active' : '' ?>">📦 Customer Orders</a>
            <a href="<?= BASE_URL ?>/admin/customers.php" class="<?= $adminPage === 'customers.php' ? 'active' : '' ?>">👥 Customers</a>
            <a href="<?= BASE_URL ?>/admin/settings.php" class="<?= $adminPage === 'settings.php' ? 'active' : '' ?>">⚙️ Store Settings</a>
        </nav>

        <div class="admin-sidebar-foot">
            <a href="<?= BASE_URL ?>/index.php" target="_blank" class="btn btn-ghost btn-sm" style="justify-content:flex-start;">
                🌐 View Storefront
            </a>
            <a href="<?= BASE_URL ?>/admin/logout.php" class="btn btn-danger btn-sm" style="justify-content:flex-start;">
                🚪 Logout (<?= e($admin['name'] ?? 'Admin') ?>)
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div style="display:flex; align-items:center; gap:0.75rem; min-width:0;">
                <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-label="Open Admin Menu" aria-expanded="false" aria-controls="adminSidebar">☰</button>
                <h1><?= e($adminHeading ?? 'Dashboard') ?></h1>
            </div>
            <div class="admin-user-pill">
                Signed in as <strong><?= e($admin['name'] ?? 'Admin') ?></strong>
            </div>
        </header>
        <div class="admin-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
