<?php
/**
 * install.php  (one-time setup for cloud hosting such as Vercel)
 * ---------------------------------------------------------------------
 * Creates the database tables and the demo account by running
 * database/hosting_import.sql, when you can't use phpMyAdmin.
 *
 * Safety: it only works when the SETUP_KEY environment variable is set and
 * the same key is given in the URL (install.php?key=...). It refuses to run
 * if the tables already exist, so it can never wipe real data.
 */

require __DIR__ . '/config/config.php';
require __DIR__ . '/includes/db.php';

header('Content-Type: text/plain; charset=utf-8');

// 1. Check the secret key. No key configured = this page doesn't exist.
$key = (string) getenv('SETUP_KEY');
if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit('Page not found.');
}

try {
    // 2. Create the database itself if needed (connect to the server without a database first).
    $server = db_connect(false);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

    // 3. Connect to the database and stop if it is already set up.
    $pdo = db_connect();
    $exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    if ($exists) {
        exit("Already installed. Nothing was changed.\n");
    }

    // 4. Read the SQL file, remove "-- comments", split it into single statements and run them in order.
    $sql = file_get_contents(__DIR__ . '/database/hosting_import.sql');
    $sql = preg_replace('/--[^\n]*/', '', $sql);      // strip comments (they may contain ; characters)
    $count = 0;
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
            $count++;
        }
    }
    echo "Installed: {$count} SQL statements ran.\nDemo login: demo@example.com / demo1234\n";
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Setup failed: ' . $e->getMessage() . "\n";
}
