<?php
/**
 * includes/functions.php
 * ---------------------------------------------------------------------
 * Small helper functions used by every page: escaping output,
 * redirects, flash messages, CSRF protection, money formatting,
 * reading form input, categories and pagination.
 */

/* =====================================================================
 * Output & navigation
 * ===================================================================== */

/**
 * Escape a value before printing it in HTML.
 * Turns <script> into &lt;script&gt; so user text can never run as code (stops XSS).
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Send the browser to another page and stop running this one.
 */
function redirect(string $url): void
{
    header('Location: ' . $url); // HTTP header that tells the browser where to go
    exit;                        // nothing after a redirect should run
}

/**
 * Format a number as money, e.g. 1234.5 -> "₹1,234.50".
 */
function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

/**
 * Name of the PHP file being shown, e.g. "products.php" (used to highlight the active menu link).
 */
function current_page(): string
{
    return basename($_SERVER['PHP_SELF']);
}

/* =====================================================================
 * Flash messages: one-time notices shown after a redirect
 * ===================================================================== */

/**
 * Save a message in the session; it is displayed once on the next page.
 * $type is a Bootstrap colour name: success, danger, warning or info.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Return all waiting flash messages and delete them so they show only once.
 */
function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? []; // read them (empty array if none)
    unset($_SESSION['flash']);           // remove them from the session
    return $messages;
}

/* =====================================================================
 * CSRF protection
 * CSRF = Cross-Site Request Forgery: another website tricking your browser
 * into submitting one of our forms. Every form carries a secret token that
 * only our pages know; a POST without the right token is rejected.
 * ===================================================================== */

/**
 * Return this session's secret token, creating it the first time.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        // 32 random bytes -> 64 hex characters; impossible to guess.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * HTML for the hidden input that every <form method="post"> must include.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Stop the request if the submitted token is missing or wrong.
 */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    // hash_equals compares in constant time, so the token can't be guessed by timing.
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your form expired or is invalid. Go back, refresh the page and try again.');
    }
}

/* =====================================================================
 * Reading request data
 * ===================================================================== */

/**
 * True when the page was reached by submitting a form (POST).
 */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Read a text field from a submitted form, trimmed of spaces. Returns '' if missing.
 */
function input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : ''; // arrays or other types are ignored
}

/**
 * Read a value from the URL query string (?key=value), trimmed. Returns '' if missing.
 */
function query(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Check that a string is a real calendar date in YYYY-MM-DD form.
 */
function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);   // try to parse it
    return $d !== false && $d->format('Y-m-d') === $date; // rejects things like 2026-02-31
}

/**
 * Check that a string is a non-negative number with at most 2 decimals (for prices).
 */
function valid_money(string $value): bool
{
    return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $value) === 1;
}

/* =====================================================================
 * Categories & lookup lists
 * ===================================================================== */

/**
 * All categories of one type ('product' or 'expense') for a user, sorted by name.
 */
function get_categories(int $userId, string $type): array
{
    $stmt = db()->prepare('SELECT id, name FROM categories WHERE user_id = ? AND type = ? ORDER BY name');
    $stmt->execute([$userId, $type]);
    return $stmt->fetchAll();
}

/**
 * True if $categoryId exists, has the given type and belongs to this user.
 * Prevents someone from posting another user's category id in a form.
 */
function category_belongs_to_user(int $userId, int $categoryId, string $type): bool
{
    $stmt = db()->prepare('SELECT 1 FROM categories WHERE id = ? AND user_id = ? AND type = ?');
    $stmt->execute([$categoryId, $userId, $type]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Give a brand-new user a starter set of categories.
 */
function create_default_categories(int $userId): void
{
    $defaults = [
        'product' => ['Electronics', 'Groceries', 'Stationery', 'Clothing'],
        'expense' => ['Rent', 'Utilities', 'Salaries', 'Supplies', 'Transport', 'Marketing', 'Other'],
    ];
    $stmt = db()->prepare('INSERT INTO categories (user_id, name, type) VALUES (?, ?, ?)');
    foreach ($defaults as $type => $names) {   // loop over the two types
        foreach ($names as $name) {            // and every name inside each type
            $stmt->execute([$userId, $name, $type]);
        }
    }
}

/**
 * Payment methods allowed by the expenses.payment_method ENUM, with nice labels.
 */
function payment_methods(): array
{
    return [
        'cash'          => 'Cash',
        'card'          => 'Card',
        'upi'           => 'UPI',
        'bank_transfer' => 'Bank transfer',
        'other'         => 'Other',
    ];
}

/* =====================================================================
 * Pagination
 * ===================================================================== */

/**
 * Work out which slice of rows to show.
 * Returns ['page' => current page, 'pages' => total pages, 'offset' => rows to skip, 'total' => row count].
 */
function paginate(int $totalRows, int $perPage = PER_PAGE): array
{
    $pages = max(1, (int) ceil($totalRows / $perPage));  // at least one page, even when empty
    $page  = (int) ($_GET['page'] ?? 1);                 // requested page from ?page=
    $page  = min(max(1, $page), $pages);                 // clamp it between 1 and $pages
    return [
        'page'   => $page,
        'pages'  => $pages,
        'offset' => ($page - 1) * $perPage,              // page 3 with 15 per page skips 30 rows
        'total'  => $totalRows,
    ];
}

/**
 * HTML for Bootstrap "Previous 1 2 3 Next" links. Keeps the current filters in the URL.
 */
function pagination_links(array $p): string
{
    if ($p['pages'] <= 1) {
        return ''; // one page only: no links needed
    }
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $params = array_merge($_GET, ['page' => $i]);     // same filters, different page number
        $url    = '?' . http_build_query($params);        // rebuild the query string
        $active = $i === $p['page'] ? ' active' : '';     // highlight the current page
        $html  .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($url) . '">' . $i . '</a></li>';
    }
    return $html . '</ul></nav>';
}
