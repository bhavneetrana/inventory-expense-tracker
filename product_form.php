<?php
/**
 * product_form.php   (CRUD: Create + Update)
 * ---------------------------------------------------------------------
 *   product_form.php        -> add a product (with optional opening stock)
 *   product_form.php?id=12  -> edit product 12
 *
 * Quantity can only be typed when the product is created ("opening stock").
 * After that it changes only through stock.php, so every change is logged.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;
$errors = [];

// Default values for a brand-new product (all strings, as they come from a form).
$product = [
    'name' => '', 'sku' => '', 'category_id' => '', 'description' => '',
    'quantity' => '0', 'unit_cost' => '0.00', 'selling_price' => '0.00', 'reorder_level' => '5',
];

// ---------- Editing: load the existing product ----------
if ($isEdit) {
    $stmt = db()->prepare('SELECT * FROM products WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, user_id()]);
    $row = $stmt->fetch();
    if (!$row) {
        flash('danger', 'Product not found.');
        redirect('products.php');
    }
    // Convert every value to string so the form code below treats new/edit the same way.
    $product = array_map(fn ($v) => $v === null ? '' : (string) $v, $row);
}

// ---------- Form submitted ----------
if (is_post()) {
    verify_csrf();

    // Copy the submitted fields over the defaults.
    foreach (['name', 'sku', 'category_id', 'description', 'unit_cost', 'selling_price', 'reorder_level'] as $field) {
        $product[$field] = input($field);
    }
    if (!$isEdit) {
        $product['quantity'] = input('quantity'); // opening stock only on create
    }
    $product['sku'] = strtoupper($product['sku']); // SKUs are stored in capitals

    // ----- Validation -----
    if ($product['name'] === '' || mb_strlen($product['name']) > 150) {
        $errors[] = 'Product name is required (maximum 150 characters).';
    }
    if (!preg_match('/^[A-Z0-9._-]{1,60}$/', $product['sku'])) {
        $errors[] = 'SKU is required: letters, numbers, dot, dash or underscore (max 60).';
    }
    if (!valid_money($product['unit_cost'])) {
        $errors[] = 'Unit cost must be a number like 120 or 120.50.';
    }
    if (!valid_money($product['selling_price'])) {
        $errors[] = 'Selling price must be a number like 150 or 150.00.';
    }
    if (!ctype_digit($product['reorder_level'])) {
        $errors[] = 'Reorder level must be a whole number (0 or more).';
    }
    if (!$isEdit && !ctype_digit($product['quantity'])) {
        $errors[] = 'Opening quantity must be a whole number (0 or more).';
    }
    // Category is optional, but if given it must be one of this user's product categories.
    if ($product['category_id'] !== '' &&
        (!ctype_digit($product['category_id']) || !category_belongs_to_user(user_id(), (int) $product['category_id'], 'product'))) {
        $errors[] = 'Please choose a valid category.';
    }

    // SKU must be unique for this user (ignoring the product being edited).
    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM products WHERE user_id = ? AND sku = ? AND id <> ?');
        $stmt->execute([user_id(), $product['sku'], $id]);
        if ($stmt->fetch()) {
            $errors[] = 'Another product already uses SKU ' . $product['sku'] . '.';
        }
    }

    // ----- Save -----
    if (!$errors) {
        $categoryId = $product['category_id'] === '' ? null : (int) $product['category_id']; // '' -> NULL in MySQL
        $pdo = db();

        if ($isEdit) {
            $stmt = $pdo->prepare('UPDATE products
                                   SET name = ?, sku = ?, category_id = ?, description = ?,
                                       unit_cost = ?, selling_price = ?, reorder_level = ?
                                   WHERE id = ? AND user_id = ?');
            $stmt->execute([
                $product['name'], $product['sku'], $categoryId, $product['description'],
                $product['unit_cost'], $product['selling_price'], (int) $product['reorder_level'],
                $id, user_id(),
            ]);
            flash('success', 'Product updated.');
        } else {
            $qty = (int) $product['quantity'];

            $pdo->beginTransaction(); // product + its opening stock movement succeed or fail together

            $stmt = $pdo->prepare('INSERT INTO products
                                   (user_id, name, sku, category_id, description, quantity, unit_cost, selling_price, reorder_level)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                user_id(), $product['name'], $product['sku'], $categoryId, $product['description'],
                $qty, $product['unit_cost'], $product['selling_price'], (int) $product['reorder_level'],
            ]);
            $newId = (int) $pdo->lastInsertId();

            // Log the opening stock so the history explains where the first units came from.
            if ($qty > 0) {
                $stmt = $pdo->prepare('INSERT INTO stock_movements (user_id, product_id, type, quantity, note) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([user_id(), $newId, 'in', $qty, 'Opening stock']);
            }

            $pdo->commit();
            flash('success', 'Product added.');
        }
        redirect('products.php');
    }
}

$categories = get_categories(user_id(), 'product');
$pageTitle  = $isEdit ? 'Edit product' : 'Add product';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><ul class="mb-0">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="name">Product name</label>
                            <input class="form-control" id="name" name="name" value="<?= e($product['name']) ?>" maxlength="150" required autofocus>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="sku">SKU</label>
                            <input class="form-control text-uppercase" id="sku" name="sku" value="<?= e($product['sku']) ?>" maxlength="60" required placeholder="e.g. PEN-BLU-01">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="category_id">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">— None —</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= $product['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text"><a href="category_form.php?type=product">+ New category</a></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="reorder_level">Reorder level</label>
                            <input class="form-control" id="reorder_level" name="reorder_level" type="number" min="0" step="1" value="<?= e($product['reorder_level']) ?>" required>
                            <div class="form-text">Shown as "low stock" at or below this quantity.</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label" for="unit_cost">Unit cost (<?= e(CURRENCY) ?>)</label>
                            <input class="form-control" id="unit_cost" name="unit_cost" type="number" min="0" step="0.01" value="<?= e($product['unit_cost']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="selling_price">Selling price (<?= e(CURRENCY) ?>)</label>
                            <input class="form-control" id="selling_price" name="selling_price" type="number" min="0" step="0.01" value="<?= e($product['selling_price']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <?php if ($isEdit): ?>
                                <!-- Quantity is read-only when editing; use Stock In/Out to change it -->
                                <label class="form-label">Quantity in stock</label>
                                <input class="form-control" value="<?= e($product['quantity']) ?>" disabled>
                                <div class="form-text"><a href="stock.php?product_id=<?= $id ?>">Record stock in/out</a></div>
                            <?php else: ?>
                                <label class="form-label" for="quantity">Opening quantity</label>
                                <input class="form-control" id="quantity" name="quantity" type="number" min="0" step="1" value="<?= e($product['quantity']) ?>" required>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="description">Description <span class="text-muted">(optional)</span></label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e($product['description']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4">
                        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Save changes' : 'Add product' ?></button>
                        <a class="btn btn-link" href="products.php">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
