<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    requireCsrf();
    $cid = (int)($_POST['customer_id'] ?? 0);
    $newActive = (int)($_POST['is_active'] ?? 1) ? 1 : 0;
    $pdo->prepare('UPDATE customers SET is_active = ? WHERE id = ?')->execute([$newActive, $cid]);
    setFlash('success', 'Customer account status updated.');
    redirect(BASE_URL . '/admin/customers.php');
}

$customers = $pdo->query("
    SELECT c.*,
           COUNT(o.id) AS orders_count,
           COALESCE(SUM(CASE WHEN o.order_status != 'Cancelled' THEN o.total_amount ELSE 0 END), 0) AS total_spent
    FROM customers c
    LEFT JOIN orders o ON o.customer_id = c.id
    GROUP BY c.id
    ORDER BY c.created_at DESC
")->fetchAll();

$adminTitle = "Manage Customers — Shantilal & Son's Admin";
$adminHeading = 'Registered Customers';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="panel">
    <div class="panel-head">
        <h2>Customers (<?= count($customers) ?>)</h2>
    </div>
    <div class="table-wrap">
        <table class="ad-table ad-mobile-cards">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Contact</th>
                    <th>City &amp; Pincode</th>
                    <th>Orders</th>
                    <th>Total Spent</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr><td colspan="7" style="color:var(--ad-muted);">No customers registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td class="ad-cell-primary" data-label="Customer">
                                <strong><?= e($c['full_name']) ?></strong>
                                <div style="font-size:0.78rem; color:var(--ad-muted);">Joined <?= e(date('d M Y', strtotime($c['created_at']))) ?></div>
                            </td>
                            <td data-label="Contact">
                                <div><?= e($c['mobile']) ?></div>
                                <div style="font-size:0.8rem; color:var(--ad-muted);"><?= e($c['email']) ?></div>
                            </td>
                            <td data-label="City &amp; Pincode">
                                <?= e($c['city'] ?: '-') ?>
                                <?= $c['pincode'] ? ' - ' . e($c['pincode']) : '' ?>
                            </td>
                            <td data-label="Orders"><?= (int)$c['orders_count'] ?></td>
                            <td data-label="Total Spent"><strong><?= formatINR((float)$c['total_spent']) ?></strong></td>
                            <td data-label="Status">
                                <?= (int)$c['is_active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-red">Blocked</span>' ?>
                            </td>
                            <td data-label="Action">
                                <form method="post">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= (int)$c['is_active'] ? 0 : 1 ?>">
                                    <button type="submit" class="btn btn-sm <?= (int)$c['is_active'] ? 'btn-danger' : 'btn-outline' ?>">
                                        <?= (int)$c['is_active'] ? 'Block' : 'Activate' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
