<?php
/**
 * expense_delete.php   (CRUD: Delete)
 * ---------------------------------------------------------------------
 * Deletes one expense after the user confirms on expenses.php.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

if (!is_post()) {          // deletes are POST-only
    redirect('expenses.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);

// "AND user_id = ?" means a user can never delete someone else's expense.
$stmt = db()->prepare('DELETE FROM expenses WHERE id = ? AND user_id = ?');
$stmt->execute([$id, user_id()]);

flash($stmt->rowCount() === 1 ? 'success' : 'danger',
      $stmt->rowCount() === 1 ? 'Expense deleted.' : 'Expense not found.');
redirect('expenses.php');
