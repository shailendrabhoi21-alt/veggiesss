<?php
/**
 * Core application helpers, session bootstrap, CSRF protection, and business rules.
 */

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/payment.php';

define('APP_NAME', "Shantilal & Son's");
define('APP_TAGLINE', 'Fresh Sabzi, Fresh Life');
define('APP_LOCATION', 'Vastrapur, Ahmedabad, Gujarat, India');
define('BASE_URL', '/veggies');
define('UPLOAD_DIR', __DIR__ . '/../uploads/products/');
define('UPLOAD_WEB_PATH', BASE_URL . '/uploads/products/');
define('ASSETS_WEB_PATH', BASE_URL . '/assets/');

/**
 * HTML escape shorthand.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format amount in Indian Rupees.
 */
function formatINR(float $amount): string
{
    return '₹' . number_format($amount, 2);
}

/**
 * Format stock quantity nicely (removes unnecessary trailing .00).
 */
function formatQty(float $qty): string
{
    if (abs($qty - round($qty)) < 0.001) {
        return (string)(int)round($qty);
    }
    return rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.');
}

/**
 * Generate or return the session CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render hidden CSRF input field.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Validate submitted CSRF token.
 */
function verifyCsrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Require valid CSRF on POST requests.
 */
function requireCsrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCsrf($token)) {
        http_response_code(403);
        die('Invalid or expired security token. Please refresh the page and try again.');
    }
}

/**
 * Flash message helpers.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Redirect helper.
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Default Store Settings / Business Information (Phase 4 initial values).
 */
function getDefaultStoreSettings(): array
{
    return [
        'store_name'            => "Shantilal & Son's",
        'business_type'         => 'Fresh Vegetable Shop',
        'store_tagline'         => 'Fresh Sabzi, Fresh Life',
        'shop_description'      => 'Fresh Sabzi, Fresh Life — Fresh daily vegetables with Home Delivery & Shop Pickup in Vastrapur, Ahmedabad.',
        'store_phone'           => '9898150223',
        'alternate_phone'       => '',
        'store_email'           => 'shantilalsveggies@gmail.com',
        'whatsapp_number'       => '919898150223',
        'shop_number'           => 'Shop No. 1',
        'building_name'         => 'Amar Complex',
        'road_name'             => 'Sandesh Press Road',
        'landmark_1'            => 'Magson Store',
        'landmark_2'            => 'Seema Tailor',
        'opposite_landmark'     => 'Jivabhai Tower',
        'area'                  => 'Vastrapur',
        'city'                  => 'Ahmedabad',
        'state'                 => 'Gujarat',
        'pincode'               => '380015',
        'country'               => 'India',
        'store_address'         => 'Shop No. 1, Amar Complex, Sandesh Press Road, Near Magson Store & Seema Tailor, Opposite Jivabhai Tower, Vastrapur, Ahmedabad, Gujarat – 380015, India.',
        'google_maps_url'       => '',
        'google_maps_embed_url' => '',
        'show_phone'            => '1',
        'show_email'            => '1',
        'show_address'          => '1',
        'show_whatsapp'         => '1',
        'show_location_button'  => '1',
        'delivery_charge'       => '30.00',
        'free_delivery_above'   => '499.00',
        'min_lead_hours'        => '2.5',
        'service_areas'         => "Vastrapur\nBodakdev\nSatellite\nThaltej\nGurukul\nMemnagar\nNavrangpura\nPrahlad Nagar\nAmbawadi\nPaldi\nGulbai Tekra\nJudges Bungalow\nDrive-In Road\nSola\nScience City\nGhatlodia\nNaranpura\nUsmanpura\nVasna\nShyamal\nJodhpur\nSG Highway (Vastrapur-Thaltej)",
        'upi_id'                => 'shantilalsons@upi',
        'upi_merchant_name'     => "Shantilal & Son's",
    ];
}

/**
 * Load store settings as key => value array (cached per request).
 */
