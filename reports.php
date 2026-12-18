<?php
/**
 * reports.php
 * ---------------------------------------------------------------------
 * Summary reports for any date range:
 *   - expenses by category, by month and by payment method
 *   - stock in / stock out and the most-moved products
 *   - current inventory value by category
 * Plus buttons to download the data as CSV (see export.php).
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$uid = user_id();

// ---------- 1. Date range: from the URL, or this month by default ----------
$from = query('from');
$to   = query('to');
if (!valid_date($from)) {
    $from = date('Y-m-01');   // first day of this month
}
if (!valid_date($to)) {
    $to = date('Y-m-d');      // today
}
if ($from > $to) {            // "YYYY-MM-DD" strings compare correctly as text
    [$from, $to] = [$to, $from]; // swap if entered backwards
}

// Quick-pick buttons: label => [from, to].
$presets = [
    'This month' => [date('Y-m-01'), date('Y-m-d')],
    'Last month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    'Last 90 days' => [date('Y-m-d', strtotime('-89 days')), date('Y-m-d')],
    'This year'  => [date('Y-01-01'), date('Y-m-d')],
];

// stock_movements.created_at has a time, so the range ends at midnight AFTER $to.
$toNextDay = date('Y-m-d', strtotime($to . ' +1 day'));

// ---------- 2. Expense summary ----------
$stmt = db()->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total, COALESCE(MAX(amount), 0) AS biggest
                       FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?');
$stmt->execute([$uid, $from, $to]);
$expSummary = $stmt->fetch();
$expTotal   = (float) $expSummary['total'];

// Days in the range (inclusive) for the "per day" average.
$days      = (int) (new DateTime($from))->diff(new DateTime($to))->days + 1;
$dailyAvg  = $expTotal / $days;

// ---------- 3. Expenses by category ----------
$stmt = db()->prepare("SELECT COALESCE(c.name, 'Uncategorised') AS name, COUNT(*) AS cnt, SUM(x.amount) AS total
                       FROM expenses x
                       LEFT JOIN categories c ON c.id = x.category_id
                       WHERE x.user_id = ? AND x.expense_date BETWEEN ? AND ?
                       GROUP BY c.id, c.name
                       ORDER BY total DESC");
$stmt->execute([$uid, $from, $to]);
$byCategory = $stmt->fetchAll();

// ---------- 4. Expenses by month ----------
$stmt = db()->prepare("SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, COUNT(*) AS cnt, SUM(amount) AS total
                       FROM expenses
                       WHERE user_id = ? AND expense_date BETWEEN ? AND ?
                       GROUP BY ym ORDER BY ym");
$stmt->execute([$uid, $from, $to]);
$byMonth = $stmt->fetchAll();

// ---------- 5. Expenses by payment method ----------
$stmt = db()->prepare('SELECT payment_method, COUNT(*) AS cnt, SUM(amount) AS total
                       FROM expenses
                       WHERE user_id = ? AND expense_date BETWEEN ? AND ?
                       GROUP BY payment_method ORDER BY total DESC');
$stmt->execute([$uid, $from, $to]);
$byMethod = $stmt->fetchAll();

// ---------- 6. Stock movements in the range ----------
// CASE WHEN ... picks which rows to add up, so one query gives both totals.
$stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'in'  THEN quantity END), 0) AS units_in,
                              COALESCE(SUM(CASE WHEN type = 'out' THEN quantity END), 0) AS units_out
                       FROM stock_movements
                       WHERE user_id = ? AND created_at >= ? AND created_at < ?");
$stmt->execute([$uid, $from, $toNextDay]);
$moves = $stmt->fetch();

// Products that went OUT the most (best sellers / most used).
$stmt = db()->prepare("SELECT p.name, p.sku, SUM(m.quantity) AS units_out, SUM(m.quantity) * p.selling_price AS sales_value
                       FROM stock_movements m
                       JOIN products p ON p.id = m.product_id
                       WHERE m.user_id = ? AND m.type = 'out' AND m.created_at >= ? AND m.created_at < ?
                       GROUP BY p.id, p.name, p.sku, p.selling_price
                       ORDER BY units_out DESC
                       LIMIT 10");
$stmt->execute([$uid, $from, $toNextDay]);
$topOut = $stmt->fetchAll();

// Units in / out per month, for the stock flow chart.
$stmt = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
                              SUM(CASE WHEN type = 'in'  THEN quantity ELSE 0 END) AS units_in,
                              SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) AS units_out
                       FROM stock_movements
                       WHERE user_id = ? AND created_at >= ? AND created_at < ?
                       GROUP BY ym ORDER BY ym");
$stmt->execute([$uid, $from, $toNextDay]);
$flow = [];
foreach ($stmt->fetchAll() as $row) {
    $flow[] = [
        'label' => date('M Y', strtotime($row['ym'] . '-01')), // "2026-12" -> "Dec 2026"
        'in'    => (int) $row['units_in'],
        'out'   => (int) $row['units_out'],
    ];
}

// ---------- 7. Current inventory value by category (not date-based) ----------
$stmt = db()->prepare("SELECT COALESCE(c.name, 'Uncategorised') AS name,
                              COUNT(*) AS products,
                              SUM(p.quantity) AS units,
                              SUM(p.quantity * p.unit_cost) AS cost_value,
                              SUM(p.quantity * p.selling_price) AS retail_value
                       FROM products p
                       LEFT JOIN categories c ON c.id = p.category_id
                       WHERE p.user_id = ?
                       GROUP BY c.id, c.name
                       ORDER BY cost_value DESC");
$stmt->execute([$uid]);
$valuation = $stmt->fetchAll();

// Grand totals for the valuation table's last row.
$valTotals = ['products' => 0, 'units' => 0, 'cost_value' => 0.0, 'retail_value' => 0.0];
foreach ($valuation as $v) {
    $valTotals['products']     += (int) $v['products'];
    $valTotals['units']        += (int) $v['units'];
    $valTotals['cost_value']   += (float) $v['cost_value'];
    $valTotals['retail_value'] += (float) $v['retail_value'];
}

// Chart data for assets/js/reports.js (JSON_HEX_* flags keep it safe inside <script>).
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>'
              . '<script>window.REPORT = ' . json_encode(['flow' => $flow], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>'
              . '<script src="assets/js/reports.js"></script>';

$methods   = payment_methods();
$rangeQs   = http_build_query(['from' => $from, 'to' => $to]); // reused in the export links
$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Reports</h1>
        <div class="text-muted small"><?= e(date('d M Y', strtotime($from))) ?> – <?= e(date('d M Y', strtotime($to))) ?> (<?= $days ?> days)</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a class="btn btn-outline-success" href="export.php?type=expenses&amp;<?= e($rangeQs) ?>"><i class="bi bi-filetype-csv"></i> Expenses CSV</a>
        <a class="btn btn-outline-success" href="export.php?type=products"><i class="bi bi-filetype-csv"></i> Inventory CSV</a>
        <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    </div>
</div>

<!-- ---------- Date range picker ---------- -->
<form class="card card-body mb-4 d-print-none" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-3">
            <label class="form-label small" for="from">From</label>
            <input class="form-control" id="from" name="from" type="date" value="<?= e($from) ?>">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small" for="to">To</label>
            <input class="form-control" id="to" name="to" type="date" value="<?= e($to) ?>">
        </div>
        <div class="col-md-2">
            <button class="btn btn-dark w-100" type="submit">Apply</button>
        </div>
        <div class="col-md-4 d-flex flex-wrap gap-1">
            <?php foreach ($presets as $label => [$pFrom, $pTo]): ?>
                <a class="btn btn-sm <?= $pFrom === $from && $pTo === $to ? 'btn-primary' : 'btn-outline-primary' ?>"
                   href="?<?= e(http_build_query(['from' => $pFrom, 'to' => $pTo])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</form>

<!-- ---------- Headline numbers (same ledger strip as the dashboard) ---------- -->
<section class="ledger-strip mb-4" aria-label="Totals for this range">
    <div>
        <div class="stat-label">Total spent</div>
        <div class="stat-value"><?= money($expTotal) ?></div>
        <div class="stat-note"><?= (int) $expSummary['cnt'] ?> expense entries</div>
    </div>
    <div>
        <div class="stat-label">Average per day</div>
        <div class="stat-value"><?= money($dailyAvg) ?></div>
        <div class="stat-note">Largest single expense <?= money($expSummary['biggest']) ?></div>
    </div>
    <div>
        <div class="stat-label">Units received</div>
        <div class="stat-value text-in">+<?= number_format((int) $moves['units_in']) ?></div>
        <div class="stat-note">Stock in</div>
    </div>
    <div>
        <div class="stat-label">Units sold or used</div>
        <div class="stat-value text-out">−<?= number_format((int) $moves['units_out']) ?></div>
        <div class="stat-note">Stock out</div>
    </div>
</section>

<!-- ---------- Stock flow chart: units in vs out per month ---------- -->
<div class="card mb-3">
    <div class="card-header bg-white fw-semibold">Stock flow by month</div>
    <div class="card-body">
        <?php if (!$flow): ?>
            <p class="text-muted text-center my-4">No stock moved in this range.</p>
        <?php else: ?>
            <div class="chart-box"><canvas id="flowChart" role="img" aria-label="Grouped bar chart of units in and units out per month"></canvas></div>
            <!-- The same numbers as a table, for screen readers and printing -->
            <details class="mt-2 small">
                <summary>Show as table</summary>
                <table class="table table-sm mt-2">
                    <thead><tr><th>Month</th><th class="num">Units in</th><th class="num">Units out</th></tr></thead>
                    <tbody>
                    <?php foreach ($flow as $f): ?>
                        <tr><td><?= e($f['label']) ?></td><td class="num"><?= (int) $f['in'] ?></td><td class="num"><?= (int) $f['out'] ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- ---------- Expenses by category ---------- -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Expenses by category</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Category</th><th class="num">Entries</th><th class="num">Amount</th><th style="width:28%">Share</th></tr></thead>
                    <tbody>
                    <?php if (!$byCategory): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No expenses in this range.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($byCategory as $row): ?>
                        <?php $share = $expTotal > 0 ? (float) $row['total'] / $expTotal * 100 : 0; // percent of the range total ?>
                        <tr>
                            <td><?= e($row['name']) ?></td>
                            <td class="num"><?= (int) $row['cnt'] ?></td>
                            <td class="num"><?= money($row['total']) ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress thin flex-fill"><div class="progress-bar" style="width: <?= round($share, 1) ?>%"></div></div>
                                    <span class="small text-muted" style="min-width:3.2em"><?= number_format($share, 1) ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ---------- Expenses by month + by payment method ---------- -->
    <div class="col-lg-6">
        <div class="card mb-3">
            <div class="card-header bg-white fw-semibold">Expenses by month</div>
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Month</th><th class="num">Entries</th><th class="num">Amount</th></tr></thead>
                <tbody>
                <?php if (!$byMonth): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No expenses in this range.</td></tr>
                <?php endif; ?>
                <?php foreach ($byMonth as $row): ?>
                    <tr>
                        <!-- "2026-12" -> "December 2026" -->
                        <td><?= e(date('F Y', strtotime($row['ym'] . '-01'))) ?></td>
                        <td class="num"><?= (int) $row['cnt'] ?></td>
                        <td class="num"><?= money($row['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="card-header bg-white fw-semibold">By payment method</div>
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Method</th><th class="num">Entries</th><th class="num">Amount</th></tr></thead>
                <tbody>
                <?php if (!$byMethod): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No expenses in this range.</td></tr>
                <?php endif; ?>
                <?php foreach ($byMethod as $row): ?>
                    <tr>
                        <td><?= e($methods[$row['payment_method']] ?? $row['payment_method']) ?></td>
                        <td class="num"><?= (int) $row['cnt'] ?></td>
                        <td class="num"><?= money($row['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ---------- Most moved-out products ---------- -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Top products going out</div>
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Product</th><th class="num">Units out</th><th class="num">Value*</th></tr></thead>
                <tbody>
                <?php if (!$topOut): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No stock went out in this range.</td></tr>
                <?php endif; ?>
                <?php foreach ($topOut as $row): ?>
                    <tr>
                        <td><?= e($row['name']) ?> <code class="small"><?= e($row['sku']) ?></code></td>
                        <td class="num"><?= number_format((int) $row['units_out']) ?></td>
                        <td class="num"><?= money($row['sales_value']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="card-footer bg-white small text-muted">* units out × current selling price</div>
        </div>
    </div>

    <!-- ---------- Inventory valuation ---------- -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Inventory value by category <span class="text-muted fw-normal small">(today)</span></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th>Category</th><th class="num">Products</th><th class="num">Units</th><th class="num">Cost value</th><th class="num">Retail value</th><th class="num">Potential profit</th></tr>
                    </thead>
                    <tbody>
                    <?php if (!$valuation): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No products yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($valuation as $row): ?>
                        <tr>
                            <td><?= e($row['name']) ?></td>
                            <td class="num"><?= (int) $row['products'] ?></td>
                            <td class="num"><?= number_format((int) $row['units']) ?></td>
                            <td class="num"><?= money($row['cost_value']) ?></td>
                            <td class="num"><?= money($row['retail_value']) ?></td>
                            <td class="num"><?= money((float) $row['retail_value'] - (float) $row['cost_value']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if ($valuation): ?>
                    <tfoot class="fw-semibold">
                        <tr>
                            <td>Total</td>
                            <td class="num"><?= $valTotals['products'] ?></td>
                            <td class="num"><?= number_format($valTotals['units']) ?></td>
                            <td class="num"><?= money($valTotals['cost_value']) ?></td>
                            <td class="num"><?= money($valTotals['retail_value']) ?></td>
                            <td class="num"><?= money($valTotals['retail_value'] - $valTotals['cost_value']) ?></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
