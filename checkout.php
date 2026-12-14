<?php
require_once __DIR__ . '/config/app.php';

$pdo = getDB();
ensureWhatsAppOrderSchema($pdo);
$settings = getSettings();
$customer = currentCustomer(); // Optional: guests can order without creating an account
$cart = getCartSummary();

if (empty($cart['items'])) {
    setFlash('warning', 'Your basket is empty. Add fresh vegetables before checking out.');
    redirect(BASE_URL . '/shop.php');
}

if (!empty($cart['stock_warnings'])) {
    setFlash('error', 'Some items in your basket exceed available stock. Please adjust quantities.');
    redirect(BASE_URL . '/cart.php');
}

$allowedAreas = getAllowedServiceAreas($settings);
$minLeadHours = max(2.0, (float)($settings['min_lead_hours'] ?? 2.5));
$minLeadSeconds = (int)round($minLeadHours * 3600);
$earliestTs = time() + $minLeadSeconds;
// Round default time up to next 15-minute slot for clean UX
$roundedTs = (int)(ceil($earliestTs / 900) * 900);
$defaultDate = date('Y-m-d', $roundedTs);
$defaultTime = date('H:i', $roundedTs);

$errors = [];
$form = [
    'customer_name'           => $customer['full_name'] ?? '',
    'customer_mobile'         => $customer['mobile'] ?? '',
    'delivery_type'           => 'home_delivery',
    'area_locality'           => $allowedAreas[0] ?? 'Vastrapur',
    'delivery_address'        => $customer ? trim(($customer['address_line'] ?? '') . ($customer['landmark'] ? ', Near ' . $customer['landmark'] : '')) : '',
    'delivery_city'           => ($customer['city'] ?? '') !== '' ? $customer['city'] : 'Ahmedabad',
    'delivery_pincode'        => $customer['pincode'] ?? '',
    'requested_delivery_date' => $defaultDate,
    'requested_delivery_time' => $defaultTime,
    'order_notes'             => '',
    'payment_method'          => 'cod',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $form['customer_name']           = trim((string)($_POST['customer_name'] ?? ''));
    $form['customer_mobile']         = trim((string)($_POST['customer_mobile'] ?? ''));
    $form['delivery_type']           = ($_POST['delivery_type'] ?? '') === 'shop_pickup' ? 'shop_pickup' : 'home_delivery';
    $form['area_locality']           = trim((string)($_POST['area_locality'] ?? ''));
    $form['delivery_address']        = trim((string)($_POST['delivery_address'] ?? ''));
    $form['delivery_city']           = trim((string)($_POST['delivery_city'] ?? 'Ahmedabad'));
    $form['delivery_pincode']        = trim((string)($_POST['delivery_pincode'] ?? ''));
    $form['requested_delivery_date'] = trim((string)($_POST['requested_delivery_date'] ?? ''));
    $form['requested_delivery_time'] = trim((string)($_POST['requested_delivery_time'] ?? ''));
    $form['order_notes']             = trim((string)($_POST['order_notes'] ?? ''));
    $form['payment_method']          = ($_POST['payment_method'] ?? '') === 'upi' ? 'upi' : 'cod';

    $isPickup = $form['delivery_type'] === 'shop_pickup';

    if (strlen($form['customer_name']) < 2) {
        $errors['customer_name'] = 'Please enter your full name.';
    }
    $normalizedMobile = normalizeIndianMobile($form['customer_mobile']);
    if ($normalizedMobile === null) {
        $errors['customer_mobile'] = 'Enter a valid 10-digit Indian mobile number.';
    }

    if ($form['area_locality'] === '') {
        $errors['area_locality'] = 'Please select your area / locality.';
    } elseif (!$isPickup && ($form['area_locality'] === '__outside__' || !isAreaWithinServiceZone($form['area_locality'], $settings))) {
        $errors['area_locality'] = "Home Delivery is only available within our configured 10 km Vastrapur service area. Please select Shop Pickup (Vastrapur, Ahmedabad) to place your order.";
    }

    if (!$isPickup) {
        if (strlen($form['delivery_address']) < 8) {
            $errors['delivery_address'] = 'Please enter complete house/flat no., society & street address.';
        }
        if (strlen($form['delivery_city']) < 2) {
            $errors['delivery_city'] = 'Please enter your city.';
        }
        if ($form['delivery_pincode'] !== '' && !preg_match('/^\d{6}$/', $form['delivery_pincode'])) {
            $errors['delivery_pincode'] = 'Pincode must be 6 digits.';
        }
    }

    // Validate required delivery date & time (at least 2-3 hours in advance)
    $reqDateTime = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i',
        $form['requested_delivery_date'] . ' ' . $form['requested_delivery_time'],
        new DateTimeZone('Asia/Kolkata')
    );
    if (!$reqDateTime) {
        $errors['requested_delivery_date'] = 'Please select a valid delivery/pickup date and time.';
    } else {
        $minAllowedTs = time() + $minLeadSeconds;
        if ($reqDateTime->getTimestamp() < $minAllowedTs) {
            $errors['requested_delivery_time'] = sprintf(
                'Orders must be placed at least 2–3 hours before your requested time. Earliest available slot is %s.',
                date('d M Y, h:i A', $minAllowedTs)
            );
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $rawCart = $_SESSION['cart'] ?? [];
            if (empty($rawCart)) {
                throw new RuntimeException('Your basket is empty.');
            }

            $productIds = array_unique(array_map(fn($e) => (int)$e['product_id'], $rawCart));
            sort($productIds);
            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
            $lockStmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders) AND is_active = 1 FOR UPDATE");
            $lockStmt->execute($productIds);

            $lockedProducts = [];
            foreach ($lockStmt->fetchAll() as $row) {
                $lockedProducts[(int)$row['id']] = $row;
            }

            $orderItemsData = [];
            $stockToDeductByProduct = [];
            $subtotal = 0.0;

            foreach ($rawCart as $entry) {
                $pid = (int)$entry['product_id'];
                $unitCode = (string)$entry['unit_code'];
                $qty = max(1, (int)$entry['quantity']);

                if (!isset($lockedProducts[$pid])) {
                    throw new RuntimeException('One of the vegetables in your basket is no longer available.');
                }
                $product = $lockedProducts[$pid];
                $options = getProductUnitOptions($product);
                if (!isset($options[$unitCode])) {
                    throw new RuntimeException('Invalid pack size for ' . $product['name']);
                }

                $opt = $options[$unitCode];
                $stockConsumed = round($opt['stock_per_unit'] * $qty, 2);
                $stockToDeductByProduct[$pid] = ($stockToDeductByProduct[$pid] ?? 0.0) + $stockConsumed;

                $lineTotal = round($opt['price'] * $qty, 2);
                $subtotal += $lineTotal;

                $orderItemsData[] = [
                    'product_id'     => $pid,
                    'product_name'   => $product['name'],
                    'unit_label'     => $opt['label'],
                    'unit_code'      => $unitCode,
                    'unit_price'     => $opt['price'],
                    'quantity'       => $qty,
                    'stock_consumed' => $stockConsumed,
                    'line_total'     => $lineTotal,
                ];
            }

            foreach ($stockToDeductByProduct as $pid => $needed) {
                $avail = (float)$lockedProducts[$pid]['stock_qty'];
                if ($avail <= 0 || $needed > $avail + 0.0001) {
                    $unitWord = $lockedProducts[$pid]['unit_type'] === 'piece' ? 'pieces' : 'kg';
                    throw new RuntimeException(sprintf(
                        '%s only has %s %s available in stock.',
                        $lockedProducts[$pid]['name'],
                        formatQty($avail),
                        $unitWord
                    ));
                }
            }

            $subtotal = round($subtotal, 2);
            $deliveryCharge = $isPickup ? 0.00 : calculateDeliveryCharge($subtotal, $settings);
            $totalAmount = round($subtotal + $deliveryCharge, 2);
            $orderNumber = 'SS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $finalArea = $form['area_locality'] === '__outside__' ? 'Outside 10 km (Shop Pickup)' : $form['area_locality'];
            $finalAddress = $isPickup
                ? "SHOP PICKUP — Shantilal & Son's, Vastrapur, Ahmedabad, Gujarat"
                : $form['delivery_address'];
            $finalCity = $isPickup ? 'Ahmedabad' : $form['delivery_city'];
            $finalPincode = $isPickup ? '380015' : ($form['delivery_pincode'] ?: '380015');

            $dbPayMethod = $form['payment_method'] === 'upi' ? 'online' : 'cod';
            $dbPayStatus = $form['payment_method'] === 'upi' ? 'pending_verification' : 'cod_pending';

            $ordIns = $pdo->prepare('
                INSERT INTO orders (
                    order_number, customer_id, customer_name, customer_mobile,
                    delivery_address, delivery_city, delivery_pincode,
                    delivery_type, area_locality, requested_delivery_date, requested_delivery_time,
                    service_area_verified, order_notes,
                    subtotal, delivery_charge, total_amount,
                    payment_method, payment_status, order_status, stock_deducted
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ordIns->execute([
                $orderNumber,
                $customer ? (int)$customer['id'] : null,
                $form['customer_name'],
                $normalizedMobile,
                $finalAddress,
                $finalCity,
                $finalPincode,
                $form['delivery_type'],
                $finalArea,
                $form['requested_delivery_date'],
                $form['requested_delivery_time'],
                $isPickup ? 1 : 0,
                $form['order_notes'] ?: null,
                $subtotal,
                $deliveryCharge,
                $totalAmount,
                $dbPayMethod,
                $dbPayStatus,
                'Pending',
                1,
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $itemIns = $pdo->prepare('
                INSERT INTO order_items (
                    order_id, product_id, product_name, unit_label, unit_code,
                    unit_price, quantity, stock_consumed, line_total
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($orderItemsData as $it) {
                $itemIns->execute([
                    $orderId,
                    $it['product_id'],
                    $it['product_name'],
                    $it['unit_label'],
                    $it['unit_code'],
                    $it['unit_price'],
                    $it['quantity'],
                    $it['stock_consumed'],
                    $it['line_total'],
                ]);
            }

            // Deduct stock atomically
            $deductStmt = $pdo->prepare('UPDATE products SET stock_qty = GREATEST(0, stock_qty - ?) WHERE id = ?');
            foreach ($stockToDeductByProduct as $pid => $deductQty) {
                $deductStmt->execute([$deductQty, $pid]);
            }

            $pdo->prepare('
                INSERT INTO payments (order_id, gateway, gateway_mode, amount, currency, status)
                VALUES (?, ?, ?, ?, ?, ?)
            ')->execute([
                $orderId,
                $form['payment_method'] === 'upi' ? 'upi_whatsapp' : 'cod',
                'live',
                $totalAmount,
                'INR',
                $dbPayStatus,
            ]);

            $pdo->commit();

            $_SESSION['cart'] = [];
            if (!isset($_SESSION['recent_orders']) || !is_array($_SESSION['recent_orders'])) {
                $_SESSION['recent_orders'] = [];
            }
            $_SESSION['recent_orders'][] = $orderNumber;

            setFlash('success', 'Order saved! Click "Send Order on WhatsApp" below and press Send in WhatsApp.');
            redirect(BASE_URL . '/order_confirmation.php?order=' . urlencode($orderNumber) . '&wa=1');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['general'] = $e->getMessage();
        }
    }
}

$pageTitle = "Checkout — Shantilal & Son's";
require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>Place Your Vegetable Order</h2>
                <p>No account required &bull; Home Delivery (within 10 km of Vastrapur) or Free Shop Pickup</p>
            </div>
            <a href="<?= BASE_URL ?>/cart.php" class="btn btn-ghost btn-sm">&larr; Back to Basket</a>
        </div>

        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" id="checkoutForm" novalidate>
            <?= csrfField() ?>
            <div class="split-layout">
                <div class="card">
                    <h3 style="margin-top:0;">1. Delivery or Shop Pickup Option</h3>
                    <div class="fulfill-grid">
                        <label class="pay-option js-fulfill-opt <?= $form['delivery_type'] === 'home_delivery' ? 'selected' : '' ?>" style="margin-bottom:0;">
                            <input type="radio" name="delivery_type" value="home_delivery" <?= $form['delivery_type'] === 'home_delivery' ? 'checked' : '' ?>>
                            <div>
                                <strong>🚚 Home Delivery</strong>
                                <div style="font-size:0.82rem; color:var(--gray-600);">
                                    Within 10 km of Vastrapur (<?= $cart['delivery_charge'] == 0 ? 'FREE' : formatINR($cart['delivery_charge']) ?>)
                                </div>
                            </div>
                        </label>
                        <label class="pay-option js-fulfill-opt <?= $form['delivery_type'] === 'shop_pickup' ? 'selected' : '' ?>" style="margin-bottom:0;">
                            <input type="radio" name="delivery_type" value="shop_pickup" <?= $form['delivery_type'] === 'shop_pickup' ? 'checked' : '' ?>>
                            <div>
                                <strong>🏪 Shop Pickup (FREE)</strong>
                                <div style="font-size:0.82rem; color:var(--gray-600);">
                                    Collect at Shantilal &amp; Son's, Vastrapur, Ahmedabad
                                </div>
                            </div>
                        </label>
                    </div>

                    <div id="pickupNoticeBox" class="alert alert-success" style="display:<?= $form['delivery_type'] === 'shop_pickup' ? 'block' : 'none' ?>;">
                        🏪 <strong>Shop Pickup Selected:</strong> Collect your fresh packed vegetables from
                        <strong>Shantilal &amp; Son's, Vastrapur, Ahmedabad</strong>. Zero delivery charge!
                    </div>

                    <div id="outsideZoneAlert" class="alert alert-error" style="display:none;">
                        ⚠️ Home Delivery is only available within our configured 10 km service area around Vastrapur, Ahmedabad.
                        Please switch to <strong>Shop Pickup</strong> to complete your order.
                    </div>

                    <h3 style="margin-top:1rem;">2. Customer &amp; Delivery Details</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="customer_name">Full Name *</label>
                            <input type="text" id="customer_name" name="customer_name" class="form-control"
                                   placeholder="e.g. Ramesh Patel" value="<?= e($form['customer_name']) ?>" required>
                            <?php if (!empty($errors['customer_name'])): ?><span class="form-error"><?= e($errors['customer_name']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="customer_mobile">Mobile Number (10 digits) *</label>
                            <input type="tel" id="customer_mobile" name="customer_mobile" class="form-control"
                                   placeholder="e.g. 9876543210" value="<?= e($form['customer_mobile']) ?>" required>
                            <?php if (!empty($errors['customer_mobile'])): ?><span class="form-error"><?= e($errors['customer_mobile']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group full">
                            <label for="area_locality">Area / Locality (10 km Service Area Check) *</label>
                            <select id="area_locality" name="area_locality" class="form-control" required>
                                <option value="">-- Select Your Area / Locality --</option>
                                <?php foreach ($allowedAreas as $area): ?>
                                    <option value="<?= e($area) ?>" <?= $form['area_locality'] === $area ? 'selected' : '' ?>>
                                        <?= e($area) ?> (Within 10 km delivery zone)
                                    </option>
                                <?php endforeach; ?>
                                <option value="__outside__" <?= $form['area_locality'] === '__outside__' ? 'selected' : '' ?>>
                                    Other Area (Outside 10 km — Shop Pickup Only)
                                </option>
                            </select>
                            <small style="color:var(--gray-500); font-size:0.78rem;">
                                Service area eligibility uses our configurable ~10 km Vastrapur locality list (no automated map-distance calculation). Admin verifies the address after order placement.
                            </small>
                            <?php if (!empty($errors['area_locality'])): ?><span class="form-error"><?= e($errors['area_locality']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group full js-address-field">
                            <label for="delivery_address">Complete Delivery Address *</label>
                            <textarea id="delivery_address" name="delivery_address" rows="3" class="form-control"
                                      placeholder="Flat / Bungalow No., Society Name, Landmark, Street"><?= e($form['delivery_address']) ?></textarea>
                            <?php if (!empty($errors['delivery_address'])): ?><span class="form-error"><?= e($errors['delivery_address']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group js-address-field">
                            <label for="delivery_city">City *</label>
                            <input type="text" id="delivery_city" name="delivery_city" class="form-control"
                                   value="<?= e($form['delivery_city']) ?>">
                            <?php if (!empty($errors['delivery_city'])): ?><span class="form-error"><?= e($errors['delivery_city']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group js-address-field">
                            <label for="delivery_pincode">Pincode (Optional / 6 digits)</label>
                            <input type="text" id="delivery_pincode" name="delivery_pincode" class="form-control"
                                   placeholder="380015" maxlength="6" value="<?= e($form['delivery_pincode']) ?>">
                            <?php if (!empty($errors['delivery_pincode'])): ?><span class="form-error"><?= e($errors['delivery_pincode']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="requested_delivery_date">Required Delivery / Pickup Date *</label>
                            <input type="date" id="requested_delivery_date" name="requested_delivery_date"
                                   class="form-control" min="<?= date('Y-m-d') ?>"
                                   value="<?= e($form['requested_delivery_date']) ?>" required>
                            <?php if (!empty($errors['requested_delivery_date'])): ?><span class="form-error"><?= e($errors['requested_delivery_date']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="requested_delivery_time">Required Delivery / Pickup Time *</label>
                            <input type="time" id="requested_delivery_time" name="requested_delivery_time"
                                   class="form-control" value="<?= e($form['requested_delivery_time']) ?>" required>
                            <small style="color:var(--green-800); font-size:0.78rem;">
                                Must be at least 2–3 hours from now (earliest: <?= date('d M, h:i A', $earliestTs) ?>).
                            </small>
                            <?php if (!empty($errors['requested_delivery_time'])): ?><span class="form-error"><?= e($errors['requested_delivery_time']) ?></span><?php endif; ?>
                        </div>

                        <div class="form-group full">
                            <label for="order_notes">Special Instructions (Optional)</label>
                            <input type="text" id="order_notes" name="order_notes" class="form-control"
                                   placeholder="e.g. Ring bell, pack coriander separately" value="<?= e($form['order_notes']) ?>">
                        </div>
                    </div>

                    <h3 style="margin-top:1.5rem;">3. Payment Option</h3>
                    <label class="pay-option js-pay-opt <?= $form['payment_method'] === 'cod' ? 'selected' : '' ?>">
                        <input type="radio" name="payment_method" value="cod" <?= $form['payment_method'] === 'cod' ? 'checked' : '' ?>>
                        <div>
                            <strong>Cash on Delivery</strong>
                            <div style="font-size:0.84rem; color:var(--gray-600);">
                                Pay cash when your fresh vegetables are delivered (or at our Vastrapur shop counter for Shop Pickup).
                            </div>
                        </div>
                    </label>

                    <label class="pay-option js-pay-opt <?= $form['payment_method'] === 'upi' ? 'selected' : '' ?>">
                        <input type="radio" name="payment_method" value="upi" <?= $form['payment_method'] === 'upi' ? 'checked' : '' ?>>
                        <div>
                            <strong>UPI Payment</strong>
                            <div style="font-size:0.84rem; color:var(--gray-600);">
                                Pay via GPay, PhonePe, Paytm or BHIM to <code><?= e($settings['upi_id'] ?? 'shantilalsons@upi') ?></code> and confirm via WhatsApp.
                            </div>
                        </div>
                    </label>
                </div>

                <aside class="card">
                    <h3 style="margin-top:0;">Order Summary</h3>
                    <div style="max-height: 290px; overflow-y:auto; margin-bottom:1rem;">
                        <?php foreach ($cart['items'] as $it): ?>
                            <div style="display:flex; justify-content:space-between; gap:0.75rem; padding:0.55rem 0; border-bottom:1px solid var(--gray-100); font-size:0.9rem;">
                                <div>
                                    <strong><?= e($it['name']) ?></strong>
                                    <div style="font-size:0.78rem; color:var(--gray-500);">
                                        <?= e($it['unit_label']) ?> &times; <?= (int)$it['quantity'] ?> (<?= formatINR($it['unit_price']) ?> each)
                                    </div>
                                </div>
                                <strong><?= formatINR($it['line_total']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="summary-row">
                        <span>Subtotal</span>
                        <strong><?= formatINR($cart['subtotal']) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Delivery Charge</span>
                        <strong id="checkoutDeliveryText"><?= $cart['delivery_charge'] == 0 ? 'FREE' : formatINR($cart['delivery_charge']) ?></strong>
                    </div>
                    <div class="summary-row total">
                        <span>Grand Total</span>
                        <span id="checkoutTotalText"><?= formatINR($cart['grand_total']) ?></span>
                    </div>

                    <button type="submit" id="placeOrderBtn" class="btn btn-primary btn-lg" style="width:100%; margin-top:1.1rem;">
                        Save Order &amp; Continue to WhatsApp &rarr;
                    </button>
                    <p style="font-size:0.78rem; color:var(--gray-500); margin:0.75rem 0 0; text-align:center;">
                        After saving your order, WhatsApp will open with your pre-filled order message. Press <strong>Send</strong> in WhatsApp.
                    </p>
                </aside>
            </div>
        </form>
    </div>
</section>

<script>
(function () {
    const subtotal = <?= json_encode((float)$cart['subtotal']) ?>;
    const baseDelivery = <?= json_encode((float)$cart['delivery_charge']) ?>;
    const minLeadMs = <?= json_encode($minLeadSeconds * 1000) ?>;
    const fmt = (v) => '₹' + Number(v).toFixed(2);

    const areaSelect = document.getElementById('area_locality');
    const outsideAlert = document.getElementById('outsideZoneAlert');
    const placeBtn = document.getElementById('placeOrderBtn');

    function syncFulfillment() {
        const picked = document.querySelector('input[name="delivery_type"]:checked');
        const isPickup = picked && picked.value === 'shop_pickup';
        const isOutside = areaSelect && areaSelect.value === '__outside__';

        document.querySelectorAll('.js-fulfill-opt').forEach((el) => el.classList.remove('selected'));
        if (picked) picked.closest('.js-fulfill-opt').classList.add('selected');

        document.querySelectorAll('.js-address-field').forEach((el) => {
            el.style.display = isPickup ? 'none' : '';
        });

        const notice = document.getElementById('pickupNoticeBox');
        if (notice) notice.style.display = isPickup ? 'block' : 'none';

        const blocked = !isPickup && isOutside;
        if (outsideAlert) outsideAlert.style.display = blocked ? 'block' : 'none';
        if (placeBtn) placeBtn.disabled = blocked;

        const deliv = isPickup ? 0 : baseDelivery;
        document.getElementById('checkoutDeliveryText').textContent = deliv === 0 ? 'FREE' : fmt(deliv);
        document.getElementById('checkoutTotalText').textContent = fmt(subtotal + deliv);
    }

    document.querySelectorAll('input[name="delivery_type"]').forEach((r) => r.addEventListener('change', syncFulfillment));
    if (areaSelect) areaSelect.addEventListener('change', syncFulfillment);
    syncFulfillment();

    document.querySelectorAll('.js-pay-opt input[type="radio"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            document.querySelectorAll('.js-pay-opt').forEach((opt) => opt.classList.remove('selected'));
            radio.closest('.js-pay-opt').classList.add('selected');
        });
    });

    const form = document.getElementById('checkoutForm');
    if (form) {
        form.addEventListener('submit', (e) => {
            const d = document.getElementById('requested_delivery_date').value;
            const t = document.getElementById('requested_delivery_time').value;
            if (d && t) {
                const chosen = new Date(d + 'T' + t + ':00');
                if (chosen.getTime() < Date.now() + minLeadMs) {
                    e.preventDefault();
                    alert('Please choose a delivery/pickup time at least 2–3 hours from now.');
                }
            }
        });
    }
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
