<?php
/**
 * categories.php   (CRUD: Read)
 * ---------------------------------------------------------------------
 * Lists the user's product and expense categories, with how many
 * products / expenses use each one. Links to add, edit and delete.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

// Which tab is open: ?type=product (default) or ?type=expense
$type = query('type') === 'expense' ? 'expense' : 'product';

// For every category, two small subqueries count how many products and
// expenses point at it (categories with zero items still appear, with 0).
$sql = 'SELECT c.id, c.name, c.created_at,
               (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count,
               (SELECT COUNT(*) FROM expenses x WHERE x.category_id = c.id) AS expense_count
        FROM categories c
        WHERE c.user_id = ? AND c.type = ?
        ORDER BY c.name';
$stmt = db()->prepare($sql);
$stmt->execute([user_id(), $type]);
$categories = $stmt->fetchAll();

$pageTitle = 'Categories';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Categories</h1>
    <!-- Pass the current tab's type so the new category gets it by default -->
    <a class="btn btn-primary" href="category_form.php?type=<?= e($type) ?>"><i class="bi bi-plus-lg"></i> Add category</a>
</div>

<!-- Tabs to switch between product and expense categories -->
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link<?= $type === 'product' ? ' active' : '' ?>" href="?type=product">Product categories</a></li>
    <li class="nav-item"><a class="nav-link<?= $type === 'expense' ? ' active' : '' ?>" href="?type=expense">Expense categories</a></li>
</ul>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Name</th>
                    <th class="num"><?= $type === 'product' ? 'Products' : 'Expenses' ?></th>
                    <th>Created</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$categories): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">No categories yet.</td></tr>
            <?php endif; ?>

            <?php foreach ($categories as $c): ?>
                <tr>
                    <td><?= e($c['name']) ?></td>
                    <td class="num"><?= (int) ($type === 'product' ? $c['product_count'] : $c['expense_count']) ?></td>
                    <td><?= e(date('d M Y', strtotime($c['created_at']))) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="category_form.php?id=<?= (int) $c['id'] ?>"><i class="bi bi-pencil"></i> Edit</a>
                        <!-- Deleting changes data, so it is a POST form with a CSRF token and a confirm box -->
                        <form class="d-inline" method="post" action="category_delete.php"
                              data-confirm="Delete category &quot;<?= e($c['name']) ?>&quot;? Items in it will become uncategorised.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
