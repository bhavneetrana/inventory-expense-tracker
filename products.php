<?php
/**
 * products.php   (CRUD: Read)
 * ---------------------------------------------------------------------
 * Inventory list with search, category / stock filters and pagination.
 * Also shows the total units and stock value of the filtered products.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

// ---------- 1. Read the filters from the URL ----------
$q        = query('q');         // search text (name or SKU)
$category = query('category');  // category id, "none", or '' for all
$stock    = query('stock');     // "low", "out" or '' for all

// ---------- 2. Build the WHERE clause step by step ----------
// We collect SQL pieces in $where and their values in $params,
// so every value still goes through a safe "?" placeholder.
$where  = ['p.user_id = ?'];
$params = [user_id()];

if ($q !== '') {
    // Escape % and _ so they are searched literally, then wrap in % for "contains".
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(p.name LIKE ? OR p.sku LIKE ?)';
    $params[] = $like;
    $params[] = $like;
}

if ($category === 'none') {
    $where[] = 'p.category_id IS NULL';          // products without a category
} elseif (ctype_digit($category)) {
    $where[]  = 'p.category_id = ?';             // one specific category
    $params[] = (int) $category;
}

if ($stock === 'low') {
    $where[] = 'p.quantity <= p.reorder_level';  // at or below the reorder level
} elseif ($stock === 'out') {
    $where[] = 'p.quantity <= 0';                // nothing left
}

$whereSql = implode(' AND ', $where);            // join the pieces with AND

// ---------- 3. Count rows and totals (for pagination + summary) ----------
$stmt = db()->prepare("SELECT COUNT(*) AS cnt,
                              COALESCE(SUM(p.quantity), 0) AS units,
                              COALESCE(SUM(p.quantity * p.unit_cost), 0) AS value
                       FROM products p WHERE $whereSql");
$stmt->execute($params);
$totals = $stmt->fetch();

$pager = paginate((int) $totals['cnt']); // which page, how many rows to skip

// ---------- 4. Fetch just this page of products ----------
// LIMIT/OFFSET are integers we calculated ourselves (cast with (int)), so it is safe to put them in the SQL.
$sql = "SELECT p.*, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id      -- LEFT JOIN keeps products without a category
        WHERE $whereSql
        ORDER BY p.name
        LIMIT " . PER_PAGE . ' OFFSET ' . (int) $pager['offset'];
$stmt = db()->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = get_categories(user_id(), 'product'); // for the filter dropdown

$pageTitle = 'Products';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Products</h1>
    <a class="btn btn-primary" href="product_form.php"><i class="bi bi-plus-lg"></i> Add product</a>
</div>

<!-- ---------- Filter bar (a GET form, so filters appear in the URL) ---------- -->
<form class="card card-body mb-3" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small" for="q">Search</label>
            <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Name or SKU">
        </div>
        <div class="col-md-3">
            <label class="form-label small" for="category">Category</label>
            <select class="form-select" id="category" name="category">
                <option value="">All categories</option>
                <option value="none" <?= $category === 'none' ? 'selected' : '' ?>>Uncategorised</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $category === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small" for="stock">Stock</label>
            <select class="form-select" id="stock" name="stock">
                <option value="">Any stock level</option>
                <option value="low" <?= $stock === 'low' ? 'selected' : '' ?>>Low stock</option>
                <option value="out" <?= $stock === 'out' ? 'selected' : '' ?>>Out of stock</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-dark flex-fill" type="submit">Filter</button>
            <a class="btn btn-outline-secondary" href="products.php" title="Clear filters"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</form>

<!-- ---------- Summary of the filtered set ---------- -->
<p class="text-muted small mb-2">
    <?= (int) $totals['cnt'] ?> product(s) ·
    <?= number_format((int) $totals['units']) ?> units in stock ·
    stock value <strong><?= money($totals['value']) ?></strong> (at cost)
</p>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>SKU</th>
                    <th>Name</th>
                    <th>Category</th>
                    <th class="num">Qty</th>
                    <th class="num">Unit cost</th>
                    <th class="num">Price</th>
                    <th class="num">Stock value</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$products): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No products found.</td></tr>
            <?php endif; ?>

            <?php foreach ($products as $p): ?>
                <?php
                // Pick a badge colour: red = out, yellow = low, green = fine.
                $qty   = (int) $p['quantity'];
                $badge = $qty <= 0 ? 'danger' : ($qty <= (int) $p['reorder_level'] ? 'warning text-dark' : 'success');
                ?>
                <tr>
                    <td><code><?= e($p['sku']) ?></code></td>
                    <td><?= e($p['name']) ?></td>
                    <td><?= $p['category_name'] !== null ? e($p['category_name']) : '<span class="text-muted">—</span>' ?></td>
                    <td class="num"><span class="badge bg-<?= $badge ?>"><?= $qty ?></span></td>
                    <td class="num"><?= money($p['unit_cost']) ?></td>
                    <td class="num"><?= money($p['selling_price']) ?></td>
                    <td class="num"><?= money($qty * (float) $p['unit_cost']) ?></td>
                    <td class="text-end text-nowrap">
                        <!-- Shortcut to record stock in/out for this product -->
                        <a class="btn btn-sm btn-outline-primary" href="stock.php?product_id=<?= (int) $p['id'] ?>" title="Stock in/out"><i class="bi bi-arrow-left-right"></i></a>
                        <a class="btn btn-sm btn-outline-secondary" href="product_form.php?id=<?= (int) $p['id'] ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                        <form class="d-inline" method="post" action="product_delete.php"
                              data-confirm="Delete &quot;<?= e($p['name']) ?>&quot; and its stock history?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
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
