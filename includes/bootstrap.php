<?php
/**
 * includes/bootstrap.php
 * ---------------------------------------------------------------------
 * The first line of every page is:  require __DIR__ . '/includes/bootstrap.php';
 * This file loads the settings and helpers and starts the session,
 * so each page doesn't have to repeat these steps.
 */

// __DIR__ is the folder this file lives in (includes/), so paths work from anywhere.
require_once __DIR__ . '/../config/config.php'; // settings (DB_HOST, CURRENCY, ...)
require_once __DIR__ . '/db.php';               // db() connection function
require_once __DIR__ . '/functions.php';        // e(), redirect(), flash(), csrf...
require_once __DIR__ . '/auth.php';             // login / logout / require_login()

// Report every kind of PHP error...
error_reporting(E_ALL);
// ...but only print them on screen while debugging.
ini_set('display_errors', APP_DEBUG ? '1' : '0');

// Security headers sent with every page:
header('X-Content-Type-Options: nosniff');          // browser must trust our declared file types
header('X-Frame-Options: DENY');                    // nobody can load our pages inside an <iframe> (clickjacking)
header('Referrer-Policy: same-origin');             // don't leak our URLs to other websites
header('Permissions-Policy: camera=(), microphone=(), geolocation=()'); // we never need these

// Start the session so $_SESSION (login state, flash messages, CSRF token) works.
start_session();
