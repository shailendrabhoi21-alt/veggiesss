<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $icon = trim((string)($_POST['icon'] ?? '🥬')) ?: '🥬';
        $sort = (int)($_POST['sort_order'] ?? 0);
        $active = isset($_POST['is_active']) ? 1 : 0;

        if (strlen($name) < 2) {
            setFlash('error', 'Category name must be at least 2 characters.');
            redirect(BASE_URL . '/admin/categories.php');
        }
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-')) ?: 'category';

        if ($id > 0) {
            $pdo->prepare('UPDATE categories SET name=?, slug=?, description=?, icon=?, sort_order=?, is_active=? WHERE id=?')
                ->execute([$name, $slug . '-' . $id, $desc, $icon, $sort, $active, $id]);
            setFlash('success', 'Category updated.');
        } else {
            $pdo->prepare('INSERT INTO categories (name, slug, description, icon, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$name, $slug . '-' . time(), $desc, $icon, $sort, $active]);
            setFlash('success', 'Category added.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            setFlash('success', 'Category deleted.');
        } catch (PDOException $e) {
            setFlash('error', 'Cannot delete a category that has vegetables assigned to it.');
        }
    }
    redirect(BASE_URL . '/admin/categories.php');
}

$editCat = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM categories WHERE id = ?');
    $s->execute([(int)$_GET['edit']]);
    $editCat = $s->fetch();
}

$categories = $pdo->query("
    SELECT c.*, COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id
    GROUP BY c.id
    ORDER BY c.sort_order ASC, c.id ASC
")->fetchAll();

$adminTitle = "Categories — Shantilal & Son's Admin";
$adminHeading = 'Vegetable Categories';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head">
            <h2><?= $editCat ? 'Edit Category' : 'Add Category' ?></h2>
        </div>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int)($editCat['id'] ?? 0) ?>">

            <div class="form-group">
                <label>Category Name *</label>
                <input type="text" name="name" class="form-control" value="<?= e($editCat['name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Emoji Icon</label>
                <input type="text" name="icon" class="form-control" value="<?= e($editCat['icon'] ?? '🥬') ?>">
            </div>
            <div class="form-group">
                <label>Description</label>
                <input type="text" name="description" class="form-control" value="<?= e($editCat['description'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Sort Order</label>
                <input type="number" name="sort_order" class="form-control" value="<?= e($editCat['sort_order'] ?? '0') ?>">
            </div>
            <label style="display:inline-flex; align-items:center; gap:0.4rem; margin-bottom:1rem; font-weight:600;">
                <input type="checkbox" name="is_active" <?= !isset($editCat) || !empty($editCat['is_active']) ? 'checked' : '' ?>> Active
            </label>
            <div>
                <button type="submit" class="btn btn-primary"><?= $editCat ? 'Update' : 'Add Category' ?></button>
                <?php if ($editCat): ?><a href="<?= BASE_URL ?>/admin/categories.php" class="btn btn-ghost">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <div class="panel-head"><h2>Existing Categories</h2></div>
        <div class="table-wrap">
            <table class="ad-table ad-mobile-cards">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="ad-cell-primary" data-label="Category"><?= e($c['icon']) ?> <strong><?= e($c['name']) ?></strong></td>
                            <td data-label="Items"><?= (int)$c['product_count'] ?></td>
                            <td data-label="Status">
                                <?= (int)$c['is_active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-amber">Hidden</span>' ?>
                            </td>
                            <td data-label="Actions">
                                <div style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                                    <a href="<?= BASE_URL ?>/admin/categories.php?edit=<?= (int)$c['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="post" onsubmit="return confirm('Delete this category?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
