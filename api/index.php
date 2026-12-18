<?php
/**
 * api/index.php  (used on Vercel only)
 * ---------------------------------------------------------------------
 * Vercel runs PHP through a single "function" file. vercel.json sends every
 * request (except /assets/...) here, and this small router loads the matching
 * page from the project root, e.g. /products.php -> ../products.php.
 * On XAMPP or shared hosting this file is never used.
 */

// The path the visitor asked for, without ?query, e.g. "/products.php".
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$page = ltrim($path, '/');

// "/" opens index.php, just like a normal web server.
if ($page === '') {
    $page = 'index.php';
}

// Local testing with "php -S ... api/index.php": let PHP serve CSS/JS files itself.
if (PHP_SAPI === 'cli-server' && str_starts_with($page, 'assets/')) {
    return false;
}

// Only these pages may be opened. Anything else (config/, includes/, .sql files...)
// gets "404 Not found", so no private file can ever be reached by URL.
$pages = [
    'index.php', 'login.php', 'register.php', 'logout.php', 'profile.php', 'dashboard.php',
    'products.php', 'product_form.php', 'product_delete.php', 'stock.php',
    'expenses.php', 'expense_form.php', 'expense_delete.php',
    'categories.php', 'category_form.php', 'category_delete.php',
    'reports.php', 'export.php', 'install.php',
];
if (!in_array($page, $pages, true)) {
    http_response_code(404);
    exit('Page not found.');
}

// Make the page believe it was opened directly (current_page() reads PHP_SELF).
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = '/' . $page;

// Run the page from the project root folder.
$root = dirname(__DIR__);
chdir($root);
require $root . '/' . $page;
