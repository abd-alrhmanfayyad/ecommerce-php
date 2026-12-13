<?php
// cart.php
// The shopping cart: add, change the amount, remove. Works for guests (session) and users (database).
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$error = '';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'apply_coupon') {
        $code = strtoupper(trim($_POST['coupon_code'] ?? ''));
        if (!preg_match('/^' . COUPON_PATTERN . '$/D', $code)) {
            $error = 'Enter a coupon with 3 to 20 letters or numbers.';
        } else {
            $_SESSION['coupon'] = $code;
            $message = 'Coupon applied.';
        }
    } elseif ($action === 'remove_coupon') {
        unset($_SESSION['coupon']);
        $message = 'Coupon removed.';
    } elseif (in_array($action, ['add', 'update', 'remove'], true)) {
        $id = whole_number($_POST['product_id'] ?? '');
        $cart = cart_get($pdo);
        $current = $cart[$id] ?? 0;
        $stmt = $pdo->prepare('SELECT name, stock_qty FROM products WHERE id = ? AND deleted_at IS NULL AND price > 0');
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        // Cards omit quantity. Explicit invalid input must never become one.
        if ($action === 'add') {
            $qty = whole_number($_POST['quantity'] ?? '1');
        } elseif ($action === 'update') {
            $qty = whole_number($_POST['quantity'] ?? '', 0);
        } else {
            $qty = 0;
        }
        if (!$product || ($action !== 'add' && !$current)) {
            $error = 'This product is no longer available in your cart.';
        } elseif ($qty === false) {
            $error = 'Enter a valid whole quantity.';
        } else {
            $newQty = $qty;
            if ($action === 'add') {
                $newQty += $current;
            }
            if ($newQty > $product['stock_qty']) {
                $error = 'Only ' . $product['stock_qty'] . ' available. You already have ' . $current . ' in your cart.';
            } else {
                cart_set($pdo, $id, $newQty);
                if ($newQty === 0) {
                    $message = 'Item removed.';
                } elseif ($action === 'add') {
                    $message = $product['name'] . ' added to cart.';
                } else {
                    $message = 'Cart updated.';
                }
            }
        }
    } else {
        $error = 'Unknown cart action.';
    }
}

$summary = cart_summary($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($summary['coupon_error']) {
        $error = $summary['coupon_error'];
    }
    if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
        header('Content-Type: application/json');
        $html = '';
        if ($action !== 'add') {
            ob_start();
            require __DIR__ . '/includes/cart_contents.php';
            $html = ob_get_clean();
        }
        echo json_encode([
            'ok' => $error === '',
            'message' => $error ?: $message,
            'count' => $summary['count'],
            'html' => $html,
        ]);
        exit;
    }

    set_flash($error ? 'danger' : 'success', $error ?: $message);
    $_SESSION['cart_notices'] = $summary['notices'];
    redirect('cart.php');
}

$summary['notices'] = array_merge($_SESSION['cart_notices'] ?? [], $summary['notices']);
unset($_SESSION['cart_notices']);
$page_title = 'Your cart';
require __DIR__ . '/includes/header.php';
?>
<div id="cart-contents">
    <?php require __DIR__ . '/includes/cart_contents.php'; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
