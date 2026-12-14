<?php
require_once __DIR__ . '/config/app.php';
$pdo = getDB();
$settings = getSettings();
$pageTitle = 'Shop Fresh Vegetables — ' . ($settings['store_name'] ?? "Shantilal & Son's");

$q        = trim((string)($_GET['q'] ?? ''));
$catId    = (int)($_GET['category'] ?? 0);
$inStock  = isset($_GET['in_stock']) ? (int)$_GET['in_stock'] : 0;
$unitType = (string)($_GET['unit_type'] ?? '');
$sort     = (string)($_GET['sort'] ?? 'featured');

$categories = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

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
    default      => 'p.stock_qty > 0 DESC, p.is_featured DESC, p.id DESC',
};

$sql = "SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>Fresh Vegetables Market</h2>
                <p>Showing <?= count($products) ?> fresh vegetable<?= count($products) === 1 ? '' : 's' ?></p>
            </div>
            <?php if ($q !== '' || $catId > 0 || $inStock === 1 || $unitType !== ''): ?>
                <a href="<?= BASE_URL ?>/shop.php" class="btn btn-ghost btn-sm">Clear Filters</a>
            <?php endif; ?>
        </div>

        <form method="get" action="<?= BASE_URL ?>/shop.php" class="filter-bar" id="shopFilterForm">
            <div class="filter-group" style="flex:1;">
                <input type="text" name="q" value="<?= e($q) ?>" class="form-control filter-search-input"
                       placeholder="Search vegetable (e.g., Tamatar, Palak, Bhindi)...">
                <select name="category" class="form-control filter-select" onchange="this.form.submit()">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['icon'] . ' ' . $c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="unit_type" class="form-control filter-select" onchange="this.form.submit()">
                    <option value="">All Pack Types</option>
                    <option value="weight" <?= $unitType === 'weight' ? 'selected' : '' ?>>By Weight (kg / 500g)</option>
                    <option value="piece" <?= $unitType === 'piece' ? 'selected' : '' ?>>Per Piece</option>
                    <option value="both" <?= $unitType === 'both' ? 'selected' : '' ?>>Weight &amp; Piece</option>
                </select>
            </div>

            <div class="filter-group">
                <label style="display:inline-flex; align-items:center; gap:0.4rem; font-size:0.88rem; font-weight:600; cursor:pointer; min-height:44px;">
                    <input type="checkbox" name="in_stock" value="1" <?= $inStock === 1 ? 'checked' : '' ?> onchange="this.form.submit()">
                    In Stock Only
                </label>
                <select name="sort" class="form-control filter-select" onchange="this.form.submit()">
                    <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Recommended</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                    <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name: A to Z</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Arrivals</option>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
            </div>
        </form>

        <?php if (empty($products)): ?>
            <div class="card" style="text-align:center; padding: 3rem 1.5rem;">
                <div style="font-size: 2.8rem; margin-bottom: 0.5rem;">🥦</div>
                <h3>No matching vegetables found</h3>
                <p style="color: var(--gray-600);">Try clearing your search or selecting another category.</p>
                <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary">Browse All Vegetables</a>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($products as $p): ?>
                    <?php require __DIR__ . '/includes/product_card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
