<?php
// admin/invoice.php
// A printable invoice for one order (?id=5). It is a page of its own (no navbar, no admin tabs),
// so the printed paper shows only the invoice. The buttons are hidden when printing (d-print-none).

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';

$order_id = whole_number($_GET['id'] ?? '');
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

// The lines, with the price the customer paid (unit_price)
$stmt = $pdo->prepare(
    'SELECT oi.quantity, oi.unit_price, p.name, p.sku
     FROM order_items oi
     INNER JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?
     ORDER BY p.name'
);
$stmt->execute([$order['id']]);
$order_items = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice <?= e($order['order_number']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>assets/css/style.css" rel="stylesheet" media="screen">
</head>
<body>
<main class="container py-4 invoice" style="max-width: 800px;">
    <!-- Buttons (not printed) -->
    <div class="d-flex justify-content-between mb-4 d-print-none">
        <a href="<?= BASE_URL ?>admin/orders.php?id=<?= $order['id'] ?>" class="btn btn-link px-0">&larr; Back to the order</a>
        <button type="button" class="btn btn-primary px-4" onclick="window.print()">Print</button>
    </div>

    <!-- Store + invoice number -->
    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap border-bottom pb-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1"><?= e(SITE_NAME) ?></h1>
            <p class="text-accent fw-semibold mb-0">Invoice</p>
        </div>
        <div class="text-end">
            <p class="h5 mb-1"><?= e($order['order_number']) ?></p>
            <p class="text-muted mb-0"><?= e(date('d M Y', strtotime($order['created_at']))) ?></p>
        </div>
    </div>

    <!-- Bill to + payment -->
    <div class="row gy-3 mb-4 text-break">
        <div class="col-12 col-sm-6">
            <h2 class="h6 text-muted">Bill to</h2>
            <p class="mb-0"><?= e($order['full_name']) ?></p>
            <p class="mb-0"><?= nl2br(e($order['shipping_address'])) ?></p>
            <p class="mb-0"><?= e($order['shipping_phone']) ?></p>
            <p class="mb-0"><?= e($order['email']) ?></p>
        </div>
        <div class="col-12 col-sm-6 text-sm-end">
            <h2 class="h6 text-muted">Payment</h2>
            <p class="mb-0"><?= e(PAYMENT_NAMES[$order['payment_method']]) ?></p>
            <p class="mb-0">Status: <?= e(ucfirst($order['status'])) ?></p>
        </div>
    </div>

    <!-- Lines -->
    <div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <th>Product</th>
                <th class="text-end">Price</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($order_items as $line): ?>
                <tr>
                    <td class="text-break">
                        <strong><?= e($line['name']) ?></strong>
                        <small class="d-block text-muted"><?= e($line['sku']) ?></small>
                    </td>
                    <td class="text-end"><?= e($line['unit_price']) ?></td>
                    <td class="text-end"><?= $line['quantity'] ?></td>
                    <td class="text-end"><?= number_format($line['unit_price'] * $line['quantity'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <!-- Totals -->
    <div class="ms-auto" style="max-width: 300px;">
        <div class="d-flex justify-content-between">
            <span>Subtotal</span>
            <span><?= e($order['subtotal']) ?> <?= CURRENCY ?></span>
        </div>
        <?php if ($order['discount_amount'] > 0): ?>
            <div class="d-flex justify-content-between">
                <span>Discount (<?= e($order['coupon_code']) ?>)</span>
                <span>-<?= e($order['discount_amount']) ?> <?= CURRENCY ?></span>
            </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between fs-5 border-top pt-2 mt-2">
            <strong>Total</strong>
            <strong><?= e($order['total_amount']) ?> <?= CURRENCY ?></strong>
        </div>
    </div>

    <p class="text-center text-muted small mt-5">Thank you for shopping with <?= e(SITE_NAME) ?>.</p>
</main>
</body>
</html>