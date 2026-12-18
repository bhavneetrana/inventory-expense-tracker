<?php
/**
 * expense_form.php   (CRUD: Create + Update)
 * ---------------------------------------------------------------------
 *   expense_form.php       -> add an expense
 *   expense_form.php?id=5  -> edit expense 5
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$id     = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;
$errors = [];

// Defaults for a new expense: today's date, paid in cash.
$expense = [
    'title' => '', 'amount' => '', 'category_id' => '', 'expense_date' => date('Y-m-d'),
    'payment_method' => 'cash', 'notes' => '',
];

// ---------- Editing: load the row ----------
if ($isEdit) {
    $stmt = db()->prepare('SELECT * FROM expenses WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, user_id()]);
    $row = $stmt->fetch();
    if (!$row) {
        flash('danger', 'Expense not found.');
        redirect('expenses.php');
    }
    $expense = array_map(fn ($v) => $v === null ? '' : (string) $v, $row); // everything as strings
}

// ---------- Form submitted ----------
if (is_post()) {
    verify_csrf();

    foreach (['title', 'amount', 'category_id', 'expense_date', 'payment_method', 'notes'] as $field) {
        $expense[$field] = input($field);
    }

    // ----- Validation -----
    if ($expense['title'] === '' || mb_strlen($expense['title']) > 150) {
        $errors[] = 'Title is required (maximum 150 characters).';
    }
    if (!valid_money($expense['amount']) || (float) $expense['amount'] <= 0) {
        $errors[] = 'Amount must be more than 0, like 499 or 499.50.';
    }
    if (!valid_date($expense['expense_date'])) {
        $errors[] = 'Please enter a valid date.';
    }
    if (!array_key_exists($expense['payment_method'], payment_methods())) {
        $errors[] = 'Please choose a payment method.';
    }
    if ($expense['category_id'] !== '' &&
        (!ctype_digit($expense['category_id']) || !category_belongs_to_user(user_id(), (int) $expense['category_id'], 'expense'))) {
        $errors[] = 'Please choose a valid category.';
    }

    // ----- Save -----
    if (!$errors) {
        $categoryId = $expense['category_id'] === '' ? null : (int) $expense['category_id'];
        $notes      = $expense['notes'] === '' ? null : $expense['notes'];

        if ($isEdit) {
            $stmt = db()->prepare('UPDATE expenses
                                   SET title = ?, amount = ?, category_id = ?, expense_date = ?, payment_method = ?, notes = ?
                                   WHERE id = ? AND user_id = ?');
            $stmt->execute([$expense['title'], $expense['amount'], $categoryId, $expense['expense_date'],
                            $expense['payment_method'], $notes, $id, user_id()]);
            flash('success', 'Expense updated.');
        } else {
            $stmt = db()->prepare('INSERT INTO expenses (user_id, title, amount, category_id, expense_date, payment_method, notes)
                                   VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([user_id(), $expense['title'], $expense['amount'], $categoryId, $expense['expense_date'],
                            $expense['payment_method'], $notes]);
            flash('success', 'Expense added.');
        }
        redirect('expenses.php');
    }
}

$categories = get_categories(user_id(), 'expense');
$pageTitle  = $isEdit ? 'Edit expense' : 'Add expense';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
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
                        <div class="col-12">
                            <label class="form-label" for="title">Title</label>
                            <input class="form-control" id="title" name="title" value="<?= e($expense['title']) ?>" maxlength="150" required autofocus placeholder="e.g. Electricity bill - March">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="amount">Amount (<?= e(CURRENCY) ?>)</label>
                            <input class="form-control" id="amount" name="amount" type="number" min="0.01" step="0.01" value="<?= e($expense['amount']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="expense_date">Date</label>
                            <input class="form-control" id="expense_date" name="expense_date" type="date" value="<?= e($expense['expense_date']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="category_id">Category</label>
                            <select class="form-select" id="category_id" name="category_id">
                                <option value="">— None —</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= $expense['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text"><a href="category_form.php?type=expense">+ New category</a></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="payment_method">Payment method</label>
                            <select class="form-select" id="payment_method" name="payment_method">
                                <?php foreach (payment_methods() as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= $expense['payment_method'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="notes">Notes <span class="text-muted">(optional)</span></label>
                            <textarea class="form-control" id="notes" name="notes" rows="3"><?= e($expense['notes']) ?></textarea>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Save changes' : 'Add expense' ?></button>
                        <a class="btn btn-link" href="expenses.php">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