function getSettings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $pdo = getDB();
    $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    $dbValues = [];
    foreach ($rows as $row) {
        $dbValues[$row['setting_key']] = $row['setting_value'];
    }

    $defaults = getDefaultStoreSettings();
    $isV2Initialized = ($dbValues['store_settings_v2'] ?? '') === '1';

    // If Store Settings v2 has not been explicitly saved yet, upgrade untouched legacy placeholders cleanly
    if (!$isV2Initialized) {
        $legacyPhone = ['+91 98765 43210', '919876543210', '9876543210', ''];
        if (in_array(trim((string)($dbValues['store_phone'] ?? '')), $legacyPhone, true)) {
            $dbValues['store_phone'] = $defaults['store_phone'];
        }
        if (trim((string)($dbValues['whatsapp_number'] ?? '')) === '919876543210') {
            $dbValues['whatsapp_number'] = $defaults['whatsapp_number'];
        }
        $legacyEmails = ['orders@freshveggies.in', 'orders@shantilalsons.in', ''];
        if (in_array(strtolower(trim((string)($dbValues['store_email'] ?? ''))), $legacyEmails, true)) {
            $dbValues['store_email'] = $defaults['store_email'];
        }
        $addr = (string)($dbValues['store_address'] ?? '');
        if ($addr === '' || str_contains($addr, 'Bengaluru') || str_contains($addr, 'Indiranagar') || $addr === 'Vastrapur, Ahmedabad, Gujarat 380015, India') {
            $dbValues['store_address'] = $defaults['store_address'];
        }
        if (in_array((string)($dbValues['store_name'] ?? ''), ['', 'Fresh Veggies'], true)) {
            $dbValues['store_name'] = $defaults['store_name'];
        }
        if (str_contains((string)($dbValues['store_tagline'] ?? ''), 'Indian sabzi & organic greens') || str_contains((string)($dbValues['store_tagline'] ?? ''), 'Home Delivery & Shop Pickup in Vastrapur')) {
            $dbValues['store_tagline'] = $defaults['store_tagline'];
        }
    }

    $cache = array_merge($defaults, $dbValues);
    if (($cache['upi_id'] ?? '') === 'freshveggies@upi') {
        $cache['upi_id'] = $defaults['upi_id'];
    }
    if (($cache['upi_merchant_name'] ?? '') === 'Fresh Veggies India') {
        $cache['upi_merchant_name'] = $defaults['upi_merchant_name'];
    }
    if ((float)($cache['min_lead_hours'] ?? 0) <= 0) {
        $cache['min_lead_hours'] = $defaults['min_lead_hours'];
    }
    return $cache;
}

/**
 * Format phone number into clickable tel: href (+91XXXXXXXXXX for 10-digit Indian numbers).
 */
function formatTelHref(?string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if ($digits === '') {
        return null;
    }
    if (strlen($digits) === 10) {
        return 'tel:+91' . $digits;
    }
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        return 'tel:+' . $digits;
    }
    return 'tel:+' . $digits;
}

/**
 * Check whether WhatsApp contact/ordering is enabled and has a configured number.
 */
function isWhatsappEnabled(array $settings): bool
{
    if (($settings['show_whatsapp'] ?? '1') !== '1') {
        return false;
    }
    $digits = preg_replace('/\D+/', '', (string)($settings['whatsapp_number'] ?? ''));
    return strlen($digits) >= 10;
}

/**
 * Validate Google Maps Direct URL (http/https).
 */
