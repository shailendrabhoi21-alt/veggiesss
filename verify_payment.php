<?php
require_once __DIR__ . '/config/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/index.php');
}

requireCsrf();
$customer = requireCustomerLogin();
$pdo = getDB();
$settings = getSettings();
$payCfg = getPaymentConfig($settings);

$orderNumber = trim((string)($_POST['order_number'] ?? ''));
$action      = trim((string)($_POST['action'] ?? ''));

$ordStmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? AND customer_id = ? LIMIT 1');
$ordStmt->execute([$orderNumber, (int)$customer['id']]);
$order = $ordStmt->fetch();

if (!$order) {
    setFlash('error', 'Order not found.');
    redirect(BASE_URL . '/my_orders.php');
}

$payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$payStmt->execute([(int)$order['id']]);
$payment = $payStmt->fetch();

if (!$payment) {
    setFlash('error', 'Payment record missing.');
    redirect(BASE_URL . '/my_orders.php');
}

// 1. Handle simulated or live failure
if ($action === 'simulate_fail') {
    $pdo->prepare("UPDATE payments SET status = 'failed', raw_response = ? WHERE id = ?")
        ->execute([json_encode(['event' => 'payment_failed']), (int)$payment['id']]);
    $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?")
        ->execute([(int)$order['id']]);

    setFlash('error', 'Payment failed or was cancelled. Your order has NOT been marked paid and no stock was deducted.');
    redirect(BASE_URL . '/payment_gateway.php?order=' . urlencode($orderNumber));
}

// 2. Handle manual UPI UTR submission (stays pending_verification until admin verifies)
if ($action === 'submit_upi_utr') {
    $utr = trim((string)($_POST['upi_reference'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9]{8,30}$/', $utr)) {
        setFlash('error', 'Please enter a valid 8-30 character UPI Reference / UTR number.');
        redirect(BASE_URL . '/payment_gateway.php?order=' . urlencode($orderNumber));
    }

    $pdo->prepare("UPDATE payments SET upi_reference = ?, status = 'pending_verification', raw_response = ? WHERE id = ?")
        ->execute([$utr, json_encode(['utr' => $utr]), (int)$payment['id']]);
    $pdo->prepare("UPDATE orders SET payment_status = 'pending_verification' WHERE id = ?")
        ->execute([(int)$order['id']]);

    $_SESSION['cart'] = [];
    setFlash('warning', 'UPI Reference submitted! Your payment is pending verification by our team before dispatch.');
    redirect(BASE_URL . '/order_confirmation.php?order=' . urlencode($orderNumber));
}

// 3. Cryptographic gateway verification (Sandbox Test or Live Razorpay)
if ($action === 'verify_sandbox' || $action === 'verify_razorpay') {
    if ($action === 'verify_razorpay') {
        $gwOrderId   = trim((string)($_POST['razorpay_order_id'] ?? ''));
        $gwPaymentId = trim((string)($_POST['razorpay_payment_id'] ?? ''));
        $gwSignature = trim((string)($_POST['razorpay_signature'] ?? ''));
        $secret      = $payCfg['razorpay_secret'];
    } else {
        if ($payCfg['mode'] !== 'test') {
            setFlash('error', 'Test gateway callback is disabled in live mode.');
            redirect(BASE_URL . '/payment_gateway.php?order=' . urlencode($orderNumber));
        }
        $gwOrderId   = trim((string)($_POST['gateway_order_id'] ?? ''));
        $gwPaymentId = trim((string)($_POST['gateway_payment_id'] ?? ''));
        $gwSignature = trim((string)($_POST['gateway_signature'] ?? ''));
        $secret      = TEST_GATEWAY_SECRET;
    }

    // Must match the order's stored gateway_order_id AND pass constant-time HMAC-SHA256 verification
    if (
        $gwOrderId !== (string)$payment['gateway_order_id']
        || !verifyPaymentSignature($gwOrderId, $gwPaymentId, $gwSignature, $secret)
    ) {
        $pdo->prepare("UPDATE payments SET status = 'failed', raw_response = ? WHERE id = ?")
            ->execute([json_encode(['error' => 'signature_mismatch']), (int)$payment['id']]);
        $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?")
            ->execute([(int)$order['id']]);

        setFlash('error', 'Payment signature verification failed! Payment was NOT accepted.');
        redirect(BASE_URL . '/payment_gateway.php?order=' . urlencode($orderNumber));
    }

    // Signature verified! Atomically deduct stock and mark paid inside transaction
    try {
        $pdo->beginTransaction();

        $ordLock = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $ordLock->execute([(int)$order['id']]);
        $lockedOrder = $ordLock->fetch();

        if ($lockedOrder['payment_status'] === 'paid') {
            $pdo->commit();
            redirect(BASE_URL . '/order_confirmation.php?order=' . urlencode($orderNumber));
        }

        if (!(int)$lockedOrder['stock_deducted']) {
            $itemsStmt = $pdo->prepare('SELECT product_id, product_name, stock_consumed FROM order_items WHERE order_id = ?');
            $itemsStmt->execute([(int)$order['id']]);
            $items = $itemsStmt->fetchAll();

            $deductByPid = [];
            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $deductByPid[$pid] = ($deductByPid[$pid] ?? 0.0) + (float)$it['stock_consumed'];
            }

            $pids = array_keys($deductByPid);
            sort($pids);
            $placeholders = implode(',', array_fill(0, count($pids), '?'));
            $prodLock = $pdo->prepare("SELECT id, name, unit_type, stock_qty FROM products WHERE id IN ($placeholders) FOR UPDATE");
            $prodLock->execute($pids);
            $lockedProds = [];
            foreach ($prodLock->fetchAll() as $pRow) {
                $lockedProds[(int)$pRow['id']] = $pRow;
            }

            foreach ($deductByPid as $pid => $needed) {
                if (!isset($lockedProds[$pid]) || (float)$lockedProds[$pid]['stock_qty'] < $needed - 0.0001) {
                    throw new RuntimeException('Insufficient stock remaining for ' . ($lockedProds[$pid]['name'] ?? 'product') . '. Please contact store support for refund.');
                }
            }

            $updStock = $pdo->prepare('UPDATE products SET stock_qty = GREATEST(0, stock_qty - ?) WHERE id = ?');
            foreach ($deductByPid as $pid => $needed) {
                $updStock->execute([$needed, $pid]);
            }
        }

        $pdo->prepare("
            UPDATE payments
            SET gateway_payment_id = ?, gateway_signature = ?, status = 'verified', verified_at = NOW(), raw_response = ?
            WHERE id = ?
        ")->execute([
            $gwPaymentId,
            $gwSignature,
            json_encode(['verified_via' => $action, 'payment_id' => $gwPaymentId]),
            (int)$payment['id'],
        ]);

        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'paid', order_status = 'Confirmed', stock_deducted = 1
            WHERE id = ?
        ")->execute([(int)$order['id']]);

        $pdo->commit();
        $_SESSION['cart'] = [];
        setFlash('success', "Payment verified! Your Shantilal & Son's order is confirmed.");
        redirect(BASE_URL . '/order_confirmation.php?order=' . urlencode($orderNumber));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', $e->getMessage());
        redirect(BASE_URL . '/payment_gateway.php?order=' . urlencode($orderNumber));
    }
}

setFlash('error', 'Unknown payment action.');
redirect(BASE_URL . '/my_orders.php');
