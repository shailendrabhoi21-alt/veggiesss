<?php
require_once __DIR__ . '/config/app.php';
unset($_SESSION['customer_id'], $_SESSION['customer_name']);
setFlash('info', 'You have been logged out.');
redirect(BASE_URL . '/index.php');
