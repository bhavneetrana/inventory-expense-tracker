<?php
/**
 * category_form.php   (CRUD: Create + Update)
 * ---------------------------------------------------------------------
 * One form for both jobs:
 *   category_form.php?type=expense -> add a new category
 *   category_form.php?id=7         -> edit category 7
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$id       = (int) ($_GET['id'] ?? 0);  // 0 means "new category"
$isEdit   = $id > 0;
$errors   = [];
$category = ['name' => '', 'type' => query('type') === 'expense' ? 'expense' : 'product'];

// ---------- Editing: load the existing row ----------
if ($isEdit) {
    // "AND user_id = ?" makes sure users can only open their own categories.
    $stmt = db()->prepare('SELECT id, name, type FROM categories WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, user_id()]);
    $category = $stmt->fetch();

    if (!$category) {
        flash('danger', 'Category not found.');
        redirect('categories.php');
    }
}

// ---------- Form submitted ----------
if (is_post()) {
    verify_csrf();

    $category['name'] = input('name');
    // The type can only be chosen when creating; existing items depend on it.
    if (!$isEdit) {
        $category['type'] = input('type') === 'expense' ? 'expense' : 'product';
    }

    if ($category['name'] === '' || mb_strlen($category['name']) > 100) {
        $errors[] = 'Name is required (maximum 100 characters).';
    }

    // Is the name already used by another category of the same type?
    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM categories WHERE user_id = ? AND type = ? AND name = ? AND id <> ?');
        $stmt->execute([user_id(), $category['type'], $category['name'], $id]);
        if ($stmt->fetch()) {
            $errors[] = 'You already have a ' . $category['type'] . ' category with that name.';
        }
    }

    if (!$errors) {
        if ($isEdit) {
            // UPDATE an existing row (only if it belongs to this user).
            $stmt = db()->prepare('UPDATE categories SET name = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$category['name'], $id, user_id()]);
            flash('success', 'Category updated.');
        } else {
            // INSERT a new row.
            $stmt = db()->prepare('INSERT INTO categories (user_id, name, type) VALUES (?, ?, ?)');
            $stmt->execute([user_id(), $category['name'], $category['type']]);
            flash('success', 'Category added.');
        }
        // Back to the list, on the tab of the category we just saved.
        redirect('categories.php?type=' . $category['type']);
    }
}

$pageTitle = $isEdit ? 'Edit category' : 'Add category';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-5">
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
                    <div class="mb-3">
                        <label class="form-label" for="name">Name</label>
                        <input class="form-control" id="name" name="name" value="<?= e($category['name']) ?>" maxlength="100" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="type">Used for</label>
                        <!-- Disabled when editing: the type is fixed once items use the category -->
                        <select class="form-select" id="type" name="type" <?= $isEdit ? 'disabled' : '' ?>>
                            <option value="product" <?= $category['type'] === 'product' ? 'selected' : '' ?>>Products</option>
                            <option value="expense" <?= $category['type'] === 'expense' ? 'selected' : '' ?>>Expenses</option>
                        </select>
                    </div>
                    <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Save changes' : 'Add category' ?></button>
                    <a class="btn btn-link" href="categories.php?type=<?= e($category['type']) ?>">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
