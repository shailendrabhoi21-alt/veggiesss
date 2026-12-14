<?php
require_once __DIR__ . '/config/app.php';

$customer = requireCustomerLogin();
$pdo = getDB();
$settings = getSettings();
$payCfg = getPaymentConfig($settings);

$orderNumber = trim((string)($_GET['order'] ?? ''));
$stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? AND customer_id = ? LIMIT 1');
$stmt->execute([$orderNumber, (int)$customer['id']]);
$order = $stmt->fetch();

if (!$order) {
    setFlash('error', 'Order not found.');
    redirect(BASE_URL . '/my_orders.php');
}

if ($order['payment_method'] === 'cod' || in_array($order['payment_status'], ['paid', 'pending_verification'], true)) {
    redirect(BASE_URL . '/order_confirmation.php?order=' . urlencode($orderNumber));
}

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$payStmt->execute([(int)$order['id']]);
$payment = $payStmt->fetch();

if (!$payment) {
    setFlash('error', 'Payment session missing for this order.');
    redirect(BASE_URL . '/my_orders.php');
}

// Generate fresh gateway order id if previous payment failed and customer retries
if ($payment['status'] === 'failed') {
    $newGwOrderId = 'fv_ord_' . bin2hex(random_bytes(8));
    $insRetry = $pdo->prepare('
        INSERT INTO payments (order_id, gateway, gateway_mode, gateway_order_id, amount, currency, status)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $insRetry->execute([
        (int)$order['id'],
        $payCfg['provider'],
        $payCfg['mode'],
        $newGwOrderId,
        $order['total_amount'],
        'INR',
        'initiated',
    ]);
    $payStmt->execute([(int)$order['id']]);
    $payment = $payStmt->fetch();
}

$gwOrderId = (string)$payment['gateway_order_id'];
$simulatedPaymentId = 'fv_pay_' . bin2hex(random_bytes(6));
$simulatedSignature = computePaymentSignature($gwOrderId, $simulatedPaymentId, TEST_GATEWAY_SECRET);

$upiLink = sprintf(
    'upi://pay?pa=%s&pn=%s&tr=%s&am=%s&cu=INR&tn=%s',
    rawurlencode($payCfg['upi_id']),
    rawurlencode($payCfg['upi_merchant_name']),
    rawurlencode($order['order_number']),
    number_format((float)$order['total_amount'], 2, '.', ''),
    rawurlencode("Shantilal & Son's Order " . $order['order_number'])
);

$useRazorpayLiveModal = ($payment['gateway'] === 'razorpay' && $payCfg['has_razorpay'] && str_starts_with($gwOrderId, 'order_'));

$pageTitle = 'Secure Payment — ' . $order['order_number'];
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width: 820px;">
        <div class="alert alert-warning">
            <strong><?= strtoupper(e($payCfg['mode'])) ?> PAYMENT GATEWAY MODE:</strong>
            <?php if ($payCfg['mode'] === 'test'): ?>
                Running in Sandbox / Test Mode. Payments are only marked <strong>Paid</strong> after verified signature confirmation.
                Configure real Razorpay credentials in <code>Admin &rarr; Settings</code> or <code>config/payment.php</code> when going live.
            <?php else: ?>
                Live Payment Mode enabled. Complete your payment using the verified gateway below.
            <?php endif; ?>
        </div>

        <div class="split-layout split-layout-gw">
            <div class="card">
                <h2 style="margin-top:0;">Complete Online Payment</h2>
                <p style="color:var(--gray-600); font-size:0.92rem;">
                    Order <strong><?= e($order['order_number']) ?></strong> &bull; Amount Due:
                    <strong style="color:var(--green-800); font-size:1.15rem;"><?= formatINR((float)$order['total_amount']) ?></strong>
                </p>

                <?php if ($useRazorpayLiveModal): ?>
                    <div style="padding:1.25rem; border:1px solid var(--green-100); background:var(--green-50); border-radius:12px; margin-bottom:1.25rem;">
                        <h3 style="margin-top:0;">Razorpay Secure Checkout (UPI / Cards / NetBanking)</h3>
                        <p style="font-size:0.88rem; color:var(--gray-600);">
                            Click below to open Razorpay Checkout and verify your payment cryptographically.
                        </p>
                        <button type="button" id="rzpPayBtn" class="btn btn-primary btn-lg" style="width:100%;">
                            Pay <?= formatINR((float)$order['total_amount']) ?> with Razorpay
                        </button>
                    </div>
                    <form id="rzpVerifyForm" method="post" action="<?= BASE_URL ?>/verify_payment.php" style="display:none;">
                        <?= csrfField() ?>
                        <input type="hidden" name="order_number" value="<?= e($order['order_number']) ?>">
                        <input type="hidden" name="action" value="verify_razorpay">
                        <input type="hidden" name="razorpay_order_id" id="rzpOrderId">
                        <input type="hidden" name="razorpay_payment_id" id="rzpPaymentId">
                        <input type="hidden" name="razorpay_signature" id="rzpSignature">
                    </form>
                    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
                    <script>
                    document.getElementById('rzpPayBtn').addEventListener('click', function () {
                        var rzp = new Razorpay({
                            key: <?= json_encode($payCfg['razorpay_key_id']) ?>,
                            amount: <?= (int)round((float)$order['total_amount'] * 100) ?>,
                            currency: "INR",
                            name: <?= json_encode($payCfg['upi_merchant_name']) ?>,
                            description: "Order <?= e($order['order_number']) ?>",
                            order_id: <?= json_encode($gwOrderId) ?>,
                            prefill: {
                                name: <?= json_encode($order['customer_name']) ?>,
                                contact: <?= json_encode($order['customer_mobile']) ?>
                            },
                            theme: { color: "#16a34a" },
                            handler: function (response) {
                                document.getElementById('rzpOrderId').value = response.razorpay_order_id;
                                document.getElementById('rzpPaymentId').value = response.razorpay_payment_id;
                                document.getElementById('rzpSignature').value = response.razorpay_signature;
                                document.getElementById('rzpVerifyForm').submit();
                            }
                        });
                        rzp.open();
                    });
                    </script>
                <?php endif; ?>

                <div style="border:1.5px solid var(--gray-200); border-radius:14px; padding:1.15rem; margin-bottom:1.15rem;">
                    <h3 style="margin:0 0 0.5rem;">Option A: Pay via UPI App / QR Code</h3>
                    <p style="font-size:0.86rem; color:var(--gray-600); margin-top:0;">
                        Scan with Google Pay, PhonePe, Paytm, or BHIM, then submit your 12-digit UPI Transaction ID (UTR) for verification.
                    </p>
                    <div style="display:flex; flex-wrap:wrap; gap:1rem; align-items:center; margin-bottom:1rem;">
                        <div style="background:#fff; border:1px solid var(--gray-200); border-radius:12px; padding:0.75rem; text-align:center;">
                            <div style="font-size:0.72rem; font-weight:700; color:var(--green-800); margin-bottom:0.35rem;">UPI MERCHANT</div>
                            <div style="font-family:monospace; font-weight:700; font-size:0.95rem; background:var(--green-50); padding:0.45rem 0.7rem; border-radius:8px;">
                                <?= e($payCfg['upi_id']) ?>
                            </div>
                            <div style="font-size:0.78rem; color:var(--gray-500); margin-top:0.35rem;">
                                Amount: <?= formatINR((float)$order['total_amount']) ?>
                            </div>
                        </div>
                        <div style="flex:1; min-width:190px;">
                            <a href="<?= e($upiLink) ?>" class="btn btn-outline btn-sm" style="width:100%; margin-bottom:0.5rem;">
                                📱 Open Installed UPI App
                            </a>
                            <div style="font-size:0.78rem; color:var(--gray-500);">
                                Note: Direct UPI app transfers remain <em>Pending Verification</em> until confirmed by store admin.
                            </div>
                        </div>
                    </div>

                    <form method="post" action="<?= BASE_URL ?>/verify_payment.php" style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                        <?= csrfField() ?>
                        <input type="hidden" name="order_number" value="<?= e($order['order_number']) ?>">
                        <input type="hidden" name="action" value="submit_upi_utr">
                        <input type="text" name="upi_reference" class="form-control" style="flex:1; min-width:180px;"
                               placeholder="Enter 12-digit UPI Ref / UTR No." required pattern="[A-Za-z0-9]{8,30}">
                        <button type="submit" class="btn btn-outline">Submit UPI Reference</button>
                    </form>
                </div>

                <?php if ($payCfg['mode'] === 'test'): ?>
                    <div style="border:1.5px dashed var(--green-600); background:var(--green-50); border-radius:14px; padding:1.15rem;">
                        <h3 style="margin:0 0 0.4rem; color:var(--green-900);">Option B: Test Gateway Callback Simulator</h3>
                        <p style="font-size:0.84rem; color:var(--gray-700); margin-top:0;">
                            Tests end-to-end cryptographic HMAC-SHA256 signature verification, stock deduction, and order confirmation in XAMPP.
                        </p>

                        <div style="display:flex; flex-wrap:wrap; gap:0.65rem;">
                            <form method="post" action="<?= BASE_URL ?>/verify_payment.php">
                                <?= csrfField() ?>
                                <input type="hidden" name="order_number" value="<?= e($order['order_number']) ?>">
                                <input type="hidden" name="action" value="verify_sandbox">
                                <input type="hidden" name="gateway_order_id" value="<?= e($gwOrderId) ?>">
                                <input type="hidden" name="gateway_payment_id" value="<?= e($simulatedPaymentId) ?>">
                                <input type="hidden" name="gateway_signature" value="<?= e($simulatedSignature) ?>">
                                <button type="submit" class="btn btn-primary">
                                    ✓ Simulate Verified Payment Success
                                </button>
                            </form>

                            <form method="post" action="<?= BASE_URL ?>/verify_payment.php">
                                <?= csrfField() ?>
                                <input type="hidden" name="order_number" value="<?= e($order['order_number']) ?>">
                                <input type="hidden" name="action" value="simulate_fail">
                                <button type="submit" class="btn btn-ghost" style="color:var(--red-600);">
                                    ✕ Simulate Payment Failure
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="card">
                <h3 style="margin-top:0;">Payment Details</h3>
                <div class="summary-row"><span>Order No.</span><strong><?= e($order['order_number']) ?></strong></div>
                <div class="summary-row"><span>Gateway Ref</span><strong style="font-size:0.8rem;"><?= e($gwOrderId) ?></strong></div>
                <div class="summary-row"><span>Subtotal</span><strong><?= formatINR((float)$order['subtotal']) ?></strong></div>
                <div class="summary-row"><span>Delivery</span><strong><?= $order['delivery_charge'] == 0 ? 'FREE' : formatINR((float)$order['delivery_charge']) ?></strong></div>
                <div class="summary-row total"><span>Payable</span><span><?= formatINR((float)$order['total_amount']) ?></span></div>

                <p style="font-size:0.8rem; color:var(--gray-500); margin-top:1rem;">
                    Need help? <a href="<?= BASE_URL ?>/my_orders.php" style="color:var(--green-700); font-weight:700;">View My Orders</a>
                </p>
            </aside>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
