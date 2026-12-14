<?php
require_once __DIR__ . '/config/app.php';
$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);
$settings = getSettings();

$orderNumber = trim((string)($_GET['order'] ?? ''));
$stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
$stmt->execute([$orderNumber]);
$order = $stmt->fetch();

if (!$order || !canAccessOrder($order)) {
    setFlash('error', 'Order not found or you do not have permission to view it.');
    redirect(BASE_URL . '/shop.php');
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$itemsStmt->execute([(int)$order['id']]);
$items = $itemsStmt->fetchAll();

$waMessage = buildOrderWhatsAppMessage($order, $items, $settings);
$waUrl = whatsappOrderUrl($waMessage, $settings);
$waEnabled = isWhatsappEnabled($settings) && $waUrl !== '#';
$isShopPickup = ($order['delivery_type'] ?? '') === 'shop_pickup'
    || str_starts_with((string)$order['delivery_address'], 'SHOP PICKUP');
$autoLaunchWa = $waEnabled && isset($_GET['wa']) && $_GET['wa'] === '1';
$orderStatus = (string)($order['order_status'] ?? 'Pending');
$trackerSteps = ['Pending', 'Confirmed', 'Preparing', 'Delivered'];
$currentStepIdx = array_search($orderStatus, $trackerSteps, true);

$pageTitle = 'Order ' . $order['order_number'] . " — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width: 880px;">
        <div class="card" style="border-color: #86efac; background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%); margin-bottom: 1.5rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
                <div>
                    <div style="font-size:0.82rem; font-weight:800; color:var(--green-800); text-transform:uppercase;">
                        Order Saved in Store System
                    </div>
                    <h2 style="margin:0.25rem 0;">Order #<?= e($order['order_number']) ?></h2>
                    <p style="margin:0; color:var(--gray-600); font-size:0.93rem;">
                        Click the green WhatsApp button below and press <strong>Send</strong> in WhatsApp to send your order to
                        <strong><?= e($settings['store_name'] ?? "Shantilal & Son's") ?></strong>.
                    </p>
                </div>
                <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
                    <?php if ($waEnabled): ?>
                    <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener" id="sendWaBtn" class="btn btn-whatsapp btn-lg">
                        💬 Send Order on WhatsApp
                    </a>
                    <?php endif; ?>
                    <button type="button" id="copyWaBtn" class="btn btn-outline">📋 Copy Message</button>
                </div>
            </div>
            <p style="margin:0.85rem 0 0; font-size:0.82rem; color:var(--gray-600);">
                Note: Your order is already safely saved in our store panel even if WhatsApp does not open on this device.
                WhatsApp delivery depends on you pressing Send inside WhatsApp.
            </p>
        </div>

        <?php if ($order['payment_method'] !== 'cod'): ?>
            <div class="alert alert-info">
                <strong>UPI Payment Selected:</strong> Please pay <strong><?= formatINR((float)$order['total_amount']) ?></strong> to UPI ID
                <code><?= e($settings['upi_id'] ?? 'shantilalsons@upi') ?></code> (<?= e($settings['upi_merchant_name'] ?? "Shantilal & Son's") ?>)
                and share your payment confirmation on WhatsApp.
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem; border-bottom:1px solid var(--gray-200); padding-bottom:1rem;">
                <div>
                    <span class="status-pill status-<?= strtolower(str_replace(' ', '-', $orderStatus)) ?>" style="margin-bottom:0.35rem;">
                        <?= e($orderStatus) ?>
                    </span>
                    <h3 style="margin:0;">Order Receipt &amp; Summary</h3>
                    <div style="font-size:0.85rem; color:var(--gray-500);">
                        Placed on <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?>
                    </div>
                </div>
                <div style="display:flex; gap:0.5rem;">
                    <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">🖨️ Print</button>
                    <a href="<?= BASE_URL ?>/shop.php" class="btn btn-ghost btn-sm">Continue Shopping</a>
                </div>
            </div>

            <?php if ($orderStatus !== 'Cancelled'): ?>
                <div class="tracker tracker-4">
                    <?php foreach ($trackerSteps as $idx => $label): ?>
                        <?php $done = $currentStepIdx !== false && $idx <= $currentStepIdx; ?>
                        <div class="tracker-step <?= $done ? 'done' : '' ?>">
                            <div class="tracker-dot"><?= $done ? '✓' : ($idx + 1) ?></div>
                            <span><?= e($label) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="alert alert-error" style="margin-top:1rem;">This order has been cancelled.</div>
            <?php endif; ?>

            <div class="form-grid" style="margin-top:1.15rem; background:var(--gray-50); padding:1rem; border-radius:12px;">
                <div>
                    <div style="font-size:0.78rem; text-transform:uppercase; color:var(--gray-500); font-weight:700;">
                        <?= $isShopPickup ? '🏪 Shop Pickup (Vastrapur, Ahmedabad)' : '🚚 Home Delivery' ?>
                    </div>
                    <strong><?= e($order['customer_name']) ?></strong><br>
                    📞 <?= e($order['customer_mobile']) ?><br>
                    <?php if (!empty($order['area_locality'])): ?>
                        Area: <strong><?= e($order['area_locality']) ?></strong><br>
                    <?php endif; ?>
                    <?= e($order['delivery_address']) ?><br>
                    <?= e($order['delivery_city']) ?> - <?= e($order['delivery_pincode']) ?>
                </div>
                <div>
                    <div style="font-size:0.78rem; text-transform:uppercase; color:var(--gray-500); font-weight:700;">Delivery Slot &amp; Payment</div>
                    <strong>Requested Date:</strong>
                    <?= !empty($order['requested_delivery_date']) ? e(date('d M Y', strtotime($order['requested_delivery_date']))) : '-' ?><br>
                    <strong>Requested Time:</strong>
                    <?= !empty($order['requested_delivery_time']) ? e(date('h:i A', strtotime($order['requested_delivery_time']))) : '-' ?><br>
                    <strong>Payment Option:</strong>
                    <?= $order['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?><br>
                    <?php if (!empty($order['order_notes'])): ?>
                        <strong>Notes:</strong> <?= e($order['order_notes']) ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive" style="margin-top:1.25rem;">
                <table class="fv-table">
                    <thead>
                        <tr>
                            <th>Vegetable</th>
                            <th>Pack</th>
                            <th>Unit Price</th>
                            <th>Qty</th>
                            <th style="text-align:right;">Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td><strong><?= e($it['product_name']) ?></strong></td>
                                <td><?= e($it['unit_label']) ?></td>
                                <td><?= formatINR((float)$it['unit_price']) ?></td>
                                <td><?= (int)$it['quantity'] ?></td>
                                <td style="text-align:right;"><strong><?= formatINR((float)$it['line_total']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="max-width: 320px; margin-left:auto; margin-top:1rem;">
                <div class="summary-row"><span>Subtotal</span><strong><?= formatINR((float)$order['subtotal']) ?></strong></div>
                <div class="summary-row"><span>Delivery Charges</span><strong><?= $order['delivery_charge'] == 0 ? 'FREE' : formatINR((float)$order['delivery_charge']) ?></strong></div>
                <div class="summary-row total"><span>Grand Total</span><span><?= formatINR((float)$order['total_amount']) ?></span></div>
            </div>

            <details style="margin-top:1.25rem;">
                <summary style="cursor:pointer; font-weight:700; color:var(--green-800);">View Pre-filled WhatsApp Order Message</summary>
                <pre id="waMessagePreview" style="white-space:pre-wrap; background:var(--gray-50); padding:1rem; border-radius:10px; border:1px solid var(--gray-200); font-size:0.86rem; margin-top:0.65rem;"><?= e($waMessage) ?></pre>
            </details>
        </div>
    </div>
</section>

<script>
(function () {
    const waText = <?= json_encode($waMessage) ?>;
    const copyBtn = document.getElementById('copyWaBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(waText);
                copyBtn.textContent = '✓ Message Copied';
                setTimeout(() => { copyBtn.textContent = '📋 Copy Message'; }, 2500);
            } catch (e) {
                alert('Please expand "View Pre-filled WhatsApp Order Message" below to copy manually.');
            }
        });
    }
    <?php if ($autoLaunchWa): ?>
    // Attempt opening WhatsApp automatically in a new tab after checkout; user must press Send in WhatsApp
    setTimeout(() => {
        window.open(<?= json_encode($waUrl) ?>, '_blank', 'noopener');
    }, 350);
    <?php endif; ?>
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
