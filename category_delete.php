<?php
/**
 * category_delete.php   (CRUD: Delete)
 * ---------------------------------------------------------------------
 * Receives the POST from the delete button on categories.php.
 * Products/expenses in the category are kept; the foreign key
 * "ON DELETE SET NULL" simply makes them uncategorised.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

// Deleting must never happen through a simple link (GET).
if (!is_post()) {
    redirect('categories.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);

// Find the category first so we know which tab to return to.
$stmt = db()->prepare('SELECT type FROM categories WHERE id = ? AND user_id = ?');
$stmt->execute([$id, user_id()]);
$type = $stmt->fetchColumn(); // false if not found / not ours

if ($type === false) {
    flash('danger', 'Category not found.');
    redirect('categories.php');
}

// "AND user_id = ?" again: a user can only delete their own rows.
$stmt = db()->prepare('DELETE FROM categories WHERE id = ? AND user_id = ?');
$stmt->execute([$id, user_id()]);

flash('success', 'Category deleted.');
redirect('categories.php?type=' . $type);
