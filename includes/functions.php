<?php
// includes/functions.php
// Helper functions that every page uses. Each page loads this file once (require_once),
// right after constants.php and database.php. Loading it also starts the session.

// Make text safe to print inside HTML: <script> becomes &lt;script&gt; (stops XSS).
// Use it every time you print something that came from a user or the database.
function e(mixed $text): string
{
    $safe = htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    return $safe;
}

// Start the session once, with safer cookie settings.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,    // JavaScript can't read the session cookie (protects it from XSS)
        'samesite' => 'Lax',   // other websites can't send it with their POST forms (helps against CSRF)
        'secure'   => false,   // set to true on a real HTTPS site (see README)
    ]);
    session_start();
}

// Our form fields are single strings. Multi-file uploads are handled separately in $_FILES.
foreach ([$_GET, $_POST] as $fields) {
    foreach ($fields as $field) {
        if (!is_string($field) || str_contains($field, "\0")) {
            http_response_code(400);
            exit('Invalid form field.');
        }
    }
}

// Only whole decimal numbers, within the unsigned INT range. Zero is optional.
function whole_number(string $value, int $min = 1, int $max = 4294967295): int|false
{
    if (!ctype_digit($value) || strlen($value) > 10 || $value < $min || $value > $max) {
        return false;
    }
    return (int) $value;
}

function valid_money(string $value, bool $allowZero = false, float $max = MAX_PRICE): bool
{
    return preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/D', $value)
        && ($allowZero || $value > 0) && $value <= $max;
}

// Keep invalid input visible so the customer can correct it.
function normalize_phone(string $phone): string
{
    if (strlen($phone) > 20 || !preg_match('/^' . MOBILE_PATTERN . '$/D', $phone)) {
        return $phone;
    }
    $digits = str_replace([' ', '-'], '', $phone);
    return '+962' . substr($digits, -9);
}

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^\+9627[789][0-9]{7}$/D', $phone);
}

// Ignore invalid sale prices even on older records.
function sale_price(array $product): ?string
{
    $sale = $product['discount_price'];
    return $sale > 0 && $sale < $product['price'] ? $sale : null;
}

// Send the browser to another page of the site, e.g. redirect('auth/login.php').
function redirect(string $page): never
{
    header('Location: ' . BASE_URL . $page);
    exit;   // stop here: without exit, the rest of the page would still run
}

// Save a one-time message (type 'success' or 'danger') to show on the next page.
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// Take the one-time message, or null when there is none. header.php calls it.
function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);   // remove it, so it shows only once
    return $flash;
}

// The secret CSRF token of this session. It is made once, then reused.
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));   // 64 random hex characters
    }
    return $_SESSION['csrf_token'];
}

// The hidden input that carries the token. Print it inside every POST form.
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// Stop the request when the form's token is missing or wrong (a forged form from another site).
// Call it first, at the top of every POST handler.
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $sent)) {   // hash_equals: safe compare that doesn't leak timing
        http_response_code(403);
        die('Invalid request.');
    }
}

// Make a URL-friendly slug from a name: "Gaming Chairs" becomes "gaming-chairs"
function make_slug(string $text): string
{
    $slug = strtolower(trim($text));                   // small letters
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);  // spaces and symbols become "-"
    $slug = trim($slug, '-');                          // remove "-" from the start and the end
    return $slug;
}

// Check an uploaded image. Returns an error message, or '' when the image is OK.
function image_error(array $file): string
{
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The upload failed. Please try again.';
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return 'The image is too big (max 2 MB).';
    }

    // The X-ray: read the real type from the file itself, not from the name
    $type = mime_content_type($file['tmp_name']);
    if (!in_array($type, ALLOWED_IMAGE_TYPES, true)) {
        return 'Only JPG, PNG or WEBP images are allowed.';
    }
    return '';
}

// Save a checked image into assets/uploads/<folder>/ with a random name.
// Returns the path to store in the database, e.g. "categories/3f9a1c7e.jpg"
function save_image(array $file, string $folder): string
{
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $type = mime_content_type($file['tmp_name']);
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$type];   // random name + the REAL extension

    $directory = UPLOAD_PATH . $folder;
    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
        // Another upload may have created the folder at the same time.
        if (!is_dir($directory)) {
            throw new RuntimeException('Cannot create upload folder.');
        }
    }
    if (!@move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
        throw new RuntimeException('Cannot save image.');
    }
    return $folder . '/' . $name;
}

