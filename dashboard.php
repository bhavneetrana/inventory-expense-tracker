<?php
/**
 * dashboard.php
 * ---------------------------------------------------------------------
 * The home screen after login: headline numbers, two charts,
 * low-stock alerts, recent expenses and recent stock movements.
 * Every number is calculated by MySQL with SUM / COUNT / GROUP BY.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$uid = user_id();

// ---------- Date boundaries ----------
$monthStart     = date('Y-m-01');                                  // 1st of this month
$monthEnd       = date('Y-m-t');                                   // last day of this month ("t" = days in month)
$lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
$lastMonthEnd   = date('Y-m-t', strtotime('first day of last month'));

// ---------- 1. Inventory numbers (one query, several aggregates) ----------
$stmt = db()->prepare('SELECT COUNT(*)                                       AS product_count,
                              COALESCE(SUM(quantity), 0)                     AS units,
                              COALESCE(SUM(quantity * unit_cost), 0)         AS cost_value,
                              COALESCE(SUM(quantity * selling_price), 0)     AS retail_value,
                              COALESCE(SUM(quantity <= reorder_level), 0)    AS low_count,
                              COALESCE(SUM(quantity <= 0), 0)                AS out_count
                       FROM products WHERE user_id = ?');
// Note: in MySQL a comparison like (quantity <= reorder_level) is 1 or 0, so SUM() counts the matches.
$stmt->execute([$uid]);
$inv = $stmt->fetch();

// ---------- 2. Expenses this month and last month ----------
$sumStmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE user_id = ? AND expense_date BETWEEN ? AND ?');
$sumStmt->execute([$uid, $monthStart, $monthEnd]);
$thisMonth = (float) $sumStmt->fetchColumn();
$sumStmt->execute([$uid, $lastMonthStart, $lastMonthEnd]); // same prepared statement, new values
$lastMonth = (float) $sumStmt->fetchColumn();

// Percentage change vs last month (null when last month was 0, to avoid dividing by zero).
$change = $lastMonth > 0 ? (($thisMonth - $lastMonth) / $lastMonth) * 100 : null;

// ---------- 3. Monthly expenses for the last 6 months (bar chart) ----------
$start = new DateTime('first day of this month');
$start->modify('-5 months');                         // 5 months back + this month = 6 bars

// Pre-fill every month with 0 so months without expenses still get a bar.
$months = [];
$cursor = clone $start;
for ($i = 0; $i < 6; $i++) {
    $months[$cursor->format('Y-m')] = ['label' => $cursor->format('M Y'), 'total' => 0.0];
    $cursor->modify('+1 month');
}

$stmt = db()->prepare("SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, SUM(amount) AS total
                       FROM expenses
                       WHERE user_id = ? AND expense_date >= ?
                       GROUP BY ym
                       ORDER BY ym");
$stmt->execute([$uid, $start->format('Y-m-d')]);
foreach ($stmt->fetchAll() as $row) {
    if (isset($months[$row['ym']])) {
        $months[$row['ym']]['total'] = (float) $row['total']; // replace the 0 with the real total
    }
}

// ---------- 4. This month's expenses by category (horizontal bar chart) ----------
$stmt = db()->prepare("SELECT COALESCE(c.name, 'Uncategorised') AS name, SUM(x.amount) AS total
                       FROM expenses x
                       LEFT JOIN categories c ON c.id = x.category_id
                       WHERE x.user_id = ? AND x.expense_date BETWEEN ? AND ?
                       GROUP BY c.id, c.name
                       ORDER BY total DESC");
$stmt->execute([$uid, $monthStart, $monthEnd]);
$byCategory = $stmt->fetchAll();

// ---------- 5. Lists ----------
// Products that need re-ordering, emptiest first.
$stmt = db()->prepare('SELECT id, name, sku, quantity, reorder_level FROM products
                       WHERE user_id = ? AND quantity <= reorder_level
                       ORDER BY quantity ASC, name LIMIT 6');
$stmt->execute([$uid]);
$lowStock = $stmt->fetchAll();

// Latest expenses.
$stmt = db()->prepare('SELECT x.title, x.amount, x.expense_date, c.name AS category_name
                       FROM expenses x LEFT JOIN categories c ON c.id = x.category_id
                       WHERE x.user_id = ? ORDER BY x.expense_date DESC, x.id DESC LIMIT 6');
$stmt->execute([$uid]);
$recentExpenses = $stmt->fetchAll();

// Latest stock movements.
$stmt = db()->prepare('SELECT m.type, m.quantity, m.created_at, p.name AS product_name
                       FROM stock_movements m JOIN products p ON p.id = m.product_id
                       WHERE m.user_id = ? ORDER BY m.created_at DESC, m.id DESC LIMIT 6');
$stmt->execute([$uid]);
$recentMoves = $stmt->fetchAll();

// ---------- 6. Hand the chart data to JavaScript ----------
// json_encode turns PHP arrays into JavaScript arrays. The JSON_HEX_* flags
// escape < > & ' " so the data can't break out of the <script> tag.
$jsonFlags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$chartData  = json_encode([
    'months'     => array_column($months, 'label'),
    'monthTotal' => array_column($months, 'total'),
    'catNames'   => array_column($byCategory, 'name'),
    'catTotals'  => array_map('floatval', array_column($byCategory, 'total')),
    'currency'   => CURRENCY,
], $jsonFlags);

// Chart.js from a CDN + our chart code; footer.php prints $extraScripts at the end of <body>.
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>'
              . '<script>window.DASHBOARD = ' . $chartData . ';</script>'
              . '<script src="assets/js/dashboard.js"></script>';

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Dashboard</h1>
        <div class="text-muted small"><?= e(date('l, j F Y')) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="stock.php"><i class="bi bi-arrow-left-right"></i> Stock in/out</a>
        <a class="btn btn-primary" href="expense_form.php"><i class="bi bi-plus-lg"></i> Add expense</a>
    </div>
</div>

<!-- ================= Headline numbers =================
     One "ledger strip": a single sheet split by thin vertical rules (see .ledger-strip in style.css). -->
<section class="ledger-strip mb-4" aria-label="Key numbers">
    <div>
        <div class="stat-label">Products in stock</div>
        <div class="stat-value"><?= number_format((int) $inv['product_count']) ?></div>
        <div class="stat-note"><?= number_format((int) $inv['units']) ?> units on the shelves</div>
    </div>
    <div>
        <div class="stat-label">Stock value at cost</div>
        <div class="stat-value"><?= money($inv['cost_value']) ?></div>
        <div class="stat-note">Sells for <?= money($inv['retail_value']) ?></div>
    </div>
    <!-- The whole low-stock cell is a link to the filtered product list -->
    <a href="products.php?stock=low">
        <div class="stat-label">Needs reordering</div>
        <div class="stat-value <?= (int) $inv['low_count'] > 0 ? 'text-out' : '' ?>"><?= (int) $inv['low_count'] ?></div>
        <div class="stat-note"><?= (int) $inv['out_count'] ?> completely out of stock</div>
    </a>
    <div>
        <div class="stat-label">Spent in <?= e(date('F')) ?></div>
        <div class="stat-value"><?= money($thisMonth) ?></div>
        <div class="stat-note">
            <?php if ($change === null): ?>
                Last month: <?= money($lastMonth) ?>
            <?php else: ?>
                <!-- Arrow up = spending more than last month -->
                <i class="bi bi-arrow-<?= $change >= 0 ? 'up' : 'down' ?>" aria-hidden="true"></i>
                <?= number_format(abs($change), 1) ?>% <?= $change >= 0 ? 'more' : 'less' ?> than last month
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ================= Charts ================= -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Expenses, last 6 months</div>
            <div class="card-body"><div class="chart-box"><canvas id="monthlyChart" aria-label="Bar chart of expenses for the last six months" role="img"></canvas></div></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">This month by category</div>
            <div class="card-body">
                <?php if (!$byCategory): ?>
                    <p class="text-muted text-center my-5">No expenses recorded this month yet.</p>
                <?php else: ?>
                    <div class="chart-box"><canvas id="categoryChart" aria-label="Bar chart of this month's expenses by category" role="img"></canvas></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ================= Lists ================= -->
<div class="row g-3">
    <!-- Low stock -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between">
                <span class="fw-semibold">Needs reordering</span>
                <a class="small" href="products.php?stock=low">View all</a>
            </div>
            <ul class="list-group list-group-flush">
                <?php if (!$lowStock): ?>
                    <li class="list-group-item text-muted">Every product is above its reorder level.</li>
                <?php endif; ?>
                <?php foreach ($lowStock as $p): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <a href="stock.php?product_id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a>
                            <div class="small text-muted">Reorder at <?= (int) $p['reorder_level'] ?></div>
                        </div>
                        <span class="badge bg-<?= (int) $p['quantity'] <= 0 ? 'danger' : 'warning text-dark' ?>"><?= (int) $p['quantity'] ?> left</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Recent expenses -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between">
                <span class="fw-semibold">Recent expenses</span>
                <a class="small" href="expenses.php">View all</a>
            </div>
            <ul class="list-group list-group-flush">
                <?php if (!$recentExpenses): ?>
                    <li class="list-group-item text-muted">No expenses yet. <a href="expense_form.php">Add one</a></li>
                <?php endif; ?>
                <?php foreach ($recentExpenses as $x): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <?= e($x['title']) ?>
                            <div class="small text-muted"><?= e(date('d M', strtotime($x['expense_date']))) ?>, <?= e($x['category_name'] ?? 'Uncategorised') ?></div>
                        </div>
                        <span class="fw-semibold"><?= money($x['amount']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Recent stock movements -->
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between">
                <span class="fw-semibold">Recent stock movements</span>
                <a class="small" href="stock.php">View all</a>
            </div>
            <ul class="list-group list-group-flush">
                <?php if (!$recentMoves): ?>
                    <li class="list-group-item text-muted">No stock movements yet.</li>
                <?php endif; ?>
                <?php foreach ($recentMoves as $m): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <?= e($m['product_name']) ?>
                            <div class="small text-muted"><?= e(date('d M, H:i', strtotime($m['created_at']))) ?></div>
                        </div>
                        <span class="badge <?= $m['type'] === 'in' ? 'bg-success-subtle text-in' : 'bg-danger-subtle text-out' ?>">
                            <?= $m['type'] === 'in' ? '+' : '−' ?><?= (int) $m['quantity'] ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
