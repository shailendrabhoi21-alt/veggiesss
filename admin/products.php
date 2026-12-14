<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

function handleVegetableUpload(array $file, ?string $existingPath = null): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => $existingPath];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed with error code ' . $file['error']];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image must be smaller than 2 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, and WEBP vegetable images are allowed.'];
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0775, true);
    }

    $filename = 'veg_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $dest = UPLOAD_DIR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Unable to save uploaded image on server.'];
    }

    // Delete previous uploaded image if it lived inside uploads/products/
    if ($existingPath && str_starts_with($existingPath, 'uploads/products/')) {
        $oldFile = __DIR__ . '/../' . $existingPath;
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['ok' => true, 'path' => 'uploads/products/' . $filename];
}

function makeUniqueSlug(PDO $pdo, string $name, int $ignoreId = 0): string
{
    $base = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) ?: 'vegetable';
    $slug = $base;
    $n = 1;
    while (true) {
        $stmt = $pdo->prepare('SELECT id FROM products WHERE slug = ? AND id != ?');
        $stmt->execute([$slug, $ignoreId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . (++$n);
    }
}

$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, name ASC')->fetchAll();

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    requireCsrf();
    $delId = (int)($_POST['id'] ?? 0);
    try {
        $imgStmt = $pdo->prepare('SELECT image FROM products WHERE id = ?');
        $imgStmt->execute([$delId]);
        $row = $imgStmt->fetch();

        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$delId]);
        if ($row && !empty($row['image']) && str_starts_with($row['image'], 'uploads/products/')) {
            $oldFile = __DIR__ . '/../' . $row['image'];
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        setFlash('success', 'Vegetable deleted successfully.');
    } catch (PDOException $e) {
        // If referenced by existing order_items, archive instead of breaking foreign key
        $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = ?')->execute([$delId]);
        setFlash('warning', 'This vegetable has existing orders, so it was deactivated instead of deleted.');
    }
    redirect(BASE_URL . '/admin/products.php');
}

