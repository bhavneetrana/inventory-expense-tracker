<?php
/**
 * product_delete.php   (CRUD: Delete)
 * ---------------------------------------------------------------------
 * Deletes one product. Its stock movements are removed automatically
 * by the foreign key "ON DELETE CASCADE" in database/schema.sql.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

if (!is_post()) {           // only the delete button (a POST form) may delete
    redirect('products.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);

// Only delete if the product belongs to the logged-in user.
$stmt = db()->prepare('DELETE FROM products WHERE id = ? AND user_id = ?');
$stmt->execute([$id, user_id()]);

// rowCount() tells us how many rows were deleted: 1 = done, 0 = not found / not ours.
if ($stmt->rowCount() === 1) {
    flash('success', 'Product deleted.');
} else {
    flash('danger', 'Product not found.');
}
redirect('products.php');
