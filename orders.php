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

// One order: ?id=5, but ONLY when it belongs to this customer ("AND user_id = ?").
// Without that check, Ahmad could change the number in the address bar and read other people's orders.
$order       = null;
$order_items = [];
$order_id    = whole_number($_GET['id'] ?? '');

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

    // Its lines, with the price he paid (unit_price), not today's price
    $stmt = $pdo->prepare(
        'SELECT oi.quantity, oi.unit_price, p.name, p.slug, p.deleted_at
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?
         ORDER BY p.name'
    );
    $stmt->execute([$order['id']]);
    $order_items = $stmt->fetchAll();
}

// All his orders, newest first, with how many pieces each one has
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

$page_title = $order ? 'Order ' . $order['order_number'] : 'My orders';
require __DIR__ . '/includes/header.php';
?>

<?php if ($order): ?>
    <!-- One order -->
    <a href="<?= BASE_URL ?>orders.php" class="btn btn-link px-0 mb-2">&larr; Back to my orders</a>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">Order <?= e($order['order_number']) ?></h1>
        <span class="badge text-bg-<?= ORDER_STATUS_COLORS[$order['status']] ?>"><?= e(ucfirst($order['status'])) ?></span>
    </div>
    <p class="text-muted">
        Placed on <?= e(date('d M Y, H:i', strtotime($order['created_at']))) ?> · <?= e(PAYMENT_NAMES[$order['payment_method']]) ?>
    </p>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order_items as $line): ?>
                            <tr>
                                <td>
                                    <?php if ($line['deleted_at']): ?>
                                        <?= e($line['name']) ?>
                                    <?php else: ?>
                                        <a href="<?= BASE_URL ?>product.php?slug=<?= e($line['slug']) ?>" class="text-decoration-none"><?= e($line['name']) ?></a>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><?= e($line['unit_price']) ?> <?= CURRENCY ?></td>
                                <td><?= $line['quantity'] ?></td>
                                <td class="text-end text-nowrap"><?= number_format($line['unit_price'] * $line['quantity'], 2) ?> <?= CURRENCY ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <span>Subtotal</span>
                        <span><?= e($order['subtotal']) ?> <?= CURRENCY ?></span>
                    </div>
                    <?php if ($order['discount_amount'] > 0): ?>
                        <div class="d-flex justify-content-between text-success">
                            <span>Discount (<?= e($order['coupon_code']) ?>)</span>
                            <span>-<?= e($order['discount_amount']) ?> <?= CURRENCY ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between fs-5 border-top pt-2 mt-2">
                        <strong>Total</strong>
                        <strong><?= e($order['total_amount']) ?> <?= CURRENCY ?></strong>
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <h2 class="h6">Shipping to</h2>
                    <p class="mb-1"><?= nl2br(e($order['shipping_address'])) ?></p>
                    <p class="mb-0 text-muted"><?= e($order['shipping_phone']) ?></p>
                </div>
            </div>
        </div>
    </div>

<?php else: ?>
    <!-- All orders -->
    <h1 class="h3 mb-4">My orders</h1>

    <?php if (!$orders): ?>
        <div class="text-center py-5">
            <p class="text-muted">You have no orders yet.</p>
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary">Go to the shop</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Date</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $row): ?>
                        <tr>
                            <td><?= e($row['order_number']) ?></td>
                            <td class="text-nowrap"><?= e(date('d M Y', strtotime($row['created_at']))) ?></td>
                            <td><?= $row['item_count'] ?></td>
                            <td class="text-nowrap"><?= e($row['total_amount']) ?> <?= CURRENCY ?></td>
                            <td><?= e(PAYMENT_NAMES[$row['payment_method']]) ?></td>
                            <td><span class="badge text-bg-<?= ORDER_STATUS_COLORS[$row['status']] ?>"><?= e(ucfirst($row['status'])) ?></span></td>
                            <td class="text-end"><a href="<?= BASE_URL ?>orders.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-dark">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>