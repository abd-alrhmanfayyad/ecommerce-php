<?php
// cart.php
// The shopping cart: add, change the amount, remove. Works for guests (session) and users (database).
// Every change comes as a POST form with a CSRF token, then the page redirects back here.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    // The coupon forms don't need a product, so they are handled first
    if ($action === 'apply_coupon') {
        $code = strtoupper(trim($_POST['coupon_code'] ?? ''));   // "save10" -> "SAVE10"
        if ($code === '') {
            set_flash('danger', 'Please enter a coupon code.');
        } else {
            $_SESSION['coupon'] = $code;   // only the code is saved; it is checked below on every visit
        }
        redirect('cart.php');
    }
    if ($action === 'remove_coupon') {
        unset($_SESSION['coupon']);
        set_flash('success', 'The coupon was removed.');
        redirect('cart.php');
    }

    $product_id = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT);
    $qty        = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT);

    // Never trust the form: the product must really exist and not be deleted
    $product = false;
    if ($product_id) {
        $stmt = $pdo->prepare('SELECT id, name, stock_qty FROM products WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
    }
    if (!$product) {
        set_flash('danger', 'Product not found.');
        redirect('cart.php');
    }

    $cart    = cart_get($pdo);
    $in_cart = $cart[$product['id']] ?? 0;   // how many are in the cart already
    $stock   = (int) $product['stock_qty'];
    $type    = 'success';

    // 1) Work out the new amount
    if ($action === 'add') {
        if ($qty === false || $qty < 1) {
            $qty = 1;   // the buttons on the cards send no amount -> 1 piece
        }
        $new_qty = $in_cart + $qty;   // add to what is already there
        $message = $product['name'] . ' was added to your cart.';
    } elseif ($action === 'update') {
        if ($qty === false || $qty < 0) {
            set_flash('danger', 'Please enter a valid quantity.');
            redirect('cart.php');
        }
        $new_qty = $qty;   // replace the old amount (0 = remove)
        $message = 'Your cart was updated.';
    } elseif ($action === 'remove') {
        $new_qty = 0;
        $message = $product['name'] . ' was removed from your cart.';
    } else {
        redirect('cart.php');   // unknown action: change nothing
    }

    // 2) Never more than the stock (the store can't sell what it doesn't have)
    if ($new_qty > $stock) {
        $new_qty = $stock;
        $type    = 'danger';
        if ($stock === 0) {
            $message = 'Sorry, ' . $product['name'] . ' is out of stock.';
        } else {
            $message = 'Only ' . $stock . ' of ' . $product['name'] . ' left in stock, so your cart has ' . $stock . '.';
        }
    }

    // 3) Save and come back to the cart
    cart_set($pdo, $product['id'], $new_qty);
    set_flash($type, $message);
    redirect('cart.php');
}

// Show the cart. All its products come in ONE query (WHERE id IN (?, ?, ?)), not one query per product
$cart     = cart_get($pdo);
$items    = [];
$subtotal = 0;
$notices  = [];

if ($cart) {
    $ids          = array_keys($cart);
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));   // 3 ids -> "?, ?, ?"
    $stmt = $pdo->prepare(
        "SELECT id, name, slug, image_url, stock_qty, COALESCE(discount_price, price) AS unit_price
         FROM products
         WHERE id IN ($placeholders) AND deleted_at IS NULL
         ORDER BY name"
    );
    $stmt->execute($ids);

    foreach ($stmt->fetchAll() as $item) {
        $qty = $cart[$item['id']];
        unset($cart[$item['id']]);   // found it (what stays in $cart at the end = deleted products)

        // The stock went down since it was added? Fix the cart to what is left
        if ($qty > $item['stock_qty']) {
            $qty = (int) $item['stock_qty'];
            cart_set($pdo, $item['id'], $qty);
            if ($qty === 0) {
                $notices[] = $item['name'] . ' is out of stock now, so it was removed from your cart.';
                continue;
            }
            $notices[] = 'Only ' . $qty . ' of ' . $item['name'] . ' left in stock, so your cart has ' . $qty . ' now.';
        }

        $item['quantity']   = $qty;
        $item['line_total'] = $item['unit_price'] * $qty;   // the price is from the database, never from the cart
        $subtotal          += $item['line_total'];
        $items[]            = $item;
    }

    // Products the query didn't find were deleted by the admin -> take them out of the cart
    if ($cart) {
        foreach ($cart as $deleted_id => $qty) {
            cart_set($pdo, $deleted_id, 0);
        }
        $notices[] = 'Some products in your cart are no longer sold, so they were removed.';
    }
}

