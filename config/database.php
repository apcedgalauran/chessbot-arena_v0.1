<?php
// ============================================================
// ChessBot Arena — Database Configuration
// ============================================================
// Update these values to match your XAMPP / MySQL setup.

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'chessbot_arena');
define('DB_USER', 'root');
define('DB_PASS', '');          // default XAMPP has no password
define('DB_CHARSET', 'utf8mb4');

/**
 * Return a shared PDO instance (singleton).
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