// Delete an image file from assets/uploads/ (only if it exists)
function delete_image(?string $path): void
{
    if ($path && is_file(UPLOAD_PATH . $path)) {
        unlink(UPLOAD_PATH . $path);
    }
}


// ---------- Cart ----------
// The cart is a list [product_id => quantity], e.g. [5 => 2, 1 => 1].
// It lives in 2 places: guests -> the session ($_SESSION['cart']), logged-in users -> the cart_items table.
// Only ids and amounts are saved, never prices: prices are always read fresh from the products table.
// These functions take $pdo as a parameter, because a function can't see the page's variables.

// Read the cart as [product_id => quantity]
function cart_get(PDO $pdo): array
{
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare('SELECT product_id, quantity FROM cart_items WHERE user_id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);   // 2 columns -> [first => second], e.g. [5 => 2]
    }
    return $_SESSION['cart'] ?? [];
}

// Set the amount of one product in the cart (0 removes it)
function cart_set(PDO $pdo, int $product_id, int $qty): void
{
    if (isset($_SESSION['user_id'])) {
        if ($qty > 0) {
            // A new row, or, when this user already has this product (the UNIQUE key), change its amount
            $stmt = $pdo->prepare(
                'INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity = ?'
            );
            $stmt->execute([$_SESSION['user_id'], $product_id, $qty, $qty]);
        } else {
            $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?');
            $stmt->execute([$_SESSION['user_id'], $product_id]);
        }
        return;
    }

    if ($qty > 0) {
        $_SESSION['cart'][$product_id] = $qty;
    } else {
        unset($_SESSION['cart'][$product_id]);
    }
}

// After login: move the guest cart into the user's saved cart (same product -> the amounts are added).
// Returns how many pieces were moved (0 = the guest cart was empty), so login.php can tell the customer.
function cart_merge(PDO $pdo): int
{
    if (empty($_SESSION['cart'])) {
        return 0;
    }
    $saved = cart_get($pdo);
    $moved = 0;
    $stmt = $pdo->prepare('SELECT stock_qty FROM products WHERE id = ? AND deleted_at IS NULL');
    foreach ($_SESSION['cart'] as $id => $qty) {
        $stmt->execute([$id]);
        $stock = (int) $stmt->fetchColumn();
        $previous = $saved[$id] ?? 0;
        $newQty = min($stock, $previous + $qty);
        cart_set($pdo, $id, $newQty);
        $moved += max(0, $newQty - $previous);
    }
    unset($_SESSION['cart']);
    return $moved;
}

// Use the same stock limits for the navbar and the full cart.
function available_cart_items(PDO $pdo, array $cart, bool $stockOnly = false): array
{
    if (!$cart) {
        return [];
    }

    $marks = implode(',', array_fill(0, count($cart), '?'));
    $from = "FROM products WHERE id IN ($marks) AND deleted_at IS NULL AND price > 0";
    if ($stockOnly) {
        $sql = "SELECT id, stock_qty $from";
    } else {
        $sql = "SELECT id, name, slug, image_url, price, discount_price, stock_qty $from ORDER BY name";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_keys($cart));

    $items = [];
    foreach ($stmt as $item) {
        $item['quantity'] = min($cart[$item['id']], $item['stock_qty']);
        if ($item['quantity'] > 0) {
            $items[] = $item;
        }
    }
    return $items;
}

// Count available units without changing the cart on unrelated pages.
function cart_count(PDO $pdo): int
{
    $items = available_cart_items($pdo, cart_get($pdo), true);
    return array_sum(array_column($items, 'quantity'));
}

