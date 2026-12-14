<?php
// orders.php
// The customer's order history with live statuses, and the details of one order (orders.php?id=5).

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Only logged-in customers have orders
if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'orders.php';
    set_flash('danger', 'Please log in to see your orders.');
    redirect('auth/login.php');
}

if (($_SESSION['user_role'] ?? '') !== 'customer') {
    redirect('admin/orders.php');
}

function render_order_status(string $status): void
{
    $color = ORDER_STATUS_COLORS[$status];
    $label = match ($status) {
        'pending'    => 'Order received',
        'processing' => 'Being prepared',
        default      => ucfirst($status),
    };
    ?>
    <span class="badge rounded-pill bg-<?= $color ?>-subtle text-<?= $color ?>-emphasis"><?= e($label) ?></span>
    <?php
}

// Only load an order belonging to the signed-in customer.
$order       = null;
$order_id    = whole_number($_GET['id'] ?? '');
$just_placed = false;

if ($order_id) {
    $stmt = $pdo->prepare(
        'SELECT id, order_number, subtotal, discount_amount, total_amount, coupon_code,
                shipping_address, shipping_phone, payment_method, status, created_at
         FROM orders
         WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([$order_id, $_SESSION['user_id']]);
    $order = $stmt->fetch();

    if (!$order) {
        set_flash('danger', 'Order not found.');
        redirect('orders.php');
    }

    // Use checkout.php's one-time message for this order before the header renders a generic alert.
    if (($_SESSION['flash']['type'] ?? '') === 'success'
        && $_SESSION['flash']['message'] === 'Thank you! Your order ' . $order['order_number'] . ' was placed.') {
        get_flash();
        $just_placed = true;
    }

    // Show the price at purchase even if the catalog price has changed.
    $stmt = $pdo->prepare(
        'SELECT oi.quantity, oi.unit_price, p.name, p.slug, p.image_url, p.deleted_at
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?
         ORDER BY p.name'
    );
    $stmt->execute([$order['id']]);
    $order_items = $stmt->fetchAll();
    $item_count = array_sum(array_column($order_items, 'quantity'));
} else {
    $stmt = $pdo->prepare(
        'SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.status, o.created_at,
                SUM(oi.quantity) AS item_count
         FROM orders o
         INNER JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ?
         GROUP BY o.id
         ORDER BY o.id DESC'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $orders = $stmt->fetchAll();
}

$page_title = $order ? 'Order ' . $order['order_number'] : 'My orders';
require __DIR__ . '/includes/header.php';
?>

<div class="customer-orders mx-auto py-2 py-lg-3">
<?php if ($order): ?>
    <header class="card p-3 p-sm-4 mb-3 flex-lg-row align-items-center justify-content-between gap-3">
        <div class="d-flex flex-column flex-sm-row align-items-center gap-2 gap-sm-3 text-center text-sm-start">
            <?php if ($just_placed): ?>
                <svg class="text-success bg-success-subtle rounded-circle p-2 flex-shrink-0" width="64" height="64"
                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path d="m5 12 4.5 4.5L19 7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            <?php endif; ?>
            <div>
                <?php if ($just_placed): ?>
                    <h1 class="h3 mb-1">Order placed successfully!</h1>
                    <strong class="d-block d-sm-inline">Order <?= e($order['order_number']) ?></strong>
                    <span class="d-none d-sm-inline text-muted mx-1" aria-hidden="true">·</span>
                <?php else: ?>
                    <div class="d-flex flex-wrap justify-content-center justify-content-sm-start align-items-center gap-2 mb-1">
                        <h1 class="h3 mb-0">Order <?= e($order['order_number']) ?></h1>
                        <?php render_order_status($order['status']); ?>
                    </div>
                <?php endif; ?>
                <span class="text-muted">Placed on <?= e(date('d M Y, H:i', strtotime($order['created_at']))) ?></span>
            </div>
        </div>
        <div class="d-grid d-sm-flex gap-2 align-self-stretch align-self-sm-center">
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary py-2 px-3">Continue Shopping</a>
            <a href="<?= BASE_URL ?>orders.php" class="btn btn-outline-dark py-2 px-3">View My Orders</a>
        </div>
    </header>

    <div class="row g-3">
        <div class="col-lg-8">
            <section class="card px-3 px-sm-4">
                <div class="d-flex align-items-center justify-content-between border-bottom py-3">
                    <h2 class="h5 mb-0">Items ordered</h2>
                    <span class="text-muted"><?= $item_count ?> <?= $item_count === 1 ? 'item' : 'items' ?></span>
                </div>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($order_items as $line): ?>
                        <li class="order-item py-3">
                            <?php if ($line['image_url'] && is_file(UPLOAD_PATH . $line['image_url'])): ?>
                                <img class="order-thumb rounded-3 object-fit-contain" src="<?= e(UPLOAD_URL . $line['image_url']) ?>" alt="">
                            <?php else: ?>
                                <span class="order-thumb rounded-3 d-grid align-items-center text-center text-muted small">No image</span>
                            <?php endif; ?>
                            <div class="fw-semibold">
                                <?php if ($line['deleted_at']): ?>
                                    <?= e($line['name']) ?>
                                <?php else: ?>
                                    <a class="text-dark" href="<?= BASE_URL ?>product.php?slug=<?= e($line['slug']) ?>"><?= e($line['name']) ?></a>
                                <?php endif; ?>
                                <small class="d-block text-muted fw-normal mt-1">
                                    Qty <?= (int) $line['quantity'] ?> &nbsp;·&nbsp; <?= number_format($line['unit_price'], 2) ?> <?= CURRENCY ?> each
                                </small>
                            </div>
                            <strong class="text-end"><?= number_format($line['unit_price'] * $line['quantity'], 2) ?> <?= CURRENCY ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </div>

        <div class="col-lg-4 d-flex flex-column gap-3 align-self-start">
            <section class="card card-body cart-summary">
                <h2 class="h5 mb-3">Order summary</h2>
                <div class="d-flex justify-content-between gap-2">
                    <span class="text-muted">Subtotal</span>
                    <span><?= number_format($order['subtotal'], 2) ?> <?= CURRENCY ?></span>
                </div>
                <?php if ($order['discount_amount'] > 0): ?>
                    <div class="d-flex justify-content-between gap-2 mt-2 text-success">
                        <span>Discount (<?= e($order['coupon_code']) ?>)</span>
                        <span class="text-nowrap">−<?= number_format($order['discount_amount'], 2) ?> <?= CURRENCY ?></span>
                    </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between fs-5 border-top pt-3 mt-3">
                    <strong>Total</strong>
                    <strong class="text-accent"><?= number_format($order['total_amount'], 2) ?> <?= CURRENCY ?></strong>
                </div>
            </section>

            <section class="card card-body">
                <h2 class="h5 d-flex align-items-center gap-2">
                    <svg class="text-accent" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/>
                    </svg>
                    Shipping information
                </h2>
                <p class="mb-1"><?= nl2br(e($order['shipping_address'])) ?></p>
                <p class="mb-0 text-muted"><?= e($order['shipping_phone']) ?></p>
            </section>

            <section class="card card-body">
                <h2 class="h5 d-flex align-items-center gap-2">
                    <svg class="text-accent" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="2" y="4" width="20" height="16" rx="3"/><path d="M2 9h20M6 15h5"/>
                    </svg>
                    Payment method
                </h2>
                <p class="mb-0"><?= e(PAYMENT_NAMES[$order['payment_method']]) ?></p>
            </section>
        </div>
    </div>
<?php else: ?>
    <h1 class="h3 mb-3">My orders</h1>
    <?php if (!$orders): ?>
        <div class="card text-center align-items-center py-5">
            <p class="text-muted">You have no orders yet.</p>
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary">Go to the shop</a>
        </div>
    <?php else: ?>
        <ul class="card list-unstyled px-3 px-sm-4">
            <?php foreach ($orders as $row): ?>
                <li class="order-history-row py-3">
                    <div>
                        <strong><?= e($row['order_number']) ?></strong>
                        <small class="d-block text-muted"><?= e(date('d M Y', strtotime($row['created_at']))) ?></small>
                    </div>
                    <div>
                        <strong><?= number_format($row['total_amount'], 2) ?> <?= CURRENCY ?></strong>
                        · <?= (int) $row['item_count'] ?> <?= $row['item_count'] == 1 ? 'item' : 'items' ?>
                        <small class="d-block text-muted"><?= e(PAYMENT_NAMES[$row['payment_method']]) ?></small>
                    </div>
                    <?php render_order_status($row['status']); ?>
                    <a href="<?= BASE_URL ?>orders.php?id=<?= $row['id'] ?>" class="btn btn-outline-dark btn-sm">View details<span class="visually-hidden"> for <?= e($row['order_number']) ?></span></a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
