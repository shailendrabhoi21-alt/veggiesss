<?php
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json; charset=utf-8');

$q        = trim((string)($_GET['q'] ?? ''));
$catId    = (int)($_GET['category'] ?? 0);
$inStock  = (int)($_GET['in_stock'] ?? 0);
$unitType = (string)($_GET['unit_type'] ?? '');
$sort     = (string)($_GET['sort'] ?? 'featured');

$where = ['p.is_active = 1', 'c.is_active = 1'];
$params = [];

if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.local_name LIKE ? OR p.description LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($catId > 0) {
    $where[] = 'p.category_id = ?';
    $params[] = $catId;
}

if ($inStock === 1) {
    $where[] = 'p.stock_qty > 0';
}

if (in_array($unitType, ['weight', 'piece', 'both'], true)) {
    $where[] = 'p.unit_type = ?';
    $params[] = $unitType;
}

$orderBy = match ($sort) {
    'price_asc'  => 'COALESCE(p.price_per_kg, p.price_per_piece, p.price_500g) ASC',
    'price_desc' => 'COALESCE(p.price_per_kg, p.price_per_piece, p.price_500g) DESC',
    'name_asc'   => 'p.name ASC',
    'newest'     => 'p.created_at DESC',
    default      => 'p.is_featured DESC, p.id DESC',
};

$sql = "SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy";

$stmt = getDB()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$products = [];
foreach ($rows as $p) {
    $options = getProductUnitOptions($p);
    $out = isProductOutOfStock($p);
    $products[] = [
        'id'           => (int)$p['id'],
        'name'         => $p['name'],
        'local_name'   => $p['local_name'],
        'slug'         => $p['slug'],
        'category_name'=> $p['category_name'],
        'image'        => productImageUrl($p['image']),
        'unit_type'    => $p['unit_type'],
        'stock_qty'    => (float)$p['stock_qty'],
        'out_of_stock' => $out,
        'is_featured'  => (bool)$p['is_featured'],
        'options'      => array_values($options),
    ];
}

echo json_encode(['ok' => true, 'count' => count($products), 'products' => $products]);