function isValidGoogleMapsUrl(?string $url): bool
{
    $u = trim((string)$url);
    if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

/**
 * Validate optional Google Maps Embed URL (https Google Maps embed domain).
 */
function isValidGoogleMapsEmbedUrl(?string $url): bool
{
    $u = trim((string)$url);
    if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    $host = strtolower((string)parse_url($u, PHP_URL_HOST));
    return $scheme === 'https' && (str_contains($host, 'google.') || str_contains($host, 'goo.gl'));
}

/**
 * Compose full formatted shop address from structured components.
 */
function composeFullShopAddress(array $d): string
{
    $parts = [];
    if (!empty($d['shop_number'])) $parts[] = trim((string)$d['shop_number']);
    if (!empty($d['building_name'])) $parts[] = trim((string)$d['building_name']);
    if (!empty($d['road_name'])) $parts[] = trim((string)$d['road_name']);

    $landmarks = array_filter([
        trim((string)($d['landmark_1'] ?? '')),
        trim((string)($d['landmark_2'] ?? '')),
    ], fn($v) => $v !== '');
    if (!empty($landmarks)) {
        $parts[] = 'Near ' . implode(' & ', $landmarks);
    }
    if (!empty($d['opposite_landmark'])) {
        $parts[] = 'Opposite ' . trim((string)$d['opposite_landmark']);
    }
    if (!empty($d['area'])) $parts[] = trim((string)$d['area']);
    if (!empty($d['city'])) $parts[] = trim((string)$d['city']);

    $statePin = trim((string)($d['state'] ?? ''));
    $pin = trim((string)($d['pincode'] ?? ''));
    if ($statePin !== '' && $pin !== '') {
        $parts[] = $statePin . ' – ' . $pin;
    } elseif ($statePin !== '') {
        $parts[] = $statePin;
    } elseif ($pin !== '') {
        $parts[] = $pin;
    }

    if (!empty($d['country'])) $parts[] = trim((string)$d['country']);

    return $parts ? (implode(', ', $parts) . '.') : '';
}

/**
 * Safely ensure the existing MySQL `orders` table supports guest checkout,
 * locality/area, requested delivery date/time, and admin area verification.
 * Runs idempotently without modifying or deleting any existing records.
 */
function ensureWhatsAppOrderSchema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $cols = [];
    foreach ($pdo->query('SHOW COLUMNS FROM orders')->fetchAll() as $c) {
        $cols[$c['Field']] = $c;
    }

    if (isset($cols['customer_id']) && strtoupper((string)$cols['customer_id']['Null']) === 'NO') {
        $pdo->exec('ALTER TABLE orders MODIFY customer_id INT UNSIGNED NULL');
    }
    if (!isset($cols['delivery_type'])) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_type VARCHAR(20) NOT NULL DEFAULT 'home_delivery' AFTER delivery_pincode");
    }
    if (!isset($cols['area_locality'])) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN area_locality VARCHAR(120) NOT NULL DEFAULT '' AFTER delivery_type");
    }
    if (!isset($cols['requested_delivery_date'])) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN requested_delivery_date DATE DEFAULT NULL AFTER area_locality');
    }
    if (!isset($cols['requested_delivery_time'])) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN requested_delivery_time VARCHAR(20) DEFAULT NULL AFTER requested_delivery_date');
    }
    if (!isset($cols['service_area_verified'])) {
        $pdo->exec('ALTER TABLE orders ADD COLUMN service_area_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER requested_delivery_time');
    }
}

/**
 * Return configured delivery localities within the ~10 km Vastrapur service area.
 */
function getAllowedServiceAreas(array $settings): array
{
    $raw = (string)($settings['service_areas'] ?? '');
    $parts = preg_split('/[\r\n,]+/', $raw);
    $areas = [];
    foreach ($parts as $p) {
        $clean = trim($p);
        if ($clean !== '') {
            $areas[] = $clean;
        }
    }
    return array_values(array_unique($areas));
}

function isAreaWithinServiceZone(string $area, array $settings): bool
{
    $needle = strtolower(trim($area));
    if ($needle === '') {
        return false;
    }
    foreach (getAllowedServiceAreas($settings) as $allowed) {
        if (strtolower($allowed) === $needle) {
            return true;
        }
    }
    return false;
}

/**
 * Build complete pre-filled WhatsApp order message for Shantilal & Son's.
 */
