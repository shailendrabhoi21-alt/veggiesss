<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);
$settings = getSettings();

$orderId = (int)($_GET['id'] ?? 0);
$allowedStatuses = getAllowedOrderStatuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'verify_area') {
        $verified = (int)($_POST['service_area_verified'] ?? 0) ? 1 : 0;
        $pdo->prepare('UPDATE orders SET service_area_verified = ? WHERE id = ?')->execute([$verified, $orderId]);
        setFlash('success', $verified ? 'Address verified within 10 km delivery service area.' : 'Address marked as unverified.');
    } elseif ($action === 'update_status') {
        $newStatus = (string)($_POST['order_status'] ?? '');
        $res = updateOrderStatusWithStock($pdo, $orderId, $newStatus);
        setFlash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    redirect(BASE_URL . '/admin/order_detail.php?id=' . $orderId);
}

$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders.php');
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

$isShopPickup = ($order['delivery_type'] ?? '') === 'shop_pickup'
    || str_starts_with((string)$order['delivery_address'], 'SHOP PICKUP');
$cleanCustMobile = preg_replace('/\D+/', '', (string)$order['customer_mobile']);
$waCustNum = strlen($cleanCustMobile) === 10 ? '91' . $cleanCustMobile : $cleanCustMobile;
$custWaMsg = "Namaste {$order['customer_name']}, contacting you from Shantilal & Son's (Vastrapur, Ahmedabad) regarding your order #{$order['order_number']}.";

$adminTitle = 'Order ' . $order['order_number'] . " — Shantilal & Son's Admin";
$adminHeading = 'Order Details: ' . $order['order_number'];
require __DIR__ . '/includes/layout_top.php';
?>

<div style="margin-bottom:1rem; display:flex; gap:0.5rem; flex-wrap:wrap;">
    <a href="<?= BASE_URL ?>/admin/orders.php" class="btn btn-ghost btn-sm">&larr; Back to All Orders</a>
    <a href="tel:+91<?= e($cleanCustMobile) ?>" class="btn btn-outline btn-sm">📞 Call Customer (<?= e($order['customer_mobile']) ?>)</a>
    <a href="https://wa.me/<?= e($waCustNum) ?>?text=<?= rawurlencode($custWaMsg) ?>"
       target="_blank" rel="noopener" class="btn btn-primary btn-sm">💬 Contact Customer on WhatsApp</a>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head"><h2>Customer &amp; Address Details</h2></div>
        <p>
            <strong>Option:</strong>
            <span class="badge <?= $isShopPickup ? 'badge-green' : 'badge-blue' ?>">
                <?= $isShopPickup ? '🏪 Shop Pickup (Vastrapur, Ahmedabad)' : '🚚 Home Delivery' ?>
            </span>
        </p>
        <p><strong>Full Name:</strong> <?= e($order['customer_name']) ?></p>
        <p>
            <strong>Phone Number:</strong>
            <a href="tel:+91<?= e($cleanCustMobile) ?>" style="color:var(--ad-primary); font-weight:700;">
                📞 <?= e($order['customer_mobile']) ?>
            </a>
        </p>
        <?php if (!empty($order['area_locality'])): ?>
            <p><strong>Area / Locality:</strong> <?= e($order['area_locality']) ?></p>
        <?php endif; ?>
        <p><strong>Full Address:</strong> <?= e($order['delivery_address']) ?>, <?= e($order['delivery_city']) ?> - <?= e($order['delivery_pincode']) ?></p>
        <?php if (!empty($order['order_notes'])): ?>
            <p><strong>Customer Notes:</strong> <?= e($order['order_notes']) ?></p>
        <?php endif; ?>

        <?php if (!$isShopPickup): ?>
            <form method="post" style="margin-top:1rem; display:flex; align-items:center; gap:0.65rem; flex-wrap:wrap;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="verify_area">
                <input type="hidden" name="service_area_verified" value="<?= (int)($order['service_area_verified'] ?? 0) ? 0 : 1 ?>">
                <?php if ((int)($order['service_area_verified'] ?? 0) === 1): ?>
                    <span class="badge badge-green">✓ Verified within 10 km area</span>
                    <button type="submit" class="btn btn-ghost btn-sm">Mark Unverified</button>
                <?php else: ?>
                    <span class="badge badge-amber">Pending Address Verification</span>
                    <button type="submit" class="btn btn-outline btn-sm">✓ Verify Address (Within 10 km)</button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head"><h2>Delivery Slot &amp; Payment Info</h2></div>
        <p><strong>Order Number:</strong> <?= e($order['order_number']) ?></p>
        <p><strong>Placed On:</strong> <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></p>
        <p>
            <strong>Requested Delivery Date:</strong>
            <?= !empty($order['requested_delivery_date']) ? e(date('d M Y', strtotime($order['requested_delivery_date']))) : 'Not specified' ?>
        </p>
        <p>
            <strong>Requested Delivery Time:</strong>
            <?= !empty($order['requested_delivery_time']) ? e(date('h:i A', strtotime($order['requested_delivery_time']))) : 'Not specified' ?>
        </p>
        <p>
            <strong>Payment Method:</strong>
            <span class="badge badge-blue"><?= $order['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?></span>
        </p>
        <?php $curStatus = (string)($order['order_status'] ?? 'Pending'); ?>
        <p>
            <strong>Order Status:</strong>
            <span class="badge <?= e(adminOrderStatusBadgeClass($curStatus)) ?>"><?= e($curStatus) ?></span>
        </p>
        <form method="post" class="ad-status-form" style="margin-top:0.85rem;">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_status">
            <select name="order_status" class="form-control ad-filter-select">
                <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $curStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Update Order Status</button>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Complete Vegetable Order List</h2></div>
    <div class="table-wrap">
        <table class="ad-table">
            <thead>
                <tr>
                    <th>Vegetable</th>
                    <th>Pack</th>
                    <th>Unit Price</th>
                    <th>Qty</th>
                    <th>Stock Deducted</th>
                    <th>Line Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><strong><?= e($it['product_name']) ?></strong></td>
                        <td><?= e($it['unit_label']) ?></td>
                        <td><?= formatINR((float)$it['unit_price']) ?></td>
                        <td><?= (int)$it['quantity'] ?></td>
                        <td><?= e(formatQty((float)$it['stock_consumed'])) ?></td>
                        <td><strong><?= formatINR((float)$it['line_total']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div style="margin-top:1rem; text-align:right; font-size:0.95rem;">
        <div>Subtotal: <strong><?= formatINR((float)$order['subtotal']) ?></strong></div>
        <div>Delivery Charge: <strong><?= (float)$order['delivery_charge'] == 0 ? 'FREE' : formatINR((float)$order['delivery_charge']) ?></strong></div>
        <div style="font-size:1.25rem; margin-top:0.35rem;">Total Amount: <strong><?= formatINR((float)$order['total_amount']) ?></strong></div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
