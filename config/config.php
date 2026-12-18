<?php
/**
 * config/config.php
 * ---------------------------------------------------------------------
 * Every setting the app needs lives in this one file.
 * When you move the project to another computer or a live server,
 * this is the only file you normally have to edit.
 *
 * Each value first looks for an environment variable (getenv) and
 * falls back to the XAMPP/WAMP default after "?:".
 *
 * PUTTING IT ONLINE (InfinityFree or similar)?
 * Replace the defaults after "?:" with the details from your hosting panel, e.g.
 *     define('DB_HOST', getenv('DB_HOST') ?: 'sql123.infinityfree.com');
 *     define('DB_NAME', getenv('DB_NAME') ?: 'if0_12345678_tracker');
 *     define('DB_USER', getenv('DB_USER') ?: 'if0_12345678');
 *     define('DB_PASS', getenv('DB_PASS') ?: 'your-hosting-password');
 * Do this only in the copy on the server. Never commit a real password to GitHub.
 */

// Host where MySQL runs. 127.0.0.1 = this same computer (XAMPP default).
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');

// Port MySQL listens on. 3306 is the standard port.
define('DB_PORT', getenv('DB_PORT') ?: '3306');

// Database name created by database/schema.sql.
define('DB_NAME', getenv('DB_NAME') ?: 'inventory_tracker');

// MySQL user name. XAMPP ships with "root".
define('DB_USER', getenv('DB_USER') ?: 'root');

// MySQL password. XAMPP's root user has an empty password by default.
define('DB_PASS', getenv('DB_PASS') ?: '');

// Name shown in the browser tab and the navbar.
define('APP_NAME', 'Inventory & Expense Tracker');

// Currency symbol placed in front of every amount.
define('CURRENCY', '₹');

// How many rows each list page shows before it paginates.
define('PER_PAGE', 15);

// true = show full PHP/MySQL error messages (only while developing).
define('APP_DEBUG', getenv('APP_DEBUG') === '1');

// All dates and "today" calculations use Indian Standard Time.
date_default_timezone_set('Asia/Kolkata');
