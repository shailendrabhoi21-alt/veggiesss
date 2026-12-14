<?php
require_once __DIR__ . '/config/app.php';
$settings = getSettings();
$cart = getCartSummary();
$pageTitle = 'Your Veggie Basket — ' . ($settings['store_name'] ?? "Shantilal & Son's");

require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>Your Veggie Basket</h2>
                <p>Review pack sizes, quantities, and delivery charges before checkout</p>
            </div>
            <a href="<?= BASE_URL ?>/shop.php" class="btn btn-outline btn-sm">&larr; Continue Shopping</a>
        </div>

        <?php if (!empty($cart['stock_warnings'])): ?>
            <div class="alert alert-warning">
                <?php foreach ($cart['stock_warnings'] as $w): ?>
                    <div>⚠️ <?= e($w) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cart['items'])): ?>
            <div class="card" style="text-align:center; padding: 3.5rem 1.5rem;">
                <div style="font-size: 3rem; margin-bottom: 0.5rem;">🛒</div>
                <h3>Your basket is empty</h3>
                <p style="color: var(--gray-600);">Add fresh vegetables from our market to start an order.</p>
                <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary">Shop Fresh Vegetables</a>
            </div>
        <?php else: ?>
            <div class="split-layout">
                <div class="card table-responsive">
                    <table class="fv-table fv-mobile-cards">
                        <thead>
                            <tr>
                                <th>Vegetable</th>
                                <th>Pack</th>
                                <th>Price</th>
                                <th>Qty</th>
                                <th>Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cart['items'] as $item): ?>
                                <tr>
                                    <td class="fv-cell-primary" data-label="Vegetable">
                                        <div style="display:flex; align-items:center; gap:0.75rem;">
                                            <img src="<?= e($item['image']) ?>" alt="<?= e($item['name']) ?>"
                                                 style="width:52px; height:52px; border-radius:10px; object-fit:cover; border:1px solid var(--gray-200); flex-shrink:0;">
                                            <div>
                                                <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$item['product_id'] ?>" style="font-weight:700;">
                                                    <?= e($item['name']) ?>
                                                </a>
                                                <div style="font-size:0.78rem; color:var(--gray-500);">
                                                    Available: <?= e(formatQty($item['available_stock'])) ?> <?= $item['unit_type'] === 'piece' ? 'pcs' : 'kg' ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="Pack"><span class="status-pill status-confirmed"><?= e($item['unit_label']) ?></span></td>
                                    <td data-label="Price"><?= formatINR($item['unit_price']) ?></td>
                                    <td data-label="Quantity">
                                        <div class="qty-stepper">
                                            <button type="button" class="js-cart-qty"
                                                    data-key="<?= e($item['cart_key']) ?>"
                                                    data-qty="<?= (int)$item['quantity'] - 1 ?>">−</button>
                                            <span><?= (int)$item['quantity'] ?></span>
                                            <button type="button" class="js-cart-qty"
                                                    data-key="<?= e($item['cart_key']) ?>"
                                                    data-qty="<?= (int)$item['quantity'] + 1 ?>">+</button>
                                        </div>
                                    </td>
                                    <td data-label="Total"><strong><?= formatINR($item['line_total']) ?></strong></td>
                                    <td data-label="Remove">
                                        <button type="button" class="btn btn-ghost btn-sm js-cart-remove"
                                                data-key="<?= e($item['cart_key']) ?>" title="Remove">🗑️ Remove</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <aside class="card">
                    <h3 style="margin-top:0;">Order Summary</h3>
                    <?php if ($cart['remaining_for_free'] > 0): ?>
                        <div class="alert alert-info" style="font-size:0.84rem; padding:0.7rem 0.9rem;">
                            Add <strong><?= formatINR($cart['remaining_for_free']) ?></strong> more to get <strong>FREE delivery</strong>!
                        </div>
                    <?php else: ?>
                        <div class="alert alert-success" style="font-size:0.84rem; padding:0.7rem 0.9rem;">
                            🎉 You unlocked <strong>FREE home delivery</strong>!
                        </div>
                    <?php endif; ?>

                    <div class="summary-row">
                        <span>Items Subtotal (<?= (int)$cart['item_count'] ?>)</span>
                        <strong><?= formatINR($cart['subtotal']) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Delivery Charge</span>
                        <strong><?= $cart['delivery_charge'] == 0 ? 'FREE' : formatINR($cart['delivery_charge']) ?></strong>
                    </div>
                    <div class="summary-row total">
                        <span>Total Payable</span>
                        <span><?= formatINR($cart['grand_total']) ?></span>
                    </div>

                    <div style="font-size:0.8rem; color:var(--gray-600); margin-top:0.35rem;">
                        Home Delivery or Free Shop Pickup (Vastrapur, Ahmedabad) selectable at checkout.
                    </div>
                    <div style="display:flex; flex-direction:column; gap:0.65rem; margin-top:1rem;">
                        <?php if (empty($cart['stock_warnings'])): ?>
                            <a href="<?= BASE_URL ?>/checkout.php" class="btn btn-primary btn-lg">Proceed to Checkout &rarr;</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-primary btn-lg" disabled>Fix Stock Quantities First</button>
                        <?php endif; ?>

                        <?php if (isWhatsappEnabled($settings)): ?>
                        <?php
                        $waLines = ["Namaste " . ($settings['store_name'] ?? "Shantilal & Son's") . "! I want to order:"];
                        foreach ($cart['items'] as $idx => $it) {
                            $waLines[] = ($idx + 1) . '. ' . $it['name'] . ' (' . $it['unit_label'] . ') x ' . $it['quantity'] . ' = ' . formatINR($it['line_total']);
                        }
                        $waLines[] = 'Total: ' . formatINR($cart['grand_total']);
                        ?>
                        <a href="<?= e(whatsappOrderUrl(implode("\n", $waLines), $settings)) ?>"
                           target="_blank" rel="noopener" class="btn btn-whatsapp">
                            💬 Quick Order on WhatsApp
                        </a>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.js-cart-qty').forEach((btn) => {
        btn.addEventListener('click', async () => {
            try {
                await window.FV_CART.apiCart({
                    action: 'update',
                    cart_key: btn.dataset.key,
                    quantity: Number(btn.dataset.qty)
                });
                window.location.reload();
            } catch (err) {
                window.FV_CART.showToast(err.message, true);
            }
        });
    });

    document.querySelectorAll('.js-cart-remove').forEach((btn) => {
        btn.addEventListener('click', async () => {
            try {
                await window.FV_CART.apiCart({
                    action: 'remove',
                    cart_key: btn.dataset.key
                });
                window.location.reload();
            } catch (err) {
                window.FV_CART.showToast(err.message, true);
            }
        });
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
