<?php
/**
 * stock.php
 * ---------------------------------------------------------------------
 * Record stock coming IN (purchases, returns) or going OUT (sales, damage),
 * and see the movement history.
 *
 * Why a separate page instead of editing the quantity directly?
 * Every change is saved as a row in stock_movements, so you always know
 * who changed the stock, when, by how much and why (an audit trail).
 *
 * It also shows a database TRANSACTION: the product's quantity and the
 * movement row are written together, or neither is written.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$errors    = [];
$productId = (int) ($_GET['product_id'] ?? 0);  // pre-select a product when coming from products.php
$form      = ['type' => 'in', 'quantity' => '', 'note' => ''];

// ---------- Record a movement ----------
if (is_post()) {
    verify_csrf();

    $productId        = (int) ($_POST['product_id'] ?? 0);
    $form['type']     = input('type') === 'out' ? 'out' : 'in';
    $form['quantity'] = input('quantity');
    $form['note']     = input('note');

    if (!ctype_digit($form['quantity']) || (int) $form['quantity'] < 1 || (int) $form['quantity'] > 1000000) {
        $errors[] = 'Quantity must be a whole number between 1 and 1,000,000.';
    }
    if (mb_strlen($form['note']) > 255) {
        $errors[] = 'Note can be at most 255 characters.';
    }

    if (!$errors) {
        $qty = (int) $form['quantity'];
        $pdo = db();

        try {
            $pdo->beginTransaction();

            // FOR UPDATE locks this product row until commit, so two people
            // recording stock-out at the same moment can't both use the same units.
            $stmt = $pdo->prepare('SELECT id, name, quantity FROM products WHERE id = ? AND user_id = ? FOR UPDATE');
            $stmt->execute([$productId, user_id()]);
            $product = $stmt->fetch();

            if (!$product) {
                $errors[] = 'Please choose a product.';
            } elseif ($form['type'] === 'out' && $qty > (int) $product['quantity']) {
                // Never let stock go below zero.
                $errors[] = 'Only ' . (int) $product['quantity'] . ' unit(s) of "' . $product['name'] . '" in stock.';
            }

            if ($errors) {
                $pdo->rollBack(); // nothing was changed; release the lock
            } else {
                // +qty for stock in, -qty for stock out.
                $change = $form['type'] === 'in' ? $qty : -$qty;

                $stmt = $pdo->prepare('UPDATE products SET quantity = quantity + ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$change, $productId, user_id()]);

                $stmt = $pdo->prepare('INSERT INTO stock_movements (user_id, product_id, type, quantity, note) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([user_id(), $productId, $form['type'], $qty, $form['note'] !== '' ? $form['note'] : null]);

                $pdo->commit(); // both changes become permanent together

                $verb = $form['type'] === 'in' ? 'added to' : 'removed from';
                flash('success', $qty . ' unit(s) ' . $verb . ' "' . $product['name'] . '".');
                redirect('stock.php?product_id=' . $productId);
            }
        } catch (Throwable $ex) {
            // Any unexpected error: undo whatever part was done, then re-throw.
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}

// ---------- Data for the form ----------
$stmt = db()->prepare('SELECT id, name, sku, quantity FROM products WHERE user_id = ? ORDER BY name');
$stmt->execute([user_id()]);
$products = $stmt->fetchAll();

// ---------- Movement history (optionally for one product) ----------
$where  = 'm.user_id = ?';
$params = [user_id()];
if ($productId > 0) {
    $where   .= ' AND m.product_id = ?';
    $params[] = $productId;
}

$stmt = db()->prepare("SELECT COUNT(*) FROM stock_movements m WHERE $where");
$stmt->execute($params);
$pager = paginate((int) $stmt->fetchColumn());

$stmt = db()->prepare("SELECT m.*, p.name AS product_name, p.sku
                       FROM stock_movements m
                       JOIN products p ON p.id = m.product_id
                       WHERE $where
                       ORDER BY m.created_at DESC, m.id DESC
                       LIMIT " . PER_PAGE . ' OFFSET ' . (int) $pager['offset']);
$stmt->execute($params);
$movements = $stmt->fetchAll();

$pageTitle = 'Stock In/Out';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-3">Stock In / Out</h1>

<div class="row g-4">
    <!-- ---------- Left: record a movement ---------- -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">Record a movement</div>
            <div class="card-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger"><ul class="mb-0">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul></div>
                <?php endif; ?>

                <?php if (!$products): ?>
                    <p class="text-muted mb-0">Add a product first. <a href="product_form.php">Add product</a></p>
                <?php else: ?>
                <form method="post" action="stock.php">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="product_id">Product</label>
                        <select class="form-select" id="product_id" name="product_id" required>
                            <option value="">— Choose —</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int) $p['id'] ?>" <?= $productId === (int) $p['id'] ? 'selected' : '' ?>>
                                    <?= e($p['name']) ?> (<?= e($p['sku']) ?>) — <?= (int) $p['quantity'] ?> in stock
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">Movement</label>
                        <!-- Two radio buttons styled as a toggle -->
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="type" id="type_in" value="in" <?= $form['type'] === 'in' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-success" for="type_in"><i class="bi bi-box-arrow-in-down"></i> Stock in</label>
                            <input type="radio" class="btn-check" name="type" id="type_out" value="out" <?= $form['type'] === 'out' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-danger" for="type_out"><i class="bi bi-box-arrow-up"></i> Stock out</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="quantity">Quantity</label>
                        <input class="form-control" id="quantity" name="quantity" type="number" min="1" step="1" value="<?= e($form['quantity']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="note">Note <span class="text-muted">(optional)</span></label>
                        <input class="form-control" id="note" name="note" maxlength="255" value="<?= e($form['note']) ?>" placeholder="e.g. Invoice #1043, sold at counter">
                    </div>
                    <button class="btn btn-primary w-100" type="submit">Save movement</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ---------- Right: history ---------- -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">History<?= $productId > 0 ? ' (one product)' : '' ?></span>
                <?php if ($productId > 0): ?>
                    <a class="small" href="stock.php">Show all products</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Date</th><th>Product</th><th>Type</th><th class="num">Qty</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                    <?php if (!$movements): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No stock movements yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($movements as $m): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(date('d M Y, H:i', strtotime($m['created_at']))) ?></td>
                            <td><a href="stock.php?product_id=<?= (int) $m['product_id'] ?>"><?= e($m['product_name']) ?></a> <code class="small"><?= e($m['sku']) ?></code></td>
                            <td>
                                <?php if ($m['type'] === 'in'): ?>
                                    <span class="badge bg-success-subtle text-in">IN</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-out">OUT</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= $m['type'] === 'in' ? '+' : '−' ?><?= (int) $m['quantity'] ?></td>
                            <td><?= e($m['note'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pager['pages'] > 1): ?>
                <div class="card-footer bg-white d-flex justify-content-end"><?= pagination_links($pager) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
