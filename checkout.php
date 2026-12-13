<?php
// checkout.php
// Place an order: shipping address + phone, payment method, and the order summary.
// The order is saved inside a TRANSACTION: the stock goes down, the order and its lines are saved,
// and the cart is emptied. All of it happens together, or none of it happens.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Only logged-in customers can check out (every order belongs to a user)
if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'checkout.php';   // login.php sends him back here
    set_flash('danger', 'Please log in to check out.');
    redirect('auth/login.php');
}

if (($_SESSION['user_role'] ?? '') !== 'customer') {
    set_flash('danger', 'Checkout requires a customer account.');
    redirect('cart.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

// A customer the admin blocked can still look around, but can't place an order.
// (We ask the database, because the admin may have blocked him after he logged in.)
$stmt = $pdo->prepare("SELECT status, phone FROM users WHERE id = ? AND role = 'customer'");
$stmt->execute([$_SESSION['user_id']]);
$customer = $stmt->fetch();
if (!$customer || $customer['status'] !== 'active') {
    set_flash('danger', 'Your account has been blocked.');
    redirect('cart.php');
}

// A changed cart must be reviewed before placing an order.
$summary = cart_summary($pdo, false);
$items = $summary['items'];
$subtotal = $summary['subtotal'];
$discount = $summary['discount'];
$total = $summary['total'];
$coupon_code = $summary['coupon_code'];
if (!$items || $summary['notices'] || $summary['coupon_error'] || $subtotal > MAX_ORDER) {
    set_flash('danger', 'Check your cart before placing an order.');
    redirect('cart.php');
}

// The form starts with the phone number from the customer's account
$old    = [
    'address'        => '',
    'phone'          => (string) $customer['phone'],
    'payment_method' => 'cod',
    'card_name'      => '',
    'card_expiry'    => '',
];
$errors = [];

// His saved addresses (from My account): the default one first
$stmt = $pdo->prepare(
    'SELECT id, label, address, phone, is_default
     FROM addresses
     WHERE user_id = ?
     ORDER BY is_default DESC, id DESC'
);
$stmt->execute([$_SESSION['user_id']]);
$addresses = $stmt->fetchAll();

// The chosen address: his default one, or "new" (type an address) when he has none saved
$old['address_id'] = $addresses ? (string) $addresses[0]['id'] : 'new';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['order_total'] ?? '') !== number_format($total, 2, '.', '')) {
        $errors[] = 'Your order total changed. Review it before placing your order.';
    }

    $old['payment_method'] = $_POST['payment_method'] ?? '';
    $address_choice        = $_POST['address_id'] ?? 'new';   // a saved address id, or "new"

    if ($address_choice === 'new') {
        // A new address, typed into the form
        $old['address_id'] = 'new';
        $old['address']    = trim($_POST['address'] ?? '');
        $old['phone']      = normalize_phone(trim($_POST['phone'] ?? ''));

        // Validation
        if ($old['address'] === '') {
            $errors[] = 'Please enter your shipping address.';
        } elseif (mb_strlen($old['address']) > 500) {
            $errors[] = 'The address is too long (max 500 characters).';
        }
        if (!valid_phone($old['phone'])) {
            $errors[] = 'Enter a Jordanian mobile number such as 0791234567.';
        }
    } else {
        // A saved address: only its id comes from the form. The text is read from the database,
        // and ONLY when the address is his ("AND user_id = ?"): the id of someone else's address finds nothing.
        $stmt = $pdo->prepare('SELECT id, address, phone FROM addresses WHERE id = ? AND user_id = ?');
        $stmt->execute([whole_number($address_choice), $_SESSION['user_id']]);
        $saved = $stmt->fetch();
        if ($saved) {
            $old['address_id'] = (string) $saved['id'];
            $old['address']    = $saved['address'];   // the order keeps a COPY of the text, so deleting
            $old['phone']      = normalize_phone($saved['phone']);
            if (!valid_phone($old['phone'])) {
                $errors[] = 'This saved address needs a valid Jordanian mobile number. Choose a new address.';
            }
        } else {
            $errors[] = 'Please choose a shipping address.';
        }
    }
    if (!in_array($old['payment_method'], ['cod', 'card'], true)) {   // never trust the radio buttons
        $errors[] = 'Please choose a payment method.';
    }

    // Simulated card: check the details, but NEVER save them (only 'card' goes into the order).
    // The card number and CVC are not even sent back into the form when there is an error.
    if ($old['payment_method'] === 'card') {
        $old['card_name']   = trim($_POST['card_name'] ?? '');
        $old['card_expiry'] = trim($_POST['card_expiry'] ?? '');
        $card_number        = preg_replace('/[\s-]+/', '', $_POST['card_number'] ?? '');   // "4242 4242 ..." -> "42424242..."
        $card_cvc           = trim($_POST['card_cvc'] ?? '');

        if ($old['card_name'] === '' || mb_strlen($old['card_name']) > 100) {
            $errors[] = 'Please enter the name on the card.';
        }
        if (!preg_match('/^\d{16}$/', $card_number)) {
            $errors[] = 'The card number must have 16 digits.';
        }
        // MM/YY: $parts[1] = the month, $parts[2] = the year
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $old['card_expiry'], $parts)) {
            $errors[] = 'Please enter the expiry date as MM/YY.';
        } elseif ((2000 + (int) $parts[2]) * 100 + (int) $parts[1] < (int) date('Ym')) {
            $errors[] = 'This card has expired.';   // e.g. 10/26 -> 202610, which is before 202611 (Nov 2026)
        }
        if (!preg_match('/^\d{3}$/', $card_cvc)) {
            $errors[] = 'The CVC must have 3 digits.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();   // from here, nothing is final until commit()

            // Confirm the account is still eligible when the transaction starts.
            $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer' AND status = 'active' FOR UPDATE");
            $stmt->execute([$_SESSION['user_id']]);
            if (!$stmt->fetchColumn()) {
                throw new Exception('Checkout requires an active customer account.');
            }

            // Lock this customer's cart until commit. A second checkout must still have the same items.
            $stmt = $pdo->prepare('SELECT product_id, quantity FROM cart_items WHERE user_id = ? FOR UPDATE');
            $stmt->execute([$_SESSION['user_id']]);
            $database_cart = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $expected_cart = [];
            foreach ($items as $item) {
                $expected_cart[$item['id']] = $item['quantity'];
            }
            // Compare product IDs and quantities regardless of the order of the rows.
            if ($database_cart != $expected_cart) {
                throw new Exception('Your cart changed. Review the items and try again.');
            }

            // 1) Take the stock. "AND stock_qty >= ?" stops it from going below 0,
            //    even if another customer bought the last piece one second ago
            $stmt = $pdo->prepare(
                'UPDATE products SET stock_qty = stock_qty - ?
                 WHERE id = ? AND stock_qty >= ? AND deleted_at IS NULL AND price = ? AND discount_price <=> ?'
            );
            foreach ($items as $item) {
                $stmt->execute([$item['quantity'], $item['id'], $item['quantity'], $item['price'], $item['discount_price']]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception('Sorry, ' . $item['name'] . ' changed price or stock. Your order was not placed.');
                }
            }

            // 2) The order. Its number needs the id, so: save it with a temporary number, then set ORD-<1000 + id>
            $stmt = $pdo->prepare(
                'INSERT INTO orders (order_number, user_id, subtotal, discount_amount, total_amount, coupon_code,
                                     shipping_address, shipping_phone, payment_method)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                'TMP-' . bin2hex(random_bytes(6)),
                $_SESSION['user_id'],
                $subtotal,
                $discount,
                $total,
                $coupon_code !== '' ? $coupon_code : null,
                $old['address'],
                $old['phone'],
                $old['payment_method'],
            ]);
            $order_id     = (int) $pdo->lastInsertId();
            $order_number = 'ORD-' . (1000 + $order_id);   // order 1 -> ORD-1001
            $stmt = $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?');
            $stmt->execute([$order_number, $order_id]);

            // 3) The order lines, with the price AT THE TIME OF PURCHASE (a snapshot that never changes)
            $stmt = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
            foreach ($items as $item) {
                $stmt->execute([$order_id, $item['id'], $item['quantity'], $item['unit_price']]);
            }

            // 4) Empty the cart
            $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
            $stmt->execute([$_SESSION['user_id']]);

            $pdo->commit();   // save all 4 steps together
        } catch (PDOException $e) {
            // A database error: undo every step above, as if nothing happened
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($e->getMessage());
            set_flash('danger', 'Something went wrong, so your order was not placed. Please try again.');
            redirect('cart.php');
        } catch (Exception $e) {
            // Our own stop (a product sold out): undo every step above too
            $pdo->rollBack();
            set_flash('danger', $e->getMessage());
            redirect('cart.php');
        }

        unset($_SESSION['coupon']);   // the coupon was used
        set_flash('success', 'Thank you! Your order ' . $order_number . ' was placed.');
        redirect('orders.php?id=' . $order_id);
    }
}

