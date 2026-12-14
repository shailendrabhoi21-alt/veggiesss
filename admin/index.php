<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);

$todaySalesRow = $pdo->query("
    SELECT
        COUNT(*) AS orders_today,
        COALESCE(SUM(total_amount), 0) AS revenue_today
    FROM orders
    WHERE DATE(created_at) = CURDATE()
      AND order_status != 'Cancelled'
")->fetch();

$totalRevenueRow = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(total_amount), 0) AS total_revenue
    FROM orders
    WHERE order_status != 'Cancelled'
")->fetch();

$activeProductsForStock = $pdo->query("
    SELECT id, unit_type, price_per_kg, price_500g, price_per_piece, piece_weight_kg, stock_qty, low_stock_threshold
    FROM products
    WHERE is_active = 1
")->fetchAll();
$totalProducts = count($activeProductsForStock);
$outOfStockCount = 0;
foreach ($activeProductsForStock as $ap) {
    if (isProductOutOfStock($ap)) {
        $outOfStockCount++;
    }
}

$recentOrders = $pdo->query("
    SELECT * FROM orders
    ORDER BY created_at DESC
    LIMIT 8
")->fetchAll();

$lowStockProducts = $pdo->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1 AND p.stock_qty <= p.low_stock_threshold
    ORDER BY p.stock_qty ASC
    LIMIT 10
")->fetchAll();

$dailySales = $pdo->query("
    SELECT DATE(created_at) AS sale_date,
           COUNT(*) AS order_count,
           COALESCE(SUM(total_amount), 0) AS day_revenue
    FROM orders
    WHERE order_status != 'Cancelled'
    GROUP BY DATE(created_at)
    ORDER BY sale_date DESC
    LIMIT 7
")->fetchAll();

$adminTitle = "Dashboard — Shantilal & Son's Admin";
$adminHeading = 'Store Overview & Daily Sales';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Today's Sales</div>
        <div class="kpi-value"><?= formatINR((float)$todaySalesRow['revenue_today']) ?></div>
        <div class="kpi-sub"><?= (int)$todaySalesRow['orders_today'] ?> non-cancelled orders today</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Revenue</div>
        <div class="kpi-value"><?= formatINR((float)$totalRevenueRow['total_revenue']) ?></div>
        <div class="kpi-sub"><?= (int)$totalRevenueRow['total_orders'] ?> non-cancelled orders</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Active Vegetables</div>
        <div class="kpi-value"><?= $totalProducts ?></div>
        <div class="kpi-sub">Vastrapur, Ahmedabad catalog</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Stock Alerts</div>
        <div class="kpi-value"><?= $outOfStockCount ?> <span style="font-size:0.95rem; font-weight:600; color:var(--ad-red);">Out of Stock</span></div>
        <div class="kpi-sub"><?= count($lowStockProducts) ?> items low or empty</div>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head">
            <h2>Recent Customer Orders</h2>
            <a href="<?= BASE_URL ?>/admin/orders.php" class="btn btn-outline btn-sm">View All Orders</a>
        </div>
        <div class="table-wrap">
            <table class="ad-table ad-mobile-cards">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer &amp; Phone</th>
                        <th>Slot &amp; Payment</th>
                        <th>Status</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentOrders)): ?>
                        <tr><td colspan="5" style="color:var(--ad-muted);">No orders placed yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentOrders as $o): ?>
                            <?php
                            $cleanMob = preg_replace('/\D+/', '', (string)$o['customer_mobile']);
                            $stVal = (string)($o['order_status'] ?? 'Pending');
                            ?>
                            <tr>
                                <td class="ad-cell-primary" data-label="Order #">
                                    <a href="<?= BASE_URL ?>/admin/order_detail.php?id=<?= (int)$o['id'] ?>" style="color:var(--ad-primary); font-weight:700;">
                                        <?= e($o['order_number']) ?>
                                    </a>
                                </td>
                                <td data-label="Customer &amp; Phone">
                                    <strong><?= e($o['customer_name']) ?></strong>
                                    <div style="font-size:0.78rem;">
                                        <a href="tel:+91<?= e($cleanMob) ?>" style="color:var(--ad-primary);">📞 <?= e($o['customer_mobile']) ?></a>
                                    </div>
                                </td>
                                <td data-label="Slot &amp; Payment" style="font-size:0.8rem;">
                                    <div><?= $o['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?></div>
                                    <?php if (!empty($o['requested_delivery_date'])): ?>
                                        <span style="color:var(--ad-muted);">
                                            <?= e(date('d M', strtotime($o['requested_delivery_date']))) ?>
                                            <?= !empty($o['requested_delivery_time']) ? e(date('h:i A', strtotime($o['requested_delivery_time']))) : '' ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Status"><span class="badge <?= e(adminOrderStatusBadgeClass($stVal)) ?>"><?= e($stVal) ?></span></td>
                                <td data-label="Total"><strong><?= formatINR((float)$o['total_amount']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Stock Alerts (Out / Low Stock)</h2>
            <a href="<?= BASE_URL ?>/admin/daily_updates.php" class="btn btn-primary btn-sm">Update Stock</a>
        </div>
        <div class="table-wrap">
            <table class="ad-table ad-mobile-cards">
                <thead>
                    <tr>
                        <th>Vegetable</th>
                        <th>Category</th>
                        <th>Stock</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($lowStockProducts)): ?>
                        <tr><td colspan="4" style="color:var(--ad-muted);">All vegetables are well stocked!</td></tr>
                    <?php else: ?>
                        <?php foreach ($lowStockProducts as $lp): ?>
                            <?php $qty = (float)$lp['stock_qty']; $unit = $lp['unit_type'] === 'piece' ? 'pcs' : 'kg'; ?>
                            <tr>
                                <td class="ad-cell-primary" data-label="Vegetable"><strong><?= e($lp['name']) ?></strong></td>
                                <td data-label="Category"><?= e($lp['category_name']) ?></td>
                                <td data-label="Stock"><?= e(formatQty($qty)) ?> <?= $unit ?></td>
                                <td data-label="Status">
                                    <?php if (isProductOutOfStock($lp)): ?>
                                        <span class="badge badge-red">Out of Stock</span>
                                    <?php else: ?>
                                        <span class="badge badge-amber">Low Stock</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Daily Sales Summary (Last 7 Active Days)</h2>
        <a href="<?= BASE_URL ?>/admin/daily_updates.php" class="btn btn-ghost btn-sm">Update Daily Prices</a>
    </div>
    <div class="table-wrap">
        <table class="ad-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Orders Count</th>
                    <th>Daily Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dailySales)): ?>
                    <tr><td colspan="3" style="color:var(--ad-muted);">No orders recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($dailySales as $ds): ?>
                        <tr>
                            <td><strong><?= e(date('d M Y (D)', strtotime($ds['sale_date']))) ?></strong></td>
                            <td><?= (int)$ds['order_count'] ?></td>
                            <td><strong><?= formatINR((float)$ds['day_revenue']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
