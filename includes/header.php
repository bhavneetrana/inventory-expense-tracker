<?php
/**
 * includes/header.php
 * ---------------------------------------------------------------------
 * Top half of every page: <head>, the navigation bar and flash messages.
 * A page sets $pageTitle first, then does:  require __DIR__ . '/includes/header.php';
 */

$user = current_user();          // null for guests (login/register pages)
$page = current_page();          // e.g. "products.php", used to highlight the menu

// Menu entries: file => [label, Bootstrap Icons name].
$menu = [
    'dashboard.php'  => ['Dashboard', 'speedometer2'],
    'products.php'   => ['Products', 'box-seam'],
    'stock.php'      => ['Stock In/Out', 'arrow-left-right'],
    'expenses.php'   => ['Expenses', 'wallet2'],
    'categories.php' => ['Categories', 'tags'],
    'reports.php'    => ['Reports', 'bar-chart-line'],
];

// Form pages belong to a menu section (product_form.php -> Products) so it stays highlighted.
$sectionOf = [
    'product_form.php'  => 'products.php',
    'expense_form.php'  => 'expenses.php',
    'category_form.php' => 'categories.php',
];
$activeSection = $sectionOf[$page] ?? $page;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <!-- Makes the layout scale properly on phones -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Browser tab text: "Products · Inventory & Expense Tracker" -->
    <title><?= e(($pageTitle ?? 'Home') . ' · ' . APP_NAME) ?></title>
    <!-- Bootstrap 5 (layout + components) and Bootstrap Icons, loaded from a CDN -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- IBM Plex Sans: a typeface made for data and forms, with equal-width digits for ledgers -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&display=swap">
    <!-- Our own design layer on top of Bootstrap -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="<?= $user ? 'app' : 'guest' ?>">

<?php if ($user): ?>
<!-- ============ Navigation bar (only for logged-in users) ============ -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand fw-semibold" href="dashboard.php">
            <i class="bi bi-journal-bookmark"></i> <?= e(APP_NAME) ?>
        </a>
        <!-- Hamburger button that opens the menu on small screens -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <?php foreach ($menu as $file => [$label, $icon]): ?>
                    <li class="nav-item">
                        <!-- "active" class highlights the section we're in -->
                        <a class="nav-link<?= $activeSection === $file ? ' active' : '' ?>" href="<?= e($file) ?>">
                            <i class="bi bi-<?= e($icon) ?>"></i> <?= e($label) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <!-- User menu on the right -->
            <div class="dropdown">
                <button class="btn btn-outline-light btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle"></i> <?= e($user['name']) ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="profile.php"><i class="bi bi-gear"></i> Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <!-- Logout is a POST form (with CSRF token) so a link on another site can't log you out -->
                        <form method="post" action="logout.php">
                            <?= csrf_field() ?>
                            <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right"></i> Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<!-- Main content area; each page's HTML goes inside this <main> -->
<main class="<?= $user ? 'container-fluid py-4 px-lg-4' : 'container py-5' ?>">

    <!-- ============ Flash messages (shown once after a redirect) ============ -->
    <?php foreach (get_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($f['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>
