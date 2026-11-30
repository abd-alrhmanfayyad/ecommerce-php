<?php
// Admin menu (tabs). Every admin page requires this file right after header.php.

// Admin pages: file name => tab label. Add Orders, Users and Coupons here when they are built.
$admin_tabs = [
    'index.php'      => 'Dashboard',
    'products.php'   => 'Products',
    'categories.php' => 'Categories',
    'orders.php'     => 'Orders',
];

// File name of the page that is open now, e.g. 'products.php' (without ?edit=5)
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<ul class="nav nav-tabs mb-4">
    <?php foreach ($admin_tabs as $file => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $file === $current_page ? 'active' : '' ?>"
                href="<?= BASE_URL ?>admin/<?= $file ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>