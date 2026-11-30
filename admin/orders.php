<?php
// admin/orders.php
// Admin: all orders (filter by status), the details of one order (?id=5),
// move it to its next status, and a link to the printable invoice.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';

// The steps the admin may take from each status: forward only.
// "cancelled" puts the stock back, so it is allowed only while the box is in the store,
// or after a shipped box came back (e.g. the customer refused it at the door).
// delivered and cancelled are final: no steps from them.
$next_statuses = [
    'pending'    => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped'    => ['delivered', 'cancelled'],
    'delivered'  => [],
    'cancelled'  => [],
];

// Move one order to its next status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $order_id   = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $new_status = $_POST['status'] ?? '';

    $stmt = $pdo->prepare('SELECT id, order_number, status FROM orders WHERE id = ?');
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();

    if (!$order) {
        set_flash('danger', 'Order not found.');
        redirect('admin/orders.php');
    }

    // Never trust the form: the new status must be one of the steps allowed from the status it has NOW
    $allowed = $next_statuses[$order['status']];

    if (!$allowed) {
        set_flash('danger', 'This order is ' . $order['status'] . ', so its status can\'t change any more.');
    } elseif (!in_array($new_status, $allowed, true)) {
        set_flash('danger', 'This status change is not allowed.');
    } elseif ($new_status === 'cancelled') {
        // Cancel = put the stock back AND change the status, together (a transaction again)
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
            $stmt->execute([$order['id']]);
            $restock = $pdo->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?');
            foreach ($stmt->fetchAll() as $line) {
                $restock->execute([$line['quantity'], $line['product_id']]);
            }

            $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
            $stmt->execute(['cancelled', $order['id']]);

            $pdo->commit();
            set_flash('success', 'Order ' . $order['order_number'] . ' was cancelled, and its stock was put back.');
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log($e->getMessage());
            set_flash('danger', 'Something went wrong, so the order was not changed.');
        }
    } else {
        $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $stmt->execute([$new_status, $order['id']]);
        set_flash('success', 'Order ' . $order['order_number'] . ' is now ' . $new_status . '.');
    }

    redirect('admin/orders.php?id=' . $order['id']);
}

// One order (?id=5): the order, its customer and its lines
$order       = null;
$order_items = [];
$order_id    = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if ($order_id) {
    $stmt = $pdo->prepare(
        'SELECT o.id, o.order_number, o.subtotal, o.discount_amount, o.total_amount, o.coupon_code,
                o.shipping_address, o.shipping_phone, o.payment_method, o.status, o.created_at,
                u.full_name, u.email
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         WHERE o.id = ?'
    );
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();

    if (!$order) {
        set_flash('danger', 'Order not found.');
        redirect('admin/orders.php');
    }

    $stmt = $pdo->prepare(
        'SELECT oi.quantity, oi.unit_price, p.name, p.sku
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ?
         ORDER BY p.name'
    );
    $stmt->execute([$order['id']]);
    $order_items = $stmt->fetchAll();
}

// All orders, newest first. ?status=pending shows only that status (checked against the list)
$filter = $_GET['status'] ?? '';
if (!in_array($filter, array_keys(ORDER_STATUS_COLORS), true)) {
    $filter = '';
}

$where  = '';
$params = [];
if ($filter !== '') {
    $where    = 'WHERE o.status = ?';
    $params[] = $filter;
}