function buildOrderWhatsAppMessage(array $order, array $items, array $settings): string
{
    $shopName = $settings['store_name'] ?? "Shantilal & Son's";
    $isPickup = ($order['delivery_type'] ?? '') === 'shop_pickup'
        || str_starts_with((string)$order['delivery_address'], 'SHOP PICKUP');
    $payLabel = $order['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment';

    $lines = [
        "Namaste {$shopName}!",
        "*New Vegetable Order*",
        "Order No: {$order['order_number']}",
        "",
        "*Customer Details:*",
        "Name: {$order['customer_name']}",
        "Mobile: {$order['customer_mobile']}",
        "Option: " . ($isPickup ? 'Shop Pickup (Vastrapur, Ahmedabad)' : 'Home Delivery'),
        "Area / Locality: " . ($order['area_locality'] ?: 'Vastrapur, Ahmedabad'),
        "Address: {$order['delivery_address']}, {$order['delivery_city']} - {$order['delivery_pincode']}",
    ];

    if (!empty($order['requested_delivery_date']) || !empty($order['requested_delivery_time'])) {
        $dateFmt = !empty($order['requested_delivery_date'])
            ? date('d M Y', strtotime($order['requested_delivery_date']))
            : '';
        $timeFmt = !empty($order['requested_delivery_time'])
            ? date('h:i A', strtotime($order['requested_delivery_time']))
            : '';
        $lines[] = "Requested Delivery/Pickup: " . trim($dateFmt . ' at ' . $timeFmt);
    }

    $lines[] = "";
    $lines[] = "*Selected Vegetables:*";
    foreach ($items as $idx => $it) {
        $num = $idx + 1;
        $lines[] = sprintf(
            "%d. %s (%s) x %d @ %s = %s",
            $num,
            $it['product_name'],
            $it['unit_label'],
            (int)$it['quantity'],
            formatINR((float)$it['unit_price']),
            formatINR((float)$it['line_total'])
        );
    }

    $lines[] = "";
    $lines[] = "Subtotal: " . formatINR((float)$order['subtotal']);
    $lines[] = "Delivery Charges: " . ((float)$order['delivery_charge'] == 0 ? 'FREE' : formatINR((float)$order['delivery_charge']));
    $lines[] = "*Grand Total: " . formatINR((float)$order['total_amount']) . "*";
    $lines[] = "Payment Method: {$payLabel}";

    if (!empty($order['order_notes'])) {
        $lines[] = "Notes: {$order['order_notes']}";
    }

    return implode("\n", $lines);
}

/**
 * Verify whether current visitor is authorized to view a customer order receipt.
 */
function canAccessOrder(array $order): bool
{
    $recent = $_SESSION['recent_orders'] ?? [];
    if (is_array($recent) && in_array($order['order_number'], $recent, true)) {
        return true;
    }
    $cust = currentCustomer();
    if ($cust && !empty($order['customer_id']) && (int)$order['customer_id'] === (int)$cust['id']) {
        return true;
    }
    return false;
}

/**
 * Supported customer order statuses.
 */
function getAllowedOrderStatuses(): array
{
    return ['Pending', 'Confirmed', 'Preparing', 'Delivered', 'Cancelled'];
}

/**
 * Map order status to admin badge CSS class.
 */
function adminOrderStatusBadgeClass(string $status): string
{
    return match ($status) {
        'Confirmed' => 'badge-blue',
        'Preparing' => 'badge-purple',
        'Delivered' => 'badge-green',
        'Cancelled' => 'badge-red',
        default     => 'badge-amber',
    };
}

/**
 * Update an order's status transactionally and restore/deduct stock consistently.
 *
 * @return array{ok:bool, message:string}
 */
function updateOrderStatusWithStock(PDO $pdo, int $orderId, string $newStatus): array
{
    if (!in_array($newStatus, getAllowedOrderStatuses(), true)) {
        return ['ok' => false, 'message' => 'Invalid order status selected.'];
    }

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $st->execute([$orderId]);
        $ord = $st->fetch();
        if (!$ord) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Order not found.'];
        }

        $stockDeducted = (int)$ord['stock_deducted'];

        if ($newStatus === 'Cancelled' && $stockDeducted === 1) {
            $items = $pdo->prepare('SELECT product_id, stock_consumed FROM order_items WHERE order_id = ?');
            $items->execute([$orderId]);
            $restore = $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?');
            foreach ($items->fetchAll() as $it) {
                $restore->execute([(float)$it['stock_consumed'], (int)$it['product_id']]);
            }
            $pdo->prepare('UPDATE orders SET order_status = ?, stock_deducted = 0 WHERE id = ?')
                ->execute([$newStatus, $orderId]);
            $msg = "Order #{$ord['order_number']} marked Cancelled and stock restored.";
        } elseif ($newStatus !== 'Cancelled' && $stockDeducted === 0) {
            // Re-activating a previously cancelled order: verify and deduct stock safely
            $itemsStmt = $pdo->prepare('SELECT product_id, product_name, stock_consumed FROM order_items WHERE order_id = ?');
            $itemsStmt->execute([$orderId]);
            $itemsList = $itemsStmt->fetchAll();

            $deductByPid = [];
            foreach ($itemsList as $it) {
                $pid = (int)$it['product_id'];
                $deductByPid[$pid] = ($deductByPid[$pid] ?? 0.0) + (float)$it['stock_consumed'];
            }
            if (!empty($deductByPid)) {
                $pids = array_keys($deductByPid);
                sort($pids);
                $ph = implode(',', array_fill(0, count($pids), '?'));
                $pLock = $pdo->prepare("SELECT id, name, stock_qty FROM products WHERE id IN ($ph) FOR UPDATE");
                $pLock->execute($pids);
                $locked = [];
                foreach ($pLock->fetchAll() as $row) {
                    $locked[(int)$row['id']] = $row;
                }
                foreach ($deductByPid as $pid => $needed) {
                    if (!isset($locked[$pid]) || (float)$locked[$pid]['stock_qty'] < $needed - 0.0001) {
                        throw new RuntimeException('Insufficient stock for ' . ($locked[$pid]['name'] ?? 'product') . ' to reactivate this order.');
                    }
                }
                $updStock = $pdo->prepare('UPDATE products SET stock_qty = GREATEST(0, stock_qty - ?) WHERE id = ?');
                foreach ($deductByPid as $pid => $needed) {
                    $updStock->execute([$needed, $pid]);
                }
            }

            $pdo->prepare('UPDATE orders SET order_status = ?, stock_deducted = 1 WHERE id = ?')
                ->execute([$newStatus, $orderId]);
            $msg = "Order #{$ord['order_number']} status updated to {$newStatus} and stock reserved.";
        } else {
            $pdo->prepare('UPDATE orders SET order_status = ? WHERE id = ?')
                ->execute([$newStatus, $orderId]);
            $msg = "Order #{$ord['order_number']} status updated to {$newStatus}.";
        }

        $pdo->commit();
        return ['ok' => true, 'message' => $msg];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Resolve the web URL for a product image.
 */
function productImageUrl(?string $image): string
{
    if (!$image) {
        return ASSETS_WEB_PATH . 'images/placeholder-veg.svg';
    }
    if (str_starts_with($image, 'assets/')) {
        return BASE_URL . '/' . ltrim($image, '/');
    }
    if (str_starts_with($image, 'uploads/')) {
        return BASE_URL . '/' . ltrim($image, '/');
    }
    return UPLOAD_WEB_PATH . ltrim($image, '/');
}

/**
 * Return available purchase unit options for a vegetable product.
 * Each option: ['code' => 'kg'|'500g'|'piece', 'label' => string, 'price' => float, 'stock_per_unit' => float]
 */
function getProductUnitOptions(array $product): array
{
    $options = [];
    $unitType = $product['unit_type'] ?? 'weight';

    if (in_array($unitType, ['weight', 'both'], true)) {
        if ($product['price_per_kg'] !== null && (float)$product['price_per_kg'] > 0) {
            $options['kg'] = [
                'code'           => 'kg',
                'label'          => '1 kg',
                'price'          => (float)$product['price_per_kg'],
                'stock_per_unit' => 1.00,
            ];
        }
        if ($product['price_500g'] !== null && (float)$product['price_500g'] > 0) {
            $options['500g'] = [
                'code'           => '500g',
                'label'          => '500 g',
                'price'          => (float)$product['price_500g'],
                'stock_per_unit' => 0.50,
            ];
        }
    }

    if (in_array($unitType, ['piece', 'both'], true)) {
        if ($product['price_per_piece'] !== null && (float)$product['price_per_piece'] > 0) {
            $pieceWeight = $unitType === 'both'
                ? max(0.05, (float)($product['piece_weight_kg'] ?? 0.50))
                : 1.00;
            $options['piece'] = [
                'code'           => 'piece',
                'label'          => '1 Piece',
                'price'          => (float)$product['price_per_piece'],
                'stock_per_unit' => $pieceWeight,
            ];
        }
    }

    return $options;
}

/**
 * Check if a product is considered out of stock.
 */
function isProductOutOfStock(array $product): bool
{
    $stock = (float)($product['stock_qty'] ?? 0);
    if ($stock <= 0) {
        return true;
    }
    $options = getProductUnitOptions($product);
    if (empty($options)) {
        return true;
    }
    $minUnitStock = min(array_column($options, 'stock_per_unit'));
    return $stock < $minUnitStock;
}

/**
 * Calculate delivery charge given subtotal and settings.
 */
function calculateDeliveryCharge(float $subtotal, array $settings): float
{
    if ($subtotal <= 0) {
        return 0.00;
    }
    $charge = (float)($settings['delivery_charge'] ?? 30);
    $freeAbove = (float)($settings['free_delivery_above'] ?? 499);
    if ($freeAbove > 0 && $subtotal >= $freeAbove) {
        return 0.00;
    }
    return round($charge, 2);
}

/**
 * Validate Indian 10-digit mobile number (accepts optional +91 or 0 prefix and normalizes to 10 digits).
 */
function normalizeIndianMobile(string $raw): ?string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    if (preg_match('/^[6-9]\d{9}$/', $digits)) {
        return $digits;
    }
    return null;
}

