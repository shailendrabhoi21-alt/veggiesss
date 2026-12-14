<?php
require_once __DIR__ . '/../../config/app.php';

function adminExists(PDO $pdo): bool
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    return $count > 0;
}

function currentAdmin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    static $admin = null;
    if ($admin !== null && (int)$admin['id'] === (int)$_SESSION['admin_id']) {
        return $admin;
    }
    $stmt = getDB()->prepare('SELECT id, name, email, role FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['admin_id']]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['admin_id'], $_SESSION['admin_name']);
        return null;
    }
    $admin = $row;
    return $admin;
}

function requireAdmin(): array
{
    $pdo = getDB();
    if (!adminExists($pdo)) {
        redirect(BASE_URL . '/admin/setup.php');
    }
    $admin = currentAdmin();
    if (!$admin) {
        setFlash('warning', 'Please log in as an administrator.');
        redirect(BASE_URL . '/admin/login.php');
    }
    return $admin;
}
