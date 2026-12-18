<?php
/**
 * export.php
 * ---------------------------------------------------------------------
 * Downloads data as a CSV file that opens in Excel / Google Sheets.
 *   export.php?type=expenses&from=2026-12-01&to=2026-12-31
 *   export.php?type=products
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$type = query('type') === 'products' ? 'products' : 'expenses';

/**
 * Protect against "CSV injection": a cell starting with = + - or @ could be run
 * as a formula by Excel. Putting a ' in front makes it plain text.
 */
function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

if ($type === 'expenses') {
    // Same default range as reports.php: this month.
    $from = valid_date(query('from')) ? query('from') : date('Y-m-01');
    $to   = valid_date(query('to'))   ? query('to')   : date('Y-m-d');

    $stmt = db()->prepare("SELECT x.expense_date, x.title, COALESCE(c.name, '') AS category, x.payment_method, x.amount, COALESCE(x.notes, '') AS notes
                           FROM expenses x LEFT JOIN categories c ON c.id = x.category_id
                           WHERE x.user_id = ? AND x.expense_date BETWEEN ? AND ?
                           ORDER BY x.expense_date, x.id");
    $stmt->execute([user_id(), $from, $to]);

    $filename = "expenses_{$from}_to_{$to}.csv";
    $header   = ['Date', 'Title', 'Category', 'Payment method', 'Amount', 'Notes'];
} else {
    $stmt = db()->prepare("SELECT p.sku, p.name, COALESCE(c.name, '') AS category, p.quantity, p.reorder_level,
                                  p.unit_cost, p.selling_price, p.quantity * p.unit_cost AS stock_value
                           FROM products p LEFT JOIN categories c ON c.id = p.category_id
                           WHERE p.user_id = ?
                           ORDER BY p.name");
    $stmt->execute([user_id()]);

    $filename = 'inventory_' . date('Y-m-d') . '.csv';
    $header   = ['SKU', 'Name', 'Category', 'Quantity', 'Reorder level', 'Unit cost', 'Selling price', 'Stock value'];
}

// Tell the browser "this is a CSV file, download it with this name".
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');  // write straight into the HTTP response
fwrite($out, "\xEF\xBB\xBF");       // UTF-8 "BOM" so Excel shows non-English characters correctly
fputcsv($out, $header, ',', '"', '');   // first row: column names (the last 3 arguments: separator, quote, no escape char)

// One CSV line per database row, fetched one at a time to keep memory low.
while ($row = $stmt->fetch()) {
    fputcsv($out, array_map('csv_safe', array_values($row)), ',', '"', '');
}

fclose($out);
exit;