/**
 * Check customer authentication.
 */
function isCustomerLoggedIn(): bool
{
    return !empty($_SESSION['customer_id']);
}

function currentCustomer(): ?array
{
    if (!isCustomerLoggedIn()) {
        return null;
    }
    static $customer = null;
    if ($customer !== null && (int)$customer['id'] === (int)$_SESSION['customer_id']) {
        return $customer;
    }
    $stmt = getDB()->prepare('SELECT id, full_name, email, mobile, address_line, landmark, city, pincode, is_active FROM customers WHERE id = ?');
    $stmt->execute([(int)$_SESSION['customer_id']]);
    $row = $stmt->fetch();
    if (!$row || !(int)$row['is_active']) {
        unset($_SESSION['customer_id'], $_SESSION['customer_name']);
        return null;
    }
    $customer = $row;
    return $customer;
}

function requireCustomerLogin(string $redirectBack = ''): array
{
    $customer = currentCustomer();
    if (!$customer) {
        $target = BASE_URL . '/login.php';
        if ($redirectBack !== '') {
            $target .= '?redirect=' . urlencode($redirectBack);
        }
        setFlash('warning', "Please log in to your Shantilal & Son's account to continue.");
        redirect($target);
    }
    return $customer;
}

/**
 * Build WhatsApp URL with pre-filled message.
 */
