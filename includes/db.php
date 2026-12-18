<?php
/**
 * includes/db.php
 * ---------------------------------------------------------------------
 * db() returns a ready-to-use PDO connection.
 * PDO (PHP Data Objects) is PHP's built-in, safe way to talk to MySQL.
 */

/**
 * Open a new connection.
 * $withDatabase = false connects to the server only (used by install.php
 * to create the database before any table exists).
 */
function db_connect(bool $withDatabase = true): PDO
{
    // DSN = Data Source Name: driver, host, port, (database) and character set in one string.
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    if ($withDatabase) {
        $dsn .= ';dbname=' . DB_NAME;
    }

    $options = [
        // Throw an exception on any SQL error instead of failing silently.
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        // fetch() returns rows as ['column' => value] arrays.
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Use real MySQL prepared statements: the query and the data travel separately,
        // which is what makes SQL injection impossible.
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // Cloud databases (TiDB Cloud, PlanetScale, Aiven...) require an encrypted
    // connection. DB_SSL=1 turns it on, using the server's list of trusted certificates.
    if (DB_SSL) {
        foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $ca) {
            if (is_readable($ca)) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;                  // certificates to trust
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true; // check we really reached our database
                break;
            }
        }
    }

    return new PDO($dsn, DB_USER, DB_PASS, $options);
}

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

    try {
        $pdo = db_connect();
    } catch (PDOException $e) {
        // Could not connect (MySQL stopped, wrong password, database not imported...).
        http_response_code(500);
        // Show the real reason only in debug mode; never leak details on a live site.
        $reason = APP_DEBUG ? $e->getMessage() : 'Check the database settings and make sure the database tables were imported.';
        exit('<h2>Database connection failed</h2><p>' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>');
    }

    return $pdo;
}