$page_title = 'Checkout';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">Checkout</h1>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div><?= e($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Left: shipping + payment -->
    <div class="col-lg-7">
        <form method="POST" class="card">
            <div class="card-body">
                <?= csrf_field() ?>
                <input type="hidden" name="order_total" value="<?= number_format($total, 2, '.', '') ?>">

                <h2 class="h5 mb-3">Shipping</h2>

                <?php if ($addresses): ?>
                    <!-- Saved addresses (from My account): only the id is sent, the server reads the text -->
                    <?php foreach ($addresses as $address): ?>
                        <label class="d-flex gap-2 border rounded p-3 mb-2">
                            <input class="form-check-input mt-1" type="radio" name="address_id" value="<?= e($address['id']) ?>"
                                <?= (string) $address['id'] === $old['address_id'] ? 'checked' : '' ?>>
                            <span>
                                <strong><?= e($address['label'] ?: 'Address') ?></strong>
                                <?php if ($address['is_default']): ?>
                                    <span class="badge text-bg-dark ms-1">Default</span>
                                <?php endif; ?>
                                <span class="d-block small"><?= nl2br(e($address['address'])) ?></span>
                                <span class="d-block small text-muted"><?= e($address['phone']) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <label class="d-flex gap-2 border rounded p-3 mb-3">
                        <input class="form-check-input mt-1" type="radio" name="address_id" value="new"
                            <?= $old['address_id'] === 'new' ? 'checked' : '' ?>>
                        <span>
                            <strong>Use a new address</strong>
                            <span class="d-block small text-muted">For this order only. You can save addresses in <a href="<?= BASE_URL ?>account.php">My account</a>.</span>
                        </span>
                    </label>
                <?php endif; ?>

                <!-- New address: shown when he has no saved address, or chose "Use a new address".
                     While hidden, the fields are also DISABLED: the browser doesn't check them and doesn't send them. -->
                <?php $is_new = $old['address_id'] === 'new'; ?>
                <div id="new-address" class="<?= $is_new ? '' : 'd-none' ?>">
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea id="address" name="address" class="form-control" rows="3" maxlength="500" required
                            placeholder="City, street, building, floor" <?= $is_new ? '' : 'disabled' ?>><?= e($old['address']) ?></textarea>
                    </div>
                    <div class="mb-4">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="tel" title="Jordanian mobile, e.g. 0791234567 or +962791234567" pattern="<?= e(MOBILE_PATTERN) ?>" id="phone" name="phone" class="form-control" value="<?= e($old['phone']) ?>"
                            maxlength="20" required placeholder="0791234567" <?= $is_new ? '' : 'disabled' ?>>
                    </div>
                </div>

                <h2 class="h5 mb-3">Payment</h2>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="payment_method" id="pay_cod" value="cod"
                        <?= $old['payment_method'] === 'cod' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="pay_cod">Cash on delivery</label>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="radio" name="payment_method" id="pay_card" value="card"
                        <?= $old['payment_method'] === 'card' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="pay_card">Card <span class="text-muted small">(simulated: no real card is charged)</span></label>
                </div>

                <!-- Card details: shown only when "Card" is chosen (the script at the bottom). Never saved. -->
                <?php $is_card = $old['payment_method'] === 'card'; ?>
                <div id="card-fields" class="border rounded p-3 mb-4 <?= $is_card ? '' : 'd-none' ?>">
                    <p class="small text-muted mb-3">Test card: 4242 4242 4242 4242, any future date, any 3 digits. Card details are never saved.</p>
                    <div class="mb-3">
                        <label for="card_name" class="form-label">Name on card</label>
                        <input type="text" id="card_name" name="card_name" class="form-control" value="<?= e($old['card_name']) ?>"
                            maxlength="100" autocomplete="off" <?= $is_card ? 'required' : 'disabled' ?>>
                    </div>
                    <div class="mb-3">
                        <label for="card_number" class="form-label">Card number</label>
                        <input type="text" id="card_number" name="card_number" class="form-control" inputmode="numeric"
                            maxlength="19" placeholder="4242 4242 4242 4242" autocomplete="off" <?= $is_card ? 'required' : 'disabled' ?>>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="card_expiry" class="form-label">Expiry</label>
                            <input type="text" id="card_expiry" name="card_expiry" class="form-control" value="<?= e($old['card_expiry']) ?>"
                                maxlength="5" placeholder="MM/YY" pattern="(0[1-9]|1[0-2])/[0-9]{2}" autocomplete="off" <?= $is_card ? 'required' : 'disabled' ?>>
                        </div>
                        <div class="col-6">
                            <label for="card_cvc" class="form-label">CVC</label>
                            <input type="text" id="card_cvc" name="card_cvc" class="form-control" inputmode="numeric"
                                maxlength="3" placeholder="123" pattern="[0-9]{3}" autocomplete="off" <?= $is_card ? 'required' : 'disabled' ?>>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Place order (<?= number_format($total, 2) ?> <?= CURRENCY ?>)</button>
                <a href="<?= BASE_URL ?>cart.php" class="btn btn-link w-100">Back to the cart</a>
            </div>
        </form>
    </div>

    <!-- Right: order summary -->
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mb-3">Order summary</h2>
                <?php foreach ($items as $item): ?>
                    <div class="d-flex justify-content-between small mb-2">
                        <span><?= e($item['name']) ?> × <?= $item['quantity'] ?></span>
                        <span class="text-nowrap"><?= number_format($item['line_total'], 2) ?> <?= CURRENCY ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="d-flex justify-content-between border-top pt-2">
                    <span>Subtotal</span>
                    <span><?= number_format($subtotal, 2) ?> <?= CURRENCY ?></span>
                </div>
                <?php if ($discount > 0): ?>
                    <div class="d-flex justify-content-between text-success">
                        <span>Discount (<?= e($coupon_code) ?>)</span>
                        <span>-<?= number_format($discount, 2) ?> <?= CURRENCY ?></span>
                    </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between fs-5 mt-1">
                    <strong>Total</strong>
                    <strong><?= number_format($total, 2) ?> <?= CURRENCY ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Show the card fields only when "Card" is chosen, and make them required only then
    const cardFields = document.getElementById('card-fields');
    document.querySelectorAll('input[name="payment_method"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const isCard = document.getElementById('pay_card').checked;
            cardFields.classList.toggle('d-none', !isCard);
            cardFields.querySelectorAll('input').forEach(function(input) {
                if (!isCard) input.value = '';
                input.disabled = !isCard;
                input.required = isCard;
            });
        });
    });

    // Saved addresses: show (and turn on) the new-address fields only when "Use a new address" is chosen
    const newAddress = document.getElementById('new-address');
    document.querySelectorAll('input[name="address_id"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            const isNew = radio.value === 'new';
            newAddress.classList.toggle('d-none', !isNew);
            newAddress.querySelectorAll('textarea, input').forEach(function(field) {
                field.disabled = !isNew;
            });
        });
    });
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
