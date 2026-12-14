<div class="drawer-backdrop" id="drawerBackdrop"></div>
<aside class="cart-drawer" id="cartDrawer" aria-hidden="true">
    <div class="drawer-head">
        <div>
            <strong style="font-size: 1.1rem;">Your Veggie Basket</strong>
            <div style="font-size: 0.8rem; color: var(--gray-500);" id="drawerFreeShipHint"></div>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" id="closeCartDrawer">✕</button>
    </div>
    <div class="drawer-body" id="drawerBody">
        <p style="color: var(--gray-500);">Loading your basket...</p>
    </div>
    <div class="drawer-foot" id="drawerFoot">
        <div class="summary-row">
            <span>Subtotal</span>
            <strong id="drawerSubtotal">₹0.00</strong>
        </div>
        <div class="summary-row">
            <span>Delivery Charge</span>
            <strong id="drawerDelivery">₹0.00</strong>
        </div>
        <div class="summary-row total">
            <span>Total</span>
            <span id="drawerTotal">₹0.00</span>
        </div>
        <div style="font-size:0.76rem; color:var(--gray-500); margin-top:0.35rem;">
            Home Delivery &amp; Free Shop Pickup (Vastrapur) available at checkout.
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.6rem; margin-top: 0.85rem;">
            <a href="<?= BASE_URL ?>/cart.php" class="btn btn-outline">View Cart</a>
            <a href="<?= BASE_URL ?>/checkout.php" class="btn btn-primary">Checkout</a>
        </div>
        <?php if (isWhatsappEnabled($settings)): ?>
        <button type="button" class="btn btn-whatsapp" style="width: 100%; margin-top: 0.6rem;" id="drawerWhatsappBtn">
            💬 Order Basket on WhatsApp
        </button>
        <?php endif; ?>
    </div>
</aside>