// Handle Add / Edit
$errors = [];
$editProduct = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([(int)$_GET['edit']]);
    $editProduct = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    requireCsrf();
    $id          = (int)($_POST['id'] ?? 0);
    $categoryId  = (int)($_POST['category_id'] ?? 0);
    $name        = trim((string)($_POST['name'] ?? ''));
    $localName   = trim((string)($_POST['local_name'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $unitType    = in_array($_POST['unit_type'] ?? '', ['weight', 'piece', 'both'], true) ? $_POST['unit_type'] : 'weight';
    $priceKg     = $_POST['price_per_kg'] !== '' ? (float)$_POST['price_per_kg'] : null;
    $price500g   = $_POST['price_500g'] !== '' ? (float)$_POST['price_500g'] : null;
    $pricePiece  = $_POST['price_per_piece'] !== '' ? (float)$_POST['price_per_piece'] : null;
    $pieceWtKg   = max(0.05, (float)($_POST['piece_weight_kg'] ?? 0.5));
    $stockQty    = max(0, (float)($_POST['stock_qty'] ?? 0));
    $lowThresh   = max(0, (float)($_POST['low_stock_threshold'] ?? 5));
    $isFeatured  = isset($_POST['is_featured']) ? 1 : 0;
    $isActive    = isset($_POST['is_active']) ? 1 : 0;

    if (strlen($name) < 2) {
        $errors[] = 'Vegetable name is required.';
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please choose a valid category.';
    }
    if ($unitType === 'weight' && (!$priceKg || $priceKg <= 0) && (!$price500g || $price500g <= 0)) {
        $errors[] = 'Provide at least price per kg or price per 500g for weight-based vegetables.';
    }
    if ($unitType === 'piece' && (!$pricePiece || $pricePiece <= 0)) {
        $errors[] = 'Provide price per piece for piece-based vegetables.';
    }
    if ($unitType === 'both' && ((!$priceKg && !$price500g) || !$pricePiece)) {
        $errors[] = 'Provide weight price(s) and piece price when using Weight & Piece mode.';
    }

    $existingImage = null;
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT image FROM products WHERE id = ?');
        $cur->execute([$id]);
        $existingImage = $cur->fetchColumn() ?: null;
    }

    if (empty($errors) && isset($_FILES['image'])) {
        $up = handleVegetableUpload($_FILES['image'], $existingImage);
        if (!$up['ok']) {
            $errors[] = $up['error'];
        } else {
            $imagePath = $up['path'];
        }
    } else {
        $imagePath = $existingImage;
    }

    if (empty($errors)) {
        $slug = makeUniqueSlug($pdo, $name, $id);
        if ($id > 0) {
            $stmt = $pdo->prepare('
                UPDATE products
                SET category_id=?, name=?, local_name=?, slug=?, description=?, image=?,
                    unit_type=?, price_per_kg=?, price_500g=?, price_per_piece=?, piece_weight_kg=?,
                    stock_qty=?, low_stock_threshold=?, is_featured=?, is_active=?
                WHERE id=?
            ');
            $stmt->execute([
                $categoryId, $name, $localName ?: null, $slug, $description ?: null, $imagePath,
                $unitType, $priceKg, $price500g, $pricePiece, $pieceWtKg,
                $stockQty, $lowThresh, $isFeatured, $isActive, $id
            ]);
            setFlash('success', 'Vegetable updated successfully.');
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO products
                (category_id, name, local_name, slug, description, image, unit_type, price_per_kg, price_500g, price_per_piece, piece_weight_kg, stock_qty, low_stock_threshold, is_featured, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $categoryId, $name, $localName ?: null, $slug, $description ?: null, $imagePath,
                $unitType, $priceKg, $price500g, $pricePiece, $pieceWtKg,
                $stockQty, $lowThresh, $isFeatured, $isActive
            ]);
            setFlash('success', 'New vegetable added to catalog.');
        }
        redirect(BASE_URL . '/admin/products.php');
    }
}

$products = $pdo->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    ORDER BY p.is_active DESC, p.stock_qty <= 0 DESC, p.id DESC
")->fetchAll();

$adminTitle = "Manage Vegetables — Shantilal & Son's Admin";
$adminHeading = 'Vegetables & Inventory Management';
require __DIR__ . '/includes/layout_top.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2><?= $editProduct ? 'Edit Vegetable: ' . e($editProduct['name']) : 'Add New Vegetable' ?></h2>
        <?php if ($editProduct): ?>
            <a href="<?= BASE_URL ?>/admin/products.php" class="btn btn-ghost btn-sm">+ Add New Instead</a>
        <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editProduct['id'] ?? 0) ?>">

        <div class="form-grid">
            <div class="form-group">
                <label>Vegetable Name *</label>
                <input type="text" name="name" class="form-control" value="<?= e($editProduct['name'] ?? '') ?>" placeholder="e.g. Desi Red Tomato" required>
            </div>
            <div class="form-group">
                <label>Local / Hindi Name</label>
                <input type="text" name="local_name" class="form-control" value="<?= e($editProduct['local_name'] ?? '') ?>" placeholder="e.g. Tamatar">
            </div>

            <div class="form-group">
                <label>Category *</label>
                <select name="category_id" class="form-control" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= (int)($editProduct['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Selling Unit Mode *</label>
                <select name="unit_type" class="form-control" id="unitTypeSelect">
                    <option value="weight" <?= ($editProduct['unit_type'] ?? 'weight') === 'weight' ? 'selected' : '' ?>>By Weight (1 kg &amp; 500 g)</option>
                    <option value="piece" <?= ($editProduct['unit_type'] ?? '') === 'piece' ? 'selected' : '' ?>>Per Piece Only</option>
                    <option value="both" <?= ($editProduct['unit_type'] ?? '') === 'both' ? 'selected' : '' ?>>Both Weight (kg/500g) &amp; Piece</option>
                </select>
            </div>

            <div class="form-group">
                <label>Price per 1 kg (₹)</label>
                <input type="number" step="0.01" min="0" name="price_per_kg" class="form-control" value="<?= e($editProduct['price_per_kg'] ?? '') ?>" placeholder="e.g. 40.00">
            </div>
            <div class="form-group">
                <label>Price per 500 g (₹)</label>
                <input type="number" step="0.01" min="0" name="price_500g" class="form-control" value="<?= e($editProduct['price_500g'] ?? '') ?>" placeholder="e.g. 22.00">
            </div>
            <div class="form-group">
                <label>Price per Piece (₹)</label>
                <input type="number" step="0.01" min="0" name="price_per_piece" class="form-control" value="<?= e($editProduct['price_per_piece'] ?? '') ?>" placeholder="e.g. 30.00">
            </div>
            <div class="form-group">
                <label>1 Piece Avg Weight in kg (if Both mode)</label>
                <input type="number" step="0.01" min="0.05" name="piece_weight_kg" class="form-control" value="<?= e($editProduct['piece_weight_kg'] ?? '0.50') ?>">
            </div>

            <div class="form-group">
                <label>Available Stock Quantity (kg or pieces) *</label>
                <input type="number" step="0.01" min="0" name="stock_qty" class="form-control" value="<?= e($editProduct['stock_qty'] ?? '20') ?>" required>
            </div>
            <div class="form-group">
                <label>Low Stock Alert Threshold</label>
                <input type="number" step="0.01" min="0" name="low_stock_threshold" class="form-control" value="<?= e($editProduct['low_stock_threshold'] ?? '5') ?>">
            </div>

            <div class="form-group full">
                <label>Vegetable Image (JPG / PNG / WEBP, max 2MB)</label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control js-img-input">
                <div style="margin-top:0.5rem; display:flex; align-items:center; gap:0.75rem;">
                    <img src="<?= e(productImageUrl($editProduct['image'] ?? null)) ?>" alt="Preview" class="thumb-sm js-img-preview">
                    <span style="font-size:0.82rem; color:var(--ad-muted);">
                        <?= !empty($editProduct['image']) ? 'Current image (leave blank to keep)' : 'Preview (default placeholder used if none uploaded)' ?>
                    </span>
                </div>
            </div>

            <div class="form-group full">
                <label>Description</label>
                <textarea name="description" rows="2" class="form-control" placeholder="Freshness notes, farm origin, cooking uses..."><?= e($editProduct['description'] ?? '') ?></textarea>
            </div>
        </div>

        <div style="display:flex; gap:1.5rem; flex-wrap:wrap; margin-bottom:1rem;">
            <label style="display:inline-flex; align-items:center; gap:0.4rem; font-weight:600; cursor:pointer;">
                <input type="checkbox" name="is_featured" <?= !isset($editProduct) || !empty($editProduct['is_featured']) ? 'checked' : '' ?>>
                Feature on Homepage
            </label>
            <label style="display:inline-flex; align-items:center; gap:0.4rem; font-weight:600; cursor:pointer;">
                <input type="checkbox" name="is_active" <?= !isset($editProduct) || !empty($editProduct['is_active']) ? 'checked' : '' ?>>
                Active in Storefront
            </label>
        </div>

        <button type="submit" class="btn btn-primary"><?= $editProduct ? 'Update Vegetable' : 'Add Vegetable' ?></button>
    </form>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>All Vegetables (<?= count($products) ?>)</h2>
        <a href="<?= BASE_URL ?>/admin/daily_updates.php" class="btn btn-outline btn-sm">Bulk Update Daily Prices &amp; Stock</a>
    </div>
    <div class="table-wrap">
        <table class="ad-table ad-mobile-cards">
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Vegetable</th>
                    <th>Category</th>
                    <th>Prices (₹)</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $pr): ?>
                    <?php $qty = (float)$pr['stock_qty']; $u = $pr['unit_type'] === 'piece' ? 'pcs' : 'kg'; ?>
                    <tr>
                        <td class="ad-cell-primary" data-label="Image"><img src="<?= e(productImageUrl($pr['image'])) ?>" alt="<?= e($pr['name']) ?>" class="thumb-sm"></td>
                        <td data-label="Vegetable">
                            <strong><?= e($pr['name']) ?></strong>
                            <?php if ($pr['local_name']): ?>
                                <div style="font-size:0.78rem; color:var(--ad-muted);"><?= e($pr['local_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td data-label="Category"><?= e($pr['category_name']) ?></td>
                        <td data-label="Prices (₹)" style="font-size:0.84rem;">
                            <?php if ($pr['price_per_kg']): ?><div>1 kg: <strong><?= formatINR((float)$pr['price_per_kg']) ?></strong></div><?php endif; ?>
                            <?php if ($pr['price_500g']): ?><div>500 g: <strong><?= formatINR((float)$pr['price_500g']) ?></strong></div><?php endif; ?>
                            <?php if ($pr['price_per_piece']): ?><div>1 pc: <strong><?= formatINR((float)$pr['price_per_piece']) ?></strong></div><?php endif; ?>
                        </td>
                        <td data-label="Stock"><strong><?= e(formatQty($qty)) ?> <?= $u ?></strong></td>
                        <td data-label="Status">
                            <?php if (!(int)$pr['is_active']): ?>
                                <span class="badge badge-amber">Hidden</span>
                            <?php elseif (isProductOutOfStock($pr)): ?>
                                <span class="badge badge-red">Out of Stock</span>
                            <?php elseif ($qty <= (float)$pr['low_stock_threshold']): ?>
                                <span class="badge badge-amber">Low Stock</span>
                            <?php else: ?>
                                <span class="badge badge-green">In Stock</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Actions">
                            <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                                <a href="<?= BASE_URL ?>/admin/products.php?edit=<?= (int)$pr['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="post" onsubmit="return confirm('Delete this vegetable?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
