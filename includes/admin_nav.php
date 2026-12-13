<?php
// includes/admin_nav.php
// Admin layout (like Figure 2): a dark sidebar on the left + a top bar, then it opens <main>.
// Every admin page requires this file right after header.php (header.php skips the store navbar
// on admin pages). footer.php closes the divs opened here.

/** @var ?array $flash  set in header.php */

// Admin pages: file name => menu label (a new admin page needs one line here).
$admin_tabs = [
    'index.php'      => 'Dashboard',
    'products.php'   => 'Products',
    'categories.php' => 'Categories',
    'orders.php'     => 'Orders',
    'users.php'      => 'Customers',
    'coupons.php'    => 'Coupons',
];

// File name of the page that is open now, e.g. 'products.php' (without ?edit=5)
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<div class="admin-layout d-md-flex flex-grow-1">
    <!-- Sidebar: on phones it sits on top, from tablets up it is on the left -->
    <aside class="admin-sidebar bg-dark text-white p-3">
        <div class="mb-3">
            <div class="label-accent">Admin panel</div>
            <div class="fw-bold"><?= e(SITE_NAME) ?></div>
        </div>

        <nav class="nav flex-md-column gap-1">
            <?php foreach ($admin_tabs as $file => $label): ?>
                <a class="nav-link <?= $file === $current_page ? 'active' : '' ?>"
                   href="<?= BASE_URL ?>admin/<?= $file ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <hr class="border-secondary">

        <nav class="nav flex-md-column gap-1">
            <a class="nav-link" href="<?= BASE_URL ?>index.php">View store</a>
            <form method="POST" action="<?= BASE_URL ?>auth/logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="nav-link w-100 text-start">Logout</button>
            </form>
        </nav>
    </aside>

    <!-- Right side: top bar + the page itself -->
    <div class="admin-content flex-grow-1">
        <div class="bg-white border-bottom px-3 py-2 gap-2 flex-wrap d-flex justify-content-between align-items-center">
            <span class="text-muted small">Admin / <?= e($admin_tabs[$current_page] ?? 'Admin') ?></span>
            <span class="small">Admin: <strong><?= e($_SESSION['user_name']) ?></strong></span>
        </div>

        <main class="p-2 p-md-3 p-xl-4">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>