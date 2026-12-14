<?php
/**
 * Reusable vegetable product card renderer.
 * Expects $p (product row with category_name) in scope.
 */
$unitOptions = getProductUnitOptions($p);
$outOfStock = isProductOutOfStock($p);
$stockQty = (float)$p['stock_qty'];
$stockUnitLabel = $p['unit_type'] === 'piece' ? 'pcs' : 'kg';
$lowStock = !$outOfStock && $stockQty <= (float)($p['low_stock_threshold'] ?? 5);
$firstOption = !empty($unitOptions) ? reset($unitOptions) : null;
?>
<article class="product-card <?= $outOfStock ? 'out-of-stock' : '' ?>" data-product-id="<?= (int)$p['id'] ?>">
    <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>" class="product-img-wrap">
        <img src="<?= e(productImageUrl($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
        <?php if ($outOfStock): ?>
            <span class="badge-stock badge-out">Out of Stock</span>
        <?php elseif ($lowStock): ?>
            <span class="badge-stock badge-low">Only <?= e(formatQty($stockQty)) ?> <?= $stockUnitLabel ?> left</span>
        <?php else: ?>
            <span class="badge-stock badge-in">In Stock: <?= e(formatQty($stockQty)) ?> <?= $stockUnitLabel ?></span>
        <?php endif; ?>
        <?php if (!empty($p['is_featured']) && !$outOfStock): ?>
            <span class="badge-featured">Fresh Pick</span>
        <?php endif; ?>
    </a>

    <div class="product-body">
        <span class="product-cat"><?= e($p['category_name'] ?? 'Fresh Vegetable') ?></span>
        <a href="<?= BASE_URL ?>/product.php?id=<?= (int)$p['id'] ?>">
            <h3 class="product-title"><?= e($p['name']) ?></h3>
        </a>
        <?php if (!empty($p['local_name'])): ?>
            <div class="product-local"><?= e($p['local_name']) ?></div>
        <?php endif; ?>

        <?php if (!empty($unitOptions)): ?>
            <div class="unit-pills" role="group" aria-label="Choose quantity unit">
                <?php $i = 0; foreach ($unitOptions as $code => $opt): ?>
                    <button type="button"
                            class="unit-pill <?= $i === 0 ? 'active' : '' ?>"
                            data-unit="<?= e($code) ?>"
                            data-price="<?= e(number_format($opt['price'], 2, '.', '')) ?>"
                            data-label="<?= e($opt['label']) ?>">
                        <?= e($opt['label']) ?> &bull; ₹<?= e(number_format($opt['price'], 0)) ?>
                    </button>
                <?php $i++; endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="product-footer">
            <div class="product-price">
                <?php if ($firstOption): ?>
                    <span class="js-card-price"><?= formatINR($firstOption['price']) ?></span>
                    <small class="js-card-unit">per <?= e($firstOption['label']) ?></small>
                <?php else: ?>
                    <span>Unavailable</span>
                <?php endif; ?>
            </div>

            <?php if ($outOfStock || !$firstOption): ?>
                <button type="button" class="btn btn-ghost btn-sm" disabled>Out of Stock</button>
            <?php else: ?>
                <button type="button"
                        class="btn btn-primary btn-sm js-add-to-cart"
                        data-product-id="<?= (int)$p['id'] ?>"
                        data-unit="<?= e($firstOption['code']) ?>">
                    + Add
                </button>
            <?php endif; ?>
        </div>
    </div>
</article>