// The coupon: checked again on every visit (the cart, the date or the coupon may have changed)
$coupon_code  = $_SESSION['coupon'] ?? '';
$coupon_error = '';
$discount     = 0;

if ($coupon_code !== '' && $items) {
    $check = coupon_check($pdo, $coupon_code, $subtotal);
    if ($check['error'] !== '') {
        $coupon_error = $check['error'];   // show why, then forget the code
        unset($_SESSION['coupon']);
        $coupon_code = '';
    } else {
        $discount = $check['discount'];
    }
}
$total = $subtotal - $discount;

$page_title = 'Your cart';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">Your cart</h1>

<?php foreach ($notices as $notice): ?>
    <div class="alert alert-warning"><?= e($notice) ?></div>
<?php endforeach; ?>

<?php if (!$items): ?>
    <div class="text-center py-5">
        <p class="text-muted">Your cart is empty.</p>
        <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary">Go to the shop</a>
    </div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Price</th>
                    <th>Quantity</th>
                    <th class="text-end">Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <a href="<?= BASE_URL ?>product.php?slug=<?= e($item['slug']) ?>" class="d-flex align-items-center gap-2 text-decoration-none text-dark">
                                <?php if ($item['image_url']): ?>
                                    <img src="<?= e(UPLOAD_URL . $item['image_url']) ?>" alt="" width="60" height="60" class="rounded border" style="object-fit: cover;">
                                <?php else: ?>
                                    <span class="bg-light text-muted small rounded border d-flex align-items-center justify-content-center" style="width: 60px; height: 60px;">No image</span>
                                <?php endif; ?>
                                <span><?= e($item['name']) ?></span>
                            </a>
                        </td>
                        <td class="text-nowrap"><?= e($item['unit_price']) ?> <?= CURRENCY ?></td>
                        <td>
                            <form method="POST" class="d-flex gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                <input type="number" name="quantity" value="<?= $item['quantity'] ?>" min="0" max="<?= $item['stock_qty'] ?>"
                                    class="form-control form-control-sm" style="width: 70px;" required>
                                <button type="submit" class="btn btn-sm btn-outline-dark">Update</button>
                            </form>
                        </td>
                        <td class="text-end text-nowrap"><?= number_format($item['line_total'], 2) ?> <?= CURRENCY ?></td>
                        <td class="text-end">
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="row justify-content-end">
        <div class="col-md-5 col-lg-4">
            <div class="card">
                <div class="card-body">
                    <!-- Coupon: the code + Remove when one is applied, otherwise the form -->
                    <?php if ($coupon_code !== ''): ?>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span>Coupon <span class="badge text-bg-success"><?= e($coupon_code) ?></span></span>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove_coupon">
                                <button type="submit" class="btn btn-link btn-sm text-danger p-0">Remove</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <form method="POST" class="d-flex gap-2 mb-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="apply_coupon">
                            <input type="text" name="coupon_code" class="form-control form-control-sm" placeholder="Coupon code"
                                maxlength="50" aria-label="Coupon code" required>
                            <button type="submit" class="btn btn-sm btn-outline-dark">Apply</button>
                        </form>
                        <?php if ($coupon_error !== ''): ?>
                            <p class="small text-danger mb-2"><?= e($coupon_error) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>

                    <!-- Totals -->
                    <div class="d-flex justify-content-between border-top pt-2">
                        <span>Subtotal</span>
                        <span><?= number_format($subtotal, 2) ?> <?= CURRENCY ?></span>
                    </div>
                    <?php if ($discount > 0): ?>
                        <div class="d-flex justify-content-between text-success">
                            <span>Discount</span>
                            <span>-<?= number_format($discount, 2) ?> <?= CURRENCY ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between fs-5 mt-1">
                        <strong>Total</strong>
                        <strong><?= number_format($total, 2) ?> <?= CURRENCY ?></strong>
                    </div>
                    <a href="<?= BASE_URL ?>checkout.php" class="btn btn-primary w-100 mt-3">Checkout</a>
                    <a href="<?= BASE_URL ?>shop.php" class="btn btn-link w-100">Continue shopping</a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>