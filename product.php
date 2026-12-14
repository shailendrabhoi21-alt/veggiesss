<?php
require_once __DIR__ . '/config/app.php';
$pdo = getDB();
$settings = getSettings();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.id = ? AND p.is_active = 1
");
$stmt->execute([$id]);
$p = $stmt->fetch();

if (!$p) {
    setFlash('error', 'Vegetable not found.');
    redirect(BASE_URL . '/shop.php');
}

$pageTitle = $p['name'] . ' — ' . ($settings['store_name'] ?? "Shantilal & Son's");
$unitOptions = getProductUnitOptions($p);
$outOfStock = isProductOutOfStock($p);
$stockQty = (float)$p['stock_qty'];
$stockUnitLabel = $p['unit_type'] === 'piece' ? 'pieces' : 'kg';
$firstOption = !empty($unitOptions) ? reset($unitOptions) : null;

$relStmt = $pdo->prepare("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.category_id = ? AND p.id != ? AND p.is_active = 1
    ORDER BY p.stock_qty > 0 DESC, p.id DESC
    LIMIT 4
");
$relStmt->execute([(int)$p['category_id'], $id]);
$related = $relStmt->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container">
        <div style="margin-bottom: 1rem; font-size: 0.88rem; color: var(--gray-600);">
            <a href="<?= BASE_URL ?>/index.php">Home</a> &rsaquo;
            <a href="<?= BASE_URL ?>/shop.php?category=<?= (int)$p['category_id'] ?>"><?= e($p['category_name']) ?></a> &rsaquo;
            <strong><?= e($p['name']) ?></strong>
        </div>

        <div class="card product-detail-box">
            <div style="background:#f8faf8; border-radius: var(--radius-lg); overflow:hidden; border:1px solid var(--gray-200);">
                <img src="<?= e(productImageUrl($p['image'])) ?>" alt="<?= e($p['name']) ?>" class="product-detail-img">
            </div>

            <div>
                <span class="product-cat"><?= e($p['category_name']) ?></span>
                <h1 style="margin:0.25rem 0 0.25rem; font-size:2rem; color:var(--green-950);"><?= e($p['name']) ?></h1>
                <?php if (!empty($p['local_name'])): ?>
                    <div style="color:var(--gray-500); font-weight:600; margin-bottom:0.85rem;">Local Name: <?= e($p['local_name']) ?></div>
                <?php endif; ?>

                <div style="margin-bottom: 1rem;">
                    <?php if ($outOfStock): ?>
                        <span class="status-pill status-cancelled">Out of Stock</span>
                    <?php else: ?>
                        <span class="status-pill status-delivered">In Stock: <?= e(formatQty($stockQty)) ?> <?= $stockUnitLabel ?> available</span>
                    <?php endif; ?>
                </div>

                <p style="color:var(--gray-600); margin-bottom: 1.25rem;">
                    <?= e($p['description'] ?: 'Farm-fresh, hygienically packed vegetable sourced daily.') ?>
                </p>

                <?php if (!empty($unitOptions)): ?>
                    <div style="font-size: 0.84rem; font-weight: 700; color: var(--gray-700); margin-bottom: 0.45rem;">Select Pack / Unit:</div>
                    <div class="unit-pills" style="max-width: 420px;">
                        <?php $i = 0; foreach ($unitOptions as $code => $opt): ?>
                            <button type="button"
                                    class="unit-pill <?= $i === 0 ? 'active' : '' ?>"
                                    data-unit="<?= e($code) ?>"
                                    data-price="<?= e(number_format($opt['price'], 2, '.', '')) ?>"
                                    data-label="<?= e($opt['label']) ?>">
                                <?= e($opt['label']) ?> &bull; <?= formatINR($opt['price']) ?>
                            </button>
                        <?php $i++; endforeach; ?>
                    </div>
                <?php endif; ?>

                <div style="display:flex; align-items:baseline; gap:0.6rem; margin: 1.15rem 0;">
                    <span class="js-card-price" style="font-size:2rem; font-weight:800; color:var(--green-900);">
                        <?= $firstOption ? formatINR($firstOption['price']) : 'Unavailable' ?>
                    </span>
                    <span class="js-card-unit" style="color:var(--gray-500); font-weight:600;">
                        <?= $firstOption ? 'per ' . e($firstOption['label']) : '' ?>
                    </span>
                </div>

                <?php if (!$outOfStock && $firstOption): ?>
                    <div class="product-detail-actions">
                        <input type="number" id="detailQtyInput" value="1" min="1" max="50" class="form-control product-detail-qty">
                        <button type="button"
                                class="btn btn-primary btn-lg js-add-to-cart"
                                data-product-id="<?= (int)$p['id'] ?>"
                                data-unit="<?= e($firstOption['code']) ?>">
                            🛒 Add to Basket
                        </button>
                        <?php if (isWhatsappEnabled($settings)): ?>
                        <a href="<?= e(whatsappOrderUrl("Hi " . ($settings['store_name'] ?? "Shantilal & Son's") . "! I want to order " . $p['name'] . '.', $settings)) ?>"
                           target="_blank" rel="noopener" class="btn btn-whatsapp btn-lg">
                            💬 WhatsApp Order
                        </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <button type="button" class="btn btn-ghost btn-lg" disabled>Currently Out of Stock</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($related)): ?>
            <div style="margin-top: 3rem;">
                <div class="section-header">
                    <div>
                        <h2>More from <?= e($p['category_name']) ?></h2>
                    </div>
                </div>
                <div class="product-grid">
                    <?php foreach ($related as $p): ?>
                        <?php require __DIR__ . '/includes/product_card.php'; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
