<?php
/**
 * Database configuration & PDO connection helper for Shantilal & Son's
 */

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'fresh_veggies');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default XAMPP MySQL root password is empty
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a shared PDO instance configured with exceptions and associative fetch mode.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('Database connection error. Please ensure MySQL is running in XAMPP and the fresh_veggies database is imported.');
        }
    }
    return $pdo;
}
