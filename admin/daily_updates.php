<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $rows = $_POST['items'] ?? [];
    if (is_array($rows)) {
        $upd = $pdo->prepare('
            UPDATE products
            SET price_per_kg = ?, price_500g = ?, price_per_piece = ?, stock_qty = ?
            WHERE id = ?
        ');
        foreach ($rows as $pid => $vals) {
            $id = (int)$pid;
            $pkg = ($vals['price_per_kg'] ?? '') !== '' ? max(0, (float)$vals['price_per_kg']) : null;
            $p500 = ($vals['price_500g'] ?? '') !== '' ? max(0, (float)$vals['price_500g']) : null;
            $ppc = ($vals['price_per_piece'] ?? '') !== '' ? max(0, (float)$vals['price_per_piece']) : null;
            $stk = max(0, (float)($vals['stock_qty'] ?? 0));
            $upd->execute([$pkg, $p500, $ppc, $stk, $id]);
        }
        setFlash('success', 'Daily vegetable prices and stock quantities updated!');
    }
    redirect(BASE_URL . '/admin/daily_updates.php');
}

$products = $pdo->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1
    ORDER BY c.sort_order ASC, p.name ASC
")->fetchAll();

$adminTitle = "Daily Price & Stock — Shantilal & Son's Admin";
$adminHeading = 'Daily Mandi Price & Stock Quick-Updater';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="panel">
    <div class="panel-head">
        <div>
            <h2>Morning Rate &amp; Stock Sheet</h2>
            <p style="margin:0.2rem 0 0; color:var(--ad-muted); font-size:0.86rem;">
                Set stock to <strong>0</strong> to automatically mark any vegetable as <strong>Out of Stock</strong> on the storefront.
            </p>
        </div>
    </div>

    <form method="post">
        <?= csrfField() ?>
        <div class="table-wrap">
            <table class="ad-table ad-mobile-cards">
                <thead>
                    <tr>
                        <th>Vegetable</th>
                        <th>Unit Mode</th>
                        <th>1 kg (₹)</th>
                        <th>500 g (₹)</th>
                        <th>Per Piece (₹)</th>
                        <th>Available Stock</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                        <?php $id = (int)$p['id']; $qty = (float)$p['stock_qty']; ?>
                        <tr>
                            <td class="ad-cell-primary" data-label="Vegetable">
                                <strong><?= e($p['name']) ?></strong>
                                <div style="font-size:0.78rem; color:var(--ad-muted);"><?= e($p['category_name']) ?></div>
                            </td>
                            <td data-label="Unit Mode"><?= e(ucfirst($p['unit_type'])) ?></td>
                            <td data-label="1 kg Price (₹)">
                                <input type="number" step="0.01" min="0" name="items[<?= $id ?>][price_per_kg]"
                                       class="form-control ad-bulk-input"
                                       value="<?= $p['price_per_kg'] !== null ? e($p['price_per_kg']) : '' ?>"
                                       <?= $p['unit_type'] === 'piece' ? 'readonly' : '' ?>>
                            </td>
                            <td data-label="500 g Price (₹)">
                                <input type="number" step="0.01" min="0" name="items[<?= $id ?>][price_500g]"
                                       class="form-control ad-bulk-input"
                                       value="<?= $p['price_500g'] !== null ? e($p['price_500g']) : '' ?>"
                                       <?= $p['unit_type'] === 'piece' ? 'readonly' : '' ?>>
                            </td>
                            <td data-label="Per Piece Price (₹)">
                                <input type="number" step="0.01" min="0" name="items[<?= $id ?>][price_per_piece]"
                                       class="form-control ad-bulk-input"
                                       value="<?= $p['price_per_piece'] !== null ? e($p['price_per_piece']) : '' ?>"
                                       <?= $p['unit_type'] === 'weight' ? 'readonly' : '' ?>>
                            </td>
                            <td data-label="Available Stock">
                                <div style="display:flex; align-items:center; gap:0.4rem; width:100%;">
                                    <input type="number" step="0.01" min="0" name="items[<?= $id ?>][stock_qty]"
                                           class="form-control ad-bulk-input"
                                           value="<?= e($p['stock_qty']) ?>" required>
                                    <span style="font-size:0.8rem; color:var(--ad-muted); flex-shrink:0;"><?= $p['unit_type'] === 'piece' ? 'pcs' : 'kg' ?></span>
                                </div>
                            </td>
                            <td data-label="Status">
                                <?php if (isProductOutOfStock($p)): ?>
                                    <span class="badge badge-red">Out of Stock</span>
                                <?php elseif ($qty <= (float)$p['low_stock_threshold']): ?>
                                    <span class="badge badge-amber">Low</span>
                                <?php else: ?>
                                    <span class="badge badge-green">In Stock</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="margin-top:1.25rem; display:flex; justify-content:flex-end;">
            <button type="submit" class="btn btn-primary" style="padding:0.75rem 1.75rem;">
                💾 Save All Daily Prices &amp; Stock
            </button>
        </div>
    </form>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
