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
    if ($file['error'] !== UPLOAD_ERR_OK) {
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

    if (!is_dir(UPLOAD_PATH . $folder)) {
        mkdir(UPLOAD_PATH . $folder, 0755, true);   // create the folder the first time
    }
    move_uploaded_file($file['tmp_name'], UPLOAD_PATH . $folder . '/' . $name);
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
function cart_merge(PDO $pdo, int $user_id): int
{
    if (empty($_SESSION['cart'])) {
        return 0;
    }
    $stmt = $pdo->prepare(
        'INSERT INTO cart_items (user_id, product_id, quantity) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = quantity + ?'
    );
    foreach ($_SESSION['cart'] as $product_id => $qty) {
        $stmt->execute([$user_id, $product_id, $qty, $qty]);
    }
    $moved = array_sum($_SESSION['cart']);
    unset($_SESSION['cart']);   // the guest cart is in the database now
    return $moved;
}

// How many pieces are in the cart, e.g. 2 mice + 1 keyboard = 3 (for "Cart (3)" in the navbar)
function cart_count(PDO $pdo): int
{
    return array_sum(cart_get($pdo));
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

    if (!$coupon || !$coupon['is_active']) {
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