$stmt = $pdo->prepare(
    "SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.status, o.created_at,
            u.full_name, SUM(oi.quantity) AS item_count
     FROM orders o
     INNER JOIN users u ON u.id = o.user_id
     INNER JOIN order_items oi ON oi.order_id = o.id
     $where
     GROUP BY o.id
     ORDER BY o.id DESC"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$page_title = $order ? 'Order ' . $order['order_number'] : 'Orders';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>

<?php if ($order): ?>
    <!-- One order -->
    <a href="<?= BASE_URL ?>admin/orders.php" class="btn btn-link px-0 mb-2">&larr; All orders</a>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <h1 class="h3 mb-0">Order <?= e($order['order_number']) ?></h1>
        <span class="badge text-bg-<?= ORDER_STATUS_COLORS[$order['status']] ?>"><?= e(ucfirst($order['status'])) ?></span>
    </div>
    <p class="text-muted">
        <?= e(date('d M Y, H:i', strtotime($order['created_at']))) ?> · <?= e(PAYMENT_NAMES[$order['payment_method']]) ?>
    </p>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>SKU</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order_items as $line): ?>
                            <tr>
                                <td><?= e($line['name']) ?></td>
                                <td><?= e($line['sku']) ?></td>
                                <td class="text-nowrap"><?= e($line['unit_price']) ?> <?= CURRENCY ?></td>
                                <td><?= $line['quantity'] ?></td>
                                <td class="text-end text-nowrap"><?= number_format($line['unit_price'] * $line['quantity'], 2) ?> <?= CURRENCY ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="ms-auto" style="max-width: 320px;">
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

        <div class="col-lg-4">
            <!-- Status: only the next steps allowed from the status it has now -->
            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="h6">Status</h2>
                    <?php if ($order['status'] === 'cancelled'): ?>
                        <p class="small text-muted mb-0">This order was cancelled, and its stock was put back.</p>
                    <?php elseif ($order['status'] === 'delivered'): ?>
                        <p class="small text-muted mb-0">This order was delivered. Its status is final.</p>
                    <?php else: ?>
                        <form method="POST" class="d-flex gap-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= $order['id'] ?>">
                            <select name="status" class="form-select form-select-sm" aria-label="Next status">
                                <?php foreach ($next_statuses[$order['status']] as $status): ?>
                                    <option value="<?= $status ?>"><?= ucfirst($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-dark">Update</button>
                        </form>
                        <p class="small text-muted mt-2 mb-0">
                            Cancelling puts the stock back and can't be undone.
                            <?php if ($order['status'] === 'shipped'): ?>
                                Cancel a shipped order only after the box is back in the store.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Customer + shipping -->
            <div class="card mb-3">
                <div class="card-body">
                    <h2 class="h6">Customer</h2>
                    <p class="mb-1"><?= e($order['full_name']) ?></p>
                    <p class="small text-muted"><?= e($order['email']) ?></p>
                    <h2 class="h6">Shipping to</h2>
                    <p class="mb-1"><?= nl2br(e($order['shipping_address'])) ?></p>
                    <p class="small text-muted mb-0"><?= e($order['shipping_phone']) ?></p>
                </div>
            </div>

            <a href="<?= BASE_URL ?>admin/invoice.php?id=<?= $order['id'] ?>" target="_blank" class="btn btn-outline-dark w-100">Print invoice</a>
        </div>
    </div>

<?php else: ?>
    <!-- All orders -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">Orders</h1>
        <form method="GET" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" aria-label="Filter by status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <?php foreach (ORDER_STATUS_COLORS as $status => $color): ?>
                    <option value="<?= $status ?>" <?= $status === $filter ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if (!$orders): ?>
        <p class="text-muted">No orders<?= $filter !== '' ? ' with this status' : '' ?> yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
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
                            <td><?= e($row['full_name']) ?></td>
                            <td class="text-nowrap"><?= e(date('d M Y', strtotime($row['created_at']))) ?></td>
                            <td><?= $row['item_count'] ?></td>
                            <td class="text-nowrap"><?= e($row['total_amount']) ?> <?= CURRENCY ?></td>
                            <td><?= e(PAYMENT_NAMES[$row['payment_method']]) ?></td>
                            <td><span class="badge text-bg-<?= ORDER_STATUS_COLORS[$row['status']] ?>"><?= e(ucfirst($row['status'])) ?></span></td>
                            <td class="text-end"><a href="<?= BASE_URL ?>admin/orders.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-dark">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>