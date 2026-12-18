<?php
/**
 * index.php
 * ---------------------------------------------------------------------
 * The address you open first (http://localhost/inventory-expense-tracker/).
 * It simply forwards you: logged in -> dashboard, otherwise -> login.
 */

require __DIR__ . '/includes/bootstrap.php';

// current_user() returns null when nobody is logged in.
redirect(current_user() ? 'dashboard.php' : 'login.php');
