<?php
/**
 * includes/db.php
 * ---------------------------------------------------------------------
 * One function, db(), that returns a ready-to-use PDO connection.
 * PDO (PHP Data Objects) is PHP's built-in, safe way to talk to MySQL.
 */

/**
 * Return the shared database connection, creating it on first use.
 */
function db(): PDO
{
    // "static" keeps the value between calls, so we connect only once per page load.
    static $pdo = null;

    // Already connected? Hand back the same connection.
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // DSN = Data Source Name: driver, host, port, database and character set in one string.
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    $options = [
        // Throw an exception on any SQL error instead of failing silently.
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        // fetch() returns rows as ['column' => value] arrays.
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Use real MySQL prepared statements: the query and the data travel separately,
        // which is what makes SQL injection impossible.
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        // Open the connection.
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Could not connect (MySQL stopped, wrong password, database not imported...).
        http_response_code(500);
        // Show the real reason only in debug mode; never leak details on a live site.
        $reason = APP_DEBUG ? $e->getMessage() : 'Check config/config.php and make sure MySQL is running and database/schema.sql was imported.';
        exit('<h2>Database connection failed</h2><p>' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>');
    }

    return $pdo;
}
