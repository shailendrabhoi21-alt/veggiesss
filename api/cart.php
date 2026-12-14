<?php
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    echo json_encode(['ok' => true, 'cart' => getCartSummary()]);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Security token expired. Please reload the page.']);
    exit;
}

$action = $input['action'] ?? '';
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($action === 'clear') {
    $_SESSION['cart'] = [];
    echo json_encode(['ok' => true, 'message' => 'Cart cleared.', 'cart' => getCartSummary()]);
    exit;
}

if ($action === 'add') {
    $productId = (int)($input['product_id'] ?? 0);
    $unitCode  = (string)($input['unit_code'] ?? '');
    $quantity  = max(1, (int)($input['quantity'] ?? 1));

    $stmt = getDB()->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Vegetable not found or unavailable.']);
        exit;
    }

    $options = getProductUnitOptions($product);
    if (!isset($options[$unitCode])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Invalid pack/unit selected.']);
        exit;
    }

    $key = $productId . ':' . $unitCode;
    $existingQty = isset($_SESSION['cart'][$key]) ? (int)$_SESSION['cart'][$key]['quantity'] : 0;
    $newQty = $existingQty + $quantity;

    // Check total stock requested across all units for this product
    $requestedStock = 0.0;
    foreach ($_SESSION['cart'] as $cKey => $cEntry) {
        if ((int)$cEntry['product_id'] === $productId && $cKey !== $key) {
            $cOpt = $options[$cEntry['unit_code']] ?? null;
            if ($cOpt) {
                $requestedStock += $cOpt['stock_per_unit'] * (int)$cEntry['quantity'];
            }
        }
    }
    $requestedStock += $options[$unitCode]['stock_per_unit'] * $newQty;
    $availableStock = (float)$product['stock_qty'];

    if ($availableStock <= 0 || $requestedStock > $availableStock + 0.0001) {
        $unitWord = $product['unit_type'] === 'piece' ? 'pieces' : 'kg';
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'message' => sprintf(
                'Only %s %s of %s available in stock.',
                formatQty($availableStock),
                $unitWord,
                $product['name']
            ),
            'cart' => getCartSummary(),
        ]);
        exit;
    }

    $_SESSION['cart'][$key] = [
        'product_id' => $productId,
        'unit_code'  => $unitCode,
        'quantity'   => $newQty,
    ];

    echo json_encode([
        'ok'      => true,
        'message' => $product['name'] . ' (' . $options[$unitCode]['label'] . ') added to basket.',
        'cart'    => getCartSummary(),
    ]);
    exit;
}

if ($action === 'update') {
    $cartKey  = (string)($input['cart_key'] ?? '');
    $quantity = (int)($input['quantity'] ?? 0);

    if (!isset($_SESSION['cart'][$cartKey])) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Item not found in cart.', 'cart' => getCartSummary()]);
        exit;
    }

    if ($quantity <= 0) {
        unset($_SESSION['cart'][$cartKey]);
        echo json_encode(['ok' => true, 'message' => 'Item removed from basket.', 'cart' => getCartSummary()]);
        exit;
    }

    $entry = $_SESSION['cart'][$cartKey];
    $productId = (int)$entry['product_id'];
    $unitCode  = (string)$entry['unit_code'];

    $stmt = getDB()->prepare('SELECT * FROM products WHERE id = ? AND is_active = 1');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) {
        unset($_SESSION['cart'][$cartKey]);
        echo json_encode(['ok' => false, 'message' => 'Product is no longer available.', 'cart' => getCartSummary()]);
        exit;
    }

    $options = getProductUnitOptions($product);
    if (!isset($options[$unitCode])) {
        unset($_SESSION['cart'][$cartKey]);
        echo json_encode(['ok' => false, 'message' => 'Selected unit is unavailable.', 'cart' => getCartSummary()]);
        exit;
    }

    $requestedStock = 0.0;
    foreach ($_SESSION['cart'] as $cKey => $cEntry) {
        if ((int)$cEntry['product_id'] === $productId && $cKey !== $cartKey) {
            $cOpt = $options[$cEntry['unit_code']] ?? null;
            if ($cOpt) {
                $requestedStock += $cOpt['stock_per_unit'] * (int)$cEntry['quantity'];
            }
        }
    }
    $requestedStock += $options[$unitCode]['stock_per_unit'] * $quantity;
    $availableStock = (float)$product['stock_qty'];

    if ($requestedStock > $availableStock + 0.0001) {
        $unitWord = $product['unit_type'] === 'piece' ? 'pieces' : 'kg';
        http_response_code(409);
        echo json_encode([
            'ok' => false,
            'message' => sprintf(
                'Cannot exceed available stock (%s %s) for %s.',
                formatQty($availableStock),
                $unitWord,
                $product['name']
            ),
            'cart' => getCartSummary(),
        ]);
        exit;
    }

    $_SESSION['cart'][$cartKey]['quantity'] = $quantity;
    echo json_encode(['ok' => true, 'message' => 'Quantity updated.', 'cart' => getCartSummary()]);
    exit;
}

if ($action === 'remove') {
    $cartKey = (string)($input['cart_key'] ?? '');
    unset($_SESSION['cart'][$cartKey]);
    echo json_encode(['ok' => true, 'message' => 'Item removed.', 'cart' => getCartSummary()]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'message' => 'Unknown cart action.']);
