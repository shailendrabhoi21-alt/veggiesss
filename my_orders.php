<?php
require_once __DIR__ . '/config/app.php';
$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);
$customer = currentCustomer();

$orders = [];
if ($customer) {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
    $stmt->execute([(int)$customer['id']]);
    $orders = $stmt->fetchAll();
} elseif (!empty($_SESSION['recent_orders']) && is_array($_SESSION['recent_orders'])) {
    $recent = array_values(array_unique($_SESSION['recent_orders']));
    $ph = implode(',', array_fill(0, count($recent), '?'));
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_number IN ($ph) ORDER BY created_at DESC");
    $stmt->execute($recent);
    $orders = $stmt->fetchAll();
}

$pageTitle = "My Orders — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>My Orders</h2>
                <p>View orders placed from this browser session or your signed-in account</p>
            </div>
            <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary btn-sm">+ New Order</a>
        </div>

        <?php if (empty($orders)): ?>
            <div class="card" style="text-align:center; padding:3rem 1.5rem;">
                <div style="font-size:2.6rem; margin-bottom:0.5rem;">📦</div>
                <h3>No orders found in this session</h3>
                <p style="color:var(--gray-600);">Place an order anytime without creating an account, or log in to view past account orders.</p>
                <div style="display:flex; justify-content:center; gap:0.75rem; flex-wrap:wrap;">
                    <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary">Shop Vegetables</a>
                    <?php if (!$customer): ?>
                        <a href="<?= BASE_URL ?>/login.php" class="btn btn-outline">Customer Login</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="card table-responsive">
                <table class="fv-table fv-mobile-cards">
                    <thead>
                        <tr>
                            <th>Order No.</th>
                            <th>Placed On</th>
                            <th>Option &amp; Slot</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $ord): ?>
                            <?php $isPickup = ($ord['delivery_type'] ?? '') === 'shop_pickup' || str_starts_with((string)$ord['delivery_address'], 'SHOP PICKUP'); ?>
                            <tr>
                                <td class="fv-cell-primary" data-label="Order No."><strong><?= e($ord['order_number']) ?></strong></td>
                                <td data-label="Placed On"><?= e(date('d M Y, h:i A', strtotime($ord['created_at']))) ?></td>
                                <td data-label="Option &amp; Slot">
                                    <strong><?= $isPickup ? '🏪 Shop Pickup' : '🚚 Home Delivery' ?></strong>
                                    <?php if (!empty($ord['requested_delivery_date'])): ?>
                                        <div style="font-size:0.78rem; color:var(--gray-500);">
                                            <?= e(date('d M Y', strtotime($ord['requested_delivery_date']))) ?>
                                            <?= !empty($ord['requested_delivery_time']) ? 'at ' . e(date('h:i A', strtotime($ord['requested_delivery_time']))) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Payment"><?= $ord['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?></td>
                                <td data-label="Status">
                                    <?php $stVal = (string)($ord['order_status'] ?? 'Pending'); ?>
                                    <span class="status-pill status-<?= strtolower(str_replace(' ', '-', $stVal)) ?>">
                                        <?= e($stVal) ?>
                                    </span>
                                </td>
                                <td data-label="Total"><strong><?= formatINR((float)$ord['total_amount']) ?></strong></td>
                                <td data-label="Actions">
                                    <a href="<?= BASE_URL ?>/order_confirmation.php?order=<?= urlencode($ord['order_number']) ?>"
                                       class="btn btn-outline btn-sm">View / WhatsApp</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
