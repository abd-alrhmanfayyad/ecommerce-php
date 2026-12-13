<?php
// admin/index.php
// Admin dashboard: 4 KPI cards, revenue of the last 6 months (bars), low-stock alerts,
// and the 5 newest orders with a one-click "next step" button.
// Nothing here is stored: every number is added up again from the tables on every visit,
// so a cancelled order drops out of the revenue on its own.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // admins only

// (1) Orders: how many, and how many are waiting (pending)
$stmt = $pdo->prepare('SELECT COUNT(*) AS total, SUM(status = ?) AS pending FROM orders');
$stmt->execute(['pending']);
$order_stats = $stmt->fetch();

// (2) Revenue = every order except cancelled ones
$stmt = $pdo->prepare('SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status <> ?');
$stmt->execute(['cancelled']);
$total_revenue = (float) $stmt->fetchColumn();

// (3) Active products = not soft-deleted. Low stock = the same rule as the product cards
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS total, SUM(stock_qty <= ?) AS low_stock
     FROM products
     WHERE deleted_at IS NULL'
);
$stmt->execute([LOW_STOCK_LIMIT]);
$product_stats = $stmt->fetch();

// (4) Customers (blocked ones too), and how many joined in the last 7 days
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS total, SUM(created_at >= NOW() - INTERVAL 7 DAY) AS new_this_week
     FROM users
     WHERE role = ?'
);
$stmt->execute(['customer']);
$customer_stats = $stmt->fetch();

// (5) Monthly revenue, the last 6 months. First every month with 0,
// so a month with no orders still gets a bar (SQL only returns months that have orders).
$months = [];   // '2026-11' => 0.0
for ($i = 5; $i >= 0; $i--) {
    $months[date('Y-m', strtotime("first day of -$i months"))] = 0.0;
}
$first_day = array_key_first($months) . '-01';   // e.g. '2026-06-01'

$stmt = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, SUM(total_amount) AS revenue
     FROM orders
     WHERE status <> ? AND created_at >= ?
     GROUP BY month"
);
$stmt->execute(['cancelled', $first_day]);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $month => $revenue) {   // month => revenue
    $months[$month] = (float) $revenue;
}

$this_month   = date('Y-m');
$max_revenue  = max($months);   // the tallest bar = 100%
$month_income = $months[$this_month];

// (6) Inventory alerts: lowest stock first (out of stock included)
$stmt = $pdo->prepare(
    'SELECT id, name, sku, stock_qty
     FROM products
     WHERE deleted_at IS NULL AND stock_qty <= ?
     ORDER BY stock_qty, name
     LIMIT 5'
);
$stmt->execute([LOW_STOCK_LIMIT]);
$low_stock = $stmt->fetchAll();

// (7) The 5 newest orders (the same query as admin/orders.php, with LIMIT)
$stmt = $pdo->prepare(
    'SELECT o.id, o.order_number, o.total_amount, o.payment_method, o.status,
            u.full_name, SUM(oi.quantity) AS item_count
     FROM orders o
     INNER JOIN users u ON u.id = o.user_id
     INNER JOIN order_items oi ON oi.order_id = o.id
     GROUP BY o.id
     ORDER BY o.id DESC
     LIMIT 5'
);
$stmt->execute();
$recent_orders = $stmt->fetchAll();

$page_title = 'Dashboard';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<h1 class="h3 mb-4">Dashboard</h1>