function whatsappOrderUrl(string $message, array $settings): string
{
    $num = preg_replace('/\D+/', '', $settings['whatsapp_number'] ?? '');
    if ($num === '') {
        return '#';
    }
    if (strlen($num) === 10) {
        $num = '91' . $num;
    }
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($message);
}

/**
 * Build sanitized cart summary & live database-verified totals from $_SESSION['cart'].
 */
function getCartSummary(): array
{
    $cart = $_SESSION['cart'] ?? [];
    $items = [];
    $subtotal = 0.0;
    $totalCount = 0;
    $stockWarnings = [];

    if (!empty($cart)) {
        $productIds = array_unique(array_map(fn($entry) => (int)$entry['product_id'], $cart));
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $stmt = getDB()->prepare("SELECT * FROM products WHERE id IN ($placeholders) AND is_active = 1");
        $stmt->execute(array_values($productIds));
        $productsById = [];
        foreach ($stmt->fetchAll() as $p) {
            $productsById[(int)$p['id']] = $p;
        }

        // Track cumulative stock requested per product across multiple units
        $requestedStockPerProduct = [];

        foreach ($cart as $key => $entry) {
            $pid = (int)$entry['product_id'];
            $unitCode = $entry['unit_code'];
            $qty = max(1, (int)$entry['quantity']);

            if (!isset($productsById[$pid])) {
                unset($_SESSION['cart'][$key]);
                continue;
            }
            $product = $productsById[$pid];
            $options = getProductUnitOptions($product);
            if (!isset($options[$unitCode])) {
                unset($_SESSION['cart'][$key]);
                continue;
            }

            $opt = $options[$unitCode];
            $stockNeeded = round($opt['stock_per_unit'] * $qty, 2);
            $requestedStockPerProduct[$pid] = ($requestedStockPerProduct[$pid] ?? 0.0) + $stockNeeded;

            $lineTotal = round($opt['price'] * $qty, 2);
            $subtotal += $lineTotal;
            $totalCount += $qty;

            $items[] = [
                'cart_key'       => $key,
                'product_id'     => $pid,
                'name'           => $product['name'],
                'local_name'     => $product['local_name'],
                'slug'           => $product['slug'],
                'image'          => productImageUrl($product['image']),
                'unit_type'      => $product['unit_type'],
                'unit_code'      => $unitCode,
                'unit_label'     => $opt['label'],
                'unit_price'     => $opt['price'],
                'quantity'       => $qty,
                'stock_per_unit' => $opt['stock_per_unit'],
                'stock_needed'   => $stockNeeded,
                'available_stock'=> (float)$product['stock_qty'],
                'line_total'     => $lineTotal,
            ];
        }

        foreach ($requestedStockPerProduct as $pid => $needed) {
            $avail = (float)$productsById[$pid]['stock_qty'];
            if ($needed > $avail + 0.0001) {
                $unitWord = $productsById[$pid]['unit_type'] === 'piece' ? 'pieces' : 'kg';
                $stockWarnings[] = sprintf(
                    '%s: requested %s %s exceeds available stock (%s %s).',
                    $productsById[$pid]['name'],
                    formatQty($needed),
                    $unitWord,
                    formatQty($avail),
                    $unitWord
                );
            }
        }
    }

    $settings = getSettings();
    $subtotal = round($subtotal, 2);
    $deliveryCharge = calculateDeliveryCharge($subtotal, $settings);
    $grandTotal = round($subtotal + $deliveryCharge, 2);
    $freeAbove = (float)($settings['free_delivery_above'] ?? 499);
    $remainingForFree = max(0, round($freeAbove - $subtotal, 2));

    return [
        'items'              => $items,
        'item_count'         => $totalCount,
        'subtotal'           => $subtotal,
        'delivery_charge'    => $deliveryCharge,
        'grand_total'        => $grandTotal,
        'free_delivery_above'=> $freeAbove,
        'remaining_for_free' => $remainingForFree,
        'stock_warnings'     => $stockWarnings,
    ];
}
