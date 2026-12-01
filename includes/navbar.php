<?php
// includes/navbar.php
// The store's top menu (dark, like Figure 1). header.php loads it on store pages only,
// so it can use the page's $pdo (for the cart count).

/** @var PDO $pdo */

// File name of the page that is open now, e.g. 'shop.php' -> that link turns orange (active)
$current_page = basename($_SERVER['SCRIPT_NAME']);
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark store-navbar">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>index.php"><?= e(SITE_NAME) ?></a>

        <!-- Phones: this button opens and closes the menu (Bootstrap's JS in footer.php does it) -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#storeMenu"
                aria-controls="storeMenu" aria-expanded="false" aria-label="Open the menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="storeMenu">
            <!-- Search box: a normal GET form to shop.php, which already reads ?q= -->
            <form method="GET" action="<?= BASE_URL ?>shop.php" class="my-2 my-lg-0 ms-lg-3" role="search">
                <input type="search" name="q" class="form-control form-control-sm navbar-search"
                       placeholder="Search products..." maxlength="100" aria-label="Search products">
            </form>

            <div class="navbar-nav ms-auto align-items-lg-center">
                <a class="nav-link <?= $current_page === 'shop.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>shop.php">Shop</a>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <a class="nav-link <?= $current_page === 'orders.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>orders.php">My orders</a>
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a class="nav-link" href="<?= BASE_URL ?>admin/index.php">Admin</a>
                    <?php else: ?>
                        <a class="nav-link <?= $current_page === 'account.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>account.php">My account</a>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Cart: an orange button, like the wireframe -->
                <a class="btn btn-primary btn-sm align-self-start align-self-lg-center my-2 my-lg-0 ms-lg-2"
                   href="<?= BASE_URL ?>cart.php">Cart (<?= cart_count($pdo) ?>)</a>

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