<!-- KPI cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card h-100 border-0 border-start border-4 border-warning shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Total revenue</div>
                <div class="fs-4 fw-bold"><?= number_format($total_revenue, 2) ?> <?= CURRENCY ?></div>
                <div class="small text-muted"><?= number_format($month_income, 2) ?> <?= CURRENCY ?> this month</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100 border-0 border-start border-4 border-primary shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Total orders</div>
                <div class="fs-4 fw-bold"><?= (int) $order_stats['total'] ?></div>
                <div class="small text-muted"><?= (int) $order_stats['pending'] ?> pending</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100 border-0 border-start border-4 border-success shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Active products</div>
                <div class="fs-4 fw-bold"><?= (int) $product_stats['total'] ?></div>
                <div class="small <?= $product_stats['low_stock'] > 0 ? 'text-danger' : 'text-muted' ?>">
                    <?= (int) $product_stats['low_stock'] ?> low stock
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card h-100 border-0 border-start border-4 border-info shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Customers</div>
                <div class="fs-4 fw-bold"><?= (int) $customer_stats['total'] ?></div>
                <div class="small text-muted">+<?= (int) $customer_stats['new_this_week'] ?> new this week</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Monthly revenue: one bar per month, the current month in orange -->
    <div class="col-lg-8">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Monthly revenue (last 6 months)</h2>
                <div class="revenue-chart d-flex align-items-end gap-3 pt-4 border-bottom" style="height: 220px;">
                    <?php foreach ($months as $month => $revenue): ?>
                        <?php
                        // Bar height = this month / the biggest month * 100 (no dividing by 0 when there are no orders)
                        $height = $max_revenue > 0 ? round($revenue / $max_revenue * 100) : 0;
                        $color  = $month === $this_month ? 'var(--bs-orange)' : 'var(--bs-gray-400)';
                        ?>
                        <div class="flex-fill position-relative rounded-top"
                            style="height: <?= $height ?>%; background-color: <?= $color ?>;">
                            <small class="position-absolute bottom-100 start-50 translate-middle-x text-nowrap text-muted">
                                <?= number_format($revenue, 2) ?>
                            </small>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex gap-3 mt-1">
                    <?php foreach ($months as $month => $revenue): ?>
                        <small class="flex-fill text-center text-muted"><?= date('M', strtotime($month . '-01')) ?></small>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Inventory alerts -->
    <div class="col-lg-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <h2 class="h6 mb-3">Inventory alerts</h2>
                <?php if (!$low_stock): ?>
                    <p class="text-muted small mb-0">All products have enough stock.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($low_stock as $product): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <a href="<?= BASE_URL ?>admin/products.php?edit=<?= $product['id'] ?>" class="text-decoration-none text-reset">
                                    <?= e($product['name']) ?>
                                    <small class="text-muted d-block"><?= e($product['sku']) ?></small>
                                </a>
                                <span class="text-danger small fw-bold text-nowrap">
                                    <?= $product['stock_qty'] > 0 ? $product['stock_qty'] . ' left' : 'Out of stock' ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recent orders -->
<div class="card shadow-sm">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 mb-0">Recent orders</h2>
            <a href="<?= BASE_URL ?>admin/orders.php" class="small">All orders</a>
        </div>
        <?php if (!$recent_orders): ?>
            <p class="text-muted small mb-0">No orders yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_orders as $row): ?>
                            <?php
                            // The forward step (the first in the list), or null when the status is final.
                            // Cancelling is not here: it is done on the order page, after a look at the order.
                            $next = ORDER_NEXT_STATUSES[$row['status']][0] ?? null;
                            ?>
                            <tr>
                                <td>#<?= e($row['order_number']) ?></td>
                                <td><?= e($row['full_name']) ?></td>
                                <td><?= (int) $row['item_count'] ?></td>
                                <td class="text-nowrap"><?= number_format($row['total_amount'], 2) ?> <?= CURRENCY ?></td>
                                <td><?= e(PAYMENT_NAMES[$row['payment_method']]) ?></td>
                                <td><span class="badge text-bg-<?= ORDER_STATUS_COLORS[$row['status']] ?>"><?= e(ucfirst($row['status'])) ?></span></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($next): ?>
                                        <!-- Sent to admin/orders.php: it checks the step, then comes back here -->
                                        <form method="POST" action="<?= BASE_URL ?>admin/orders.php" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                            <input type="hidden" name="status" value="<?= e($next) ?>">
                                            <input type="hidden" name="back" value="dashboard">
                                            <button type="submit" class="btn btn-sm btn-dark">&rarr; <?= e(ucfirst($next)) ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?= BASE_URL ?>admin/orders.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-dark">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>