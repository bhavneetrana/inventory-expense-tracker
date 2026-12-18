<?php
/**
 * expenses.php   (CRUD: Read)
 * ---------------------------------------------------------------------
 * List of expenses with filters (date range, category, payment method,
 * search) and pagination. Shows the total of whatever is filtered.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

// ---------- 1. Filters from the URL ----------
$from     = query('from');      // YYYY-MM-DD or ''
$to       = query('to');        // YYYY-MM-DD or ''
$category = query('category');  // id, "none" or ''
$method   = query('method');    // cash / card / upi / ... or ''
$q        = query('q');         // search in title and notes

// ---------- 2. Build WHERE + parameters ----------
$where  = ['x.user_id = ?'];
$params = [user_id()];

if (valid_date($from)) {               // ignore anything that isn't a real date
    $where[]  = 'x.expense_date >= ?';
    $params[] = $from;
}
if (valid_date($to)) {
    $where[]  = 'x.expense_date <= ?';
    $params[] = $to;
}
if ($category === 'none') {
    $where[] = 'x.category_id IS NULL';
} elseif (ctype_digit($category)) {
    $where[]  = 'x.category_id = ?';
    $params[] = (int) $category;
}
if (array_key_exists($method, payment_methods())) {   // only accept known methods
    $where[]  = 'x.payment_method = ?';
    $params[] = $method;
}
if ($q !== '') {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(x.title LIKE ? OR x.notes LIKE ?)';
    $params[] = $like;
    $params[] = $like;
}
$whereSql = implode(' AND ', $where);

// ---------- 3. Count + total ----------
$stmt = db()->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(x.amount), 0) AS total FROM expenses x WHERE $whereSql");
$stmt->execute($params);
$summary = $stmt->fetch();
$pager   = paginate((int) $summary['cnt']);

// ---------- 4. This page of rows ----------
$stmt = db()->prepare("SELECT x.*, c.name AS category_name
                       FROM expenses x
                       LEFT JOIN categories c ON c.id = x.category_id
                       WHERE $whereSql
                       ORDER BY x.expense_date DESC, x.id DESC
                       LIMIT " . PER_PAGE . ' OFFSET ' . (int) $pager['offset']);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

$categories = get_categories(user_id(), 'expense');
$methods    = payment_methods();

$pageTitle = 'Expenses';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Expenses</h1>
    <a class="btn btn-primary" href="expense_form.php"><i class="bi bi-plus-lg"></i> Add expense</a>
</div>

<!-- ---------- Filters ---------- -->
<form class="card card-body mb-3" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label small" for="from">From</label>
            <input class="form-control" id="from" name="from" type="date" value="<?= e($from) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small" for="to">To</label>
            <input class="form-control" id="to" name="to" type="date" value="<?= e($to) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small" for="category">Category</label>
            <select class="form-select" id="category" name="category">
                <option value="">All</option>
                <option value="none" <?= $category === 'none' ? 'selected' : '' ?>>Uncategorised</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $category === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small" for="method">Paid by</label>
            <select class="form-select" id="method" name="method">
                <option value="">Any</option>
                <?php foreach ($methods as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= $method === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small" for="q">Search</label>
            <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Title or notes">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-dark flex-fill" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="expenses.php" title="Clear filters"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</form>

<p class="text-muted small mb-2">
    <?= (int) $summary['cnt'] ?> expense(s) · total <strong><?= money($summary['total']) ?></strong>
</p>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Paid by</th>
                    <th class="num">Amount</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$expenses): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No expenses found.</td></tr>
            <?php endif; ?>
            <?php foreach ($expenses as $x): ?>
                <tr>
                    <td class="text-nowrap"><?= e(date('d M Y', strtotime($x['expense_date']))) ?></td>
                    <td>
                        <?= e($x['title']) ?>
                        <?php if ($x['notes']): ?>
                            <!-- Short preview of the notes under the title -->
                            <div class="small text-muted"><?= e(mb_strimwidth($x['notes'], 0, 80, '…')) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $x['category_name'] !== null ? e($x['category_name']) : '<span class="text-muted">—</span>' ?></td>
                    <td><?= e($methods[$x['payment_method']] ?? $x['payment_method']) ?></td>
                    <td class="num fw-semibold"><?= money($x['amount']) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="expense_form.php?id=<?= (int) $x['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                        <form class="d-inline" method="post" action="expense_delete.php" data-confirm="Delete this expense?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pager['pages'] > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-end"><?= pagination_links($pager) ?></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
