<?php
// includes/navbar.php
// The store's top menu (dark, like Figure 1). header.php loads it on store pages only,
// so it can use the page's $pdo (for the cart count).

/** @var PDO $pdo */

// File name of the page that is open now, e.g. 'shop.php' -> that link turns orange (active)
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<nav class="navbar navbar-expand-lg navbar-dark sticky-top store-navbar">
    <div class="container gap-lg-3">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>index.php">
            <svg width="31" height="31" viewBox="0 0 32 32" aria-hidden="true">
                <rect width="32" height="32" rx="9" fill="currentColor"/>
                <path fill="#17191e" d="M19 4 7 18h8l-2 10 12-15h-8z"/>
            </svg>
            <?= e(SITE_NAME) ?>
        </a>
        <form id="nav-search" action="<?= BASE_URL ?>shop.php" role="search" class="position-relative">
            <input type="search" name="q" class="form-control" autocomplete="off" maxlength="100"
                   placeholder="Search products" aria-label="Search products"
                   aria-controls="<?= $current_page === 'shop.php' ? 'shop-results' : 'suggestions' ?>">
            <button aria-label="Search">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                </svg>
            </button>
            <?php if ($current_page !== 'shop.php'): ?>
                <div id="suggestions" aria-live="polite" hidden></div>
            <?php endif; ?>
        </form>

        <a class="cart-icon ms-auto ms-lg-0 order-lg-last" href="<?= BASE_URL ?>cart.php">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 3h3l3 13h11l3-9H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>
            </svg>
            <span class="visually-hidden">Shopping cart, units</span>
            <span id="cart-count" aria-live="polite"><?= $summary['count'] ?? cart_count($pdo) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#storeMenu"
                aria-controls="storeMenu" aria-expanded="false" aria-label="Open the menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="storeMenu">
            <div class="navbar-nav ms-auto align-items-lg-center">
                <a class="nav-link <?= $current_page === 'shop.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>shop.php">Shop</a>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if ($_SESSION['user_role'] === 'customer'): ?>
                        <a class="nav-link <?= $current_page === 'orders.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>orders.php">My orders</a>
                    <?php endif; ?>
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a class="nav-link" href="<?= BASE_URL ?>admin/index.php">Admin</a>
                    <?php else: ?>
                        <a class="nav-link <?= $current_page === 'account.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>account.php">My account</a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <span class="navbar-text ms-lg-3">Hi, <?= e($_SESSION['user_name']) ?></span>
                    <form method="POST" action="<?= BASE_URL ?>auth/logout.php" class="d-inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-link nav-link">Logout</button>
                    </form>
                <?php else: ?>
                    <a class="nav-link ms-lg-2" href="<?= BASE_URL ?>auth/login.php">Login</a>
                    <a class="nav-link" href="<?= BASE_URL ?>auth/register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