// Rebuild prices from the catalog. Only the cart page repairs stale quantities and coupons.
function cart_summary(PDO $pdo, bool $repair = true): array
{
    $cart = cart_get($pdo);
    $items = [];
    $notices = [];
    $subtotal = 0;
    $count = 0;
    foreach (available_cart_items($pdo, $cart) as $item) {
        $id = $item['id'];
        $qty = $item['quantity'];
        if ($qty != $cart[$id]) {
            $notices[] = $item['name'] . ' was reduced to the available stock of ' . $qty . '.';
            if ($repair) {
                cart_set($pdo, $id, $qty);
            }
        }
        unset($cart[$id]);
        $item['unit_price'] = sale_price($item) ?? $item['price'];
        $item['line_total'] = round($item['unit_price'] * $qty, 2);
        $subtotal += $item['line_total'];
        $count += $qty;
        $items[] = $item;
    }

    // Anything left is unavailable.
    if ($cart) {
        $notices[] = 'Unavailable items were removed from your cart.';
        if ($repair) {
            foreach ($cart as $id => $qty) {
                cart_set($pdo, $id, 0);
            }
        }
    }

    $subtotal = round($subtotal, 2);
    $coupon_code = $_SESSION['coupon'] ?? '';
    $coupon_error = '';
    $discount = 0;
    if ($coupon_code !== '' && $items) {
        $check = coupon_check($pdo, $coupon_code, $subtotal);
        $coupon_error = $check['error'];
        $discount = $check['discount'];
    }
    if (!$items || $coupon_error !== '') {
        $coupon_code = '';
        if ($repair) {
            unset($_SESSION['coupon']);
        }
    }
    $total = round($subtotal - $discount, 2);
    return [
        'items' => $items,
        'count' => $count,
        'notices' => $notices,
        'subtotal' => $subtotal,
        'coupon_code' => $coupon_code,
        'coupon_error' => $coupon_error,
        'discount' => $discount,
        'total' => $total,
    ];
}

// ---------- Coupon ----------
// Check a coupon code against the cart subtotal.
// Returns ['discount' => the amount off, 'error' => a message], and 'error' is '' when the coupon is OK.
// It is called every time the cart is shown (and again at checkout), because the cart, the date
// or the coupon itself may have changed since the customer typed the code.
function coupon_check(PDO $pdo, string $code, float $subtotal): array
{
    // expires_at < NOW() is done by the database, so PHP and MySQL never disagree about the time
    $stmt = $pdo->prepare(
        'SELECT discount_type, discount_value, min_order, is_active, expires_at < NOW() AS is_expired
         FROM coupons
         WHERE code = ?'
    );
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon || !$coupon['is_active'] || $coupon['discount_value'] <= 0
        || $coupon['min_order'] < 0 || ($coupon['discount_type'] === 'percent' && $coupon['discount_value'] > 100)) {
        return ['discount' => 0, 'error' => 'This coupon code is not valid.'];
    }
    if ($coupon['is_expired']) {
        return ['discount' => 0, 'error' => 'This coupon has expired.'];
    }
    if ($subtotal < $coupon['min_order']) {
        return ['discount' => 0, 'error' => 'This coupon needs an order of at least ' . $coupon['min_order'] . ' ' . CURRENCY . '.'];
    }

    if ($coupon['discount_type'] === 'percent') {
        $discount = $subtotal * $coupon['discount_value'] / 100;   // 10% of 144.00 = 14.40
    } else {
        $discount = (float) $coupon['discount_value'];             // fixed: 5 JD off
    }
    $discount = min(round($discount, 2), $subtotal);   // never more than the order itself
    return ['discount' => $discount, 'error' => ''];
}


// ---------- Reviews ----------

// Stars for a rating, e.g. stars(4.4) = "★★★★☆" (rounded to the nearest whole star).
// No user text goes in, so the result is safe to echo.
function stars(float $rating): string
{
    $full = (int) round($rating);
    return str_repeat('★', $full) . str_repeat('☆', 5 - $full);
}

// Did this customer RECEIVE this product? (he has a DELIVERED order with it)
// Only these "verified buyers" can review it.
function has_received_product(PDO $pdo, int $user_id, int $product_id): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM orders o
         INNER JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ? AND oi.product_id = ? AND o.status = ?
         LIMIT 1'
    );
    $stmt->execute([$user_id, $product_id, 'delivered']);
    return (bool) $stmt->fetchColumn();   // a row = yes, nothing = no
}

// A piece of SQL for product lists (home, shop, related products).
// It joins a small table that is built on the fly: one row per product with its average stars and
// its number of reviews. LEFT JOIN, so products with no reviews stay (their avg_rating is NULL).
// Use it after "FROM products p": ... FROM products p ' . REVIEW_STATS_JOIN . ' ...
define('REVIEW_STATS_JOIN',
    'LEFT JOIN (SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
                FROM reviews
                GROUP BY product_id) rv ON rv.product_id = p.id');
