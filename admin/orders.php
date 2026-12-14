<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);
$settings = getSettings();

$allowedStatuses = getAllowedOrderStatuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    requireCsrf();
    $orderId = (int)($_POST['order_id'] ?? 0);
    $newStatus = (string)($_POST['order_status'] ?? '');
    $res = updateOrderStatusWithStock($pdo, $orderId, $newStatus);
    setFlash($res['ok'] ? 'success' : 'error', $res['message']);

    $qs = [];
    if (!empty($_GET['status'])) $qs['status'] = $_GET['status'];
    if (!empty($_GET['delivery_type'])) $qs['delivery_type'] = $_GET['delivery_type'];
    if (!empty($_GET['q'])) $qs['q'] = $_GET['q'];
    $suffix = !empty($qs) ? ('?' . http_build_query($qs)) : '';
    redirect(BASE_URL . '/admin/orders.php' . $suffix);
}

$search = trim((string)($_GET['q'] ?? ''));
$deliveryFilter = trim((string)($_GET['delivery_type'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = 'order_status = ?';
    $params[] = $statusFilter;
}
if (in_array($deliveryFilter, ['home_delivery', 'shop_pickup'], true)) {
    $where[] = 'delivery_type = ?';
    $params[] = $deliveryFilter;
}
if ($search !== '') {
    $where[] = '(order_number LIKE ? OR customer_name LIKE ? OR customer_mobile LIKE ? OR area_locality LIKE ? OR delivery_address LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$stmt = $pdo->prepare('SELECT * FROM orders WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC');
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Fetch vegetable order items for all displayed orders in a single query
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(fn($o) => (int)$o['id'], $orders);
    $ph = implode(',', array_fill(0, count($orderIds), '?'));
    $itStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($ph) ORDER BY id ASC");
    $itStmt->execute($orderIds);
    foreach ($itStmt->fetchAll() as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}

$adminTitle = "Customer Orders — Shantilal & Son's Admin";
$adminHeading = 'Customer Orders';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="panel">
    <form method="get" class="ad-filter-bar">
        <input type="text" name="q" value="<?= e($search) ?>" class="form-control ad-filter-search"
               placeholder="Search order #, name, mobile, area...">
        <select name="status" class="form-control ad-filter-select" onchange="this.form.submit()">
            <option value="">All Order Statuses</option>
            <?php foreach ($allowedStatuses as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="delivery_type" class="form-control ad-filter-select" onchange="this.form.submit()">
            <option value="">All Fulfillment Types</option>
            <option value="home_delivery" <?= $deliveryFilter === 'home_delivery' ? 'selected' : '' ?>>🚚 Home Delivery</option>
            <option value="shop_pickup" <?= $deliveryFilter === 'shop_pickup' ? 'selected' : '' ?>>🏪 Shop Pickup</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <?php if ($statusFilter !== '' || $deliveryFilter !== '' || $search !== ''): ?>
            <a href="<?= BASE_URL ?>/admin/orders.php" class="btn btn-ghost btn-sm">Reset</a>
        <?php endif; ?>
    </form>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>All Customer Orders (<?= count($orders) ?>)</h2>
    </div>
    <div class="table-wrap">
        <table class="ad-table ad-mobile-cards">
            <thead>
                <tr>
                    <th>Order # &amp; Date</th>
                    <th>Customer &amp; Contact</th>
                    <th>Address &amp; Area</th>
                    <th>Vegetables Ordered</th>
                    <th>Requested Delivery Time</th>
                    <th>Payment &amp; Total</th>
                    <th>Order Status</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="8" style="color:var(--ad-muted);">No matching orders found.</td></tr>
                <?php else: ?>
                    <?php foreach ($orders as $o): ?>
                        <?php
                        $oid = (int)$o['id'];
                        $orderItems = $itemsByOrder[$oid] ?? [];
                        $isPickup = ($o['delivery_type'] ?? '') === 'shop_pickup'
                            || str_starts_with((string)$o['delivery_address'], 'SHOP PICKUP');
                        $cleanCustMobile = preg_replace('/\D+/', '', (string)$o['customer_mobile']);
                        $waCustNum = strlen($cleanCustMobile) === 10 ? '91' . $cleanCustMobile : $cleanCustMobile;
                        $custWaMsg = "Namaste {$o['customer_name']}, contacting you from Shantilal & Son's (Vastrapur) regarding your vegetable order #{$o['order_number']}.";
                        ?>
                        <tr>
                            <td class="ad-cell-primary" data-label="Order #">
                                <strong><?= e($o['order_number']) ?></strong>
                                <div style="font-size:0.76rem; color:var(--ad-muted);">
                                    <?= e(date('d M Y, h:i A', strtotime($o['created_at']))) ?>
                                </div>
                                <div style="margin-top:0.25rem;">
                                    <span class="badge <?= $isPickup ? 'badge-green' : 'badge-blue' ?>">
                                        <?= $isPickup ? '🏪 Shop Pickup' : '🚚 Home Delivery' ?>
                                    </span>
                                </div>
                            </td>
                            <td data-label="Customer &amp; Contact">
                                <strong><?= e($o['customer_name']) ?></strong>
                                <div style="margin:0.25rem 0;">
                                    <a href="tel:+91<?= e($cleanCustMobile) ?>" style="color:var(--ad-primary); font-weight:700;">
                                        📞 <?= e($o['customer_mobile']) ?>
                                    </a>
                                </div>
                                <a href="https://wa.me/<?= e($waCustNum) ?>?text=<?= rawurlencode($custWaMsg) ?>"
                                   target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                                    💬 WhatsApp
                                </a>
                            </td>
                            <td class="ad-order-address" data-label="Address &amp; Area">
                                <?php if (!empty($o['area_locality'])): ?>
                                    <div><strong>Area:</strong> <?= e($o['area_locality']) ?></div>
                                <?php endif; ?>
                                <div><?= e($o['delivery_address']) ?>, <?= e($o['delivery_city']) ?> <?= $o['delivery_pincode'] ? '- ' . e($o['delivery_pincode']) : '' ?></div>
                                <?php if (!$isPickup): ?>
                                    <div style="margin-top:0.25rem;">
                                        <?php if ((int)($o['service_area_verified'] ?? 0) === 1): ?>
                                            <span class="badge badge-green">✓ Address Verified</span>
                                        <?php else: ?>
                                            <span class="badge badge-amber">Verify Address</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="ad-order-items" data-label="Vegetables Ordered">
                                <?php foreach ($orderItems as $it): ?>
                                    <div>
                                        • <strong><?= e($it['product_name']) ?></strong>
                                        (<?= e($it['unit_label']) ?> &times; <?= (int)$it['quantity'] ?>)
                                        = <?= formatINR((float)$it['line_total']) ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td data-label="Requested Delivery Time" style="font-size:0.85rem;">
                                <?php if (!empty($o['requested_delivery_date'])): ?>
                                    <strong><?= e(date('d M Y', strtotime($o['requested_delivery_date']))) ?></strong>
                                    <div><?= !empty($o['requested_delivery_time']) ? e(date('h:i A', strtotime($o['requested_delivery_time']))) : '-' ?></div>
                                <?php else: ?>
                                    <span style="color:var(--ad-muted);">Not specified</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Payment &amp; Total">
                                <div><strong><?= formatINR((float)$o['total_amount']) ?></strong></div>
                                <div style="font-size:0.8rem; color:var(--ad-muted);">
                                    <?= $o['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?>
                                </div>
                            </td>
                            <td data-label="Order Status">
                                <?php $stVal = (string)($o['order_status'] ?? 'Pending'); ?>
                                <div style="margin-bottom:0.4rem;">
                                    <span class="badge <?= e(adminOrderStatusBadgeClass($stVal)) ?>">
                                        <?= e($stVal) ?>
                                    </span>
                                </div>
                                <form method="post" class="ad-status-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <select name="order_status" class="form-control ad-status-select">
                                        <?php foreach ($allowedStatuses as $st): ?>
                                            <option value="<?= e($st) ?>" <?= $stVal === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-outline btn-sm">Save</button>
                                </form>
                            </td>
                            <td data-label="Details">
                                <a href="<?= BASE_URL ?>/admin/order_detail.php?id=<?= $oid ?>" class="btn btn-primary btn-sm">
                                    View Details
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
