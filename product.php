<?php
// product.php
// One product, found by its slug: product.php?slug=usb-mouse
// Shows the gallery, price, stock, description, reviews and related products.
// A customer who RECEIVED the product (a delivered order) can write, change or delete his review.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Reviews: save (add or change) or delete MY review. The forms at the bottom send POST here.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security first
    verify_csrf();

    // Only logged-in customers write reviews
    if (!isset($_SESSION['user_id'])) {
        set_flash('danger', 'Please log in first.');
        redirect('auth/login.php');
    }

    // Never trust the form: the product must be real and not deleted
    $stmt = $pdo->prepare('SELECT id, slug FROM products WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([(int) ($_POST['product_id'] ?? 0)]);
    $reviewed = $stmt->fetch();
    if (!$reviewed) {
        set_flash('danger', 'Product not found.');
        redirect('shop.php');
    }
    // Back to the same product, at the reviews part (the slug comes from the database, not the form)
    $back = 'product.php?slug=' . $reviewed['slug'] . '#reviews';

    $action = $_POST['action'] ?? '';

    if ($action === 'delete_review') {
        // user_id comes from the session, so a customer can only delete HIS OWN review
        $stmt = $pdo->prepare('DELETE FROM reviews WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$_SESSION['user_id'], $reviewed['id']]);
        set_flash('success', 'Your review was deleted.');
        redirect($back);
    }

    if ($action === 'save_review') {
        // Verified buyers only: he must have RECEIVED this product
        if (!has_received_product($pdo, $_SESSION['user_id'], $reviewed['id'])) {
            set_flash('danger', 'Only customers who received this product can review it.');
            redirect($back);
        }

        // Validation: 1 to 5 stars, and an optional comment (max 1000 letters)
        $rating  = filter_var($_POST['rating'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating === false) {
            set_flash('danger', 'Please choose 1 to 5 stars.');
            redirect($back);
        }
        if (mb_strlen($comment) > 1000) {
            set_flash('danger', 'Your comment is too long (max 1000 letters).');
            redirect($back);
        }

        // One review per customer per product (UNIQUE in the database):
        // the first time it is added (INSERT), after that the same row is changed (UPDATE)
        $stmt = $pdo->prepare(
            'INSERT INTO reviews (product_id, user_id, rating, comment)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = ?, comment = ?'
        );
        $comment = $comment === '' ? null : $comment;   // empty comment = NULL
        $stmt->execute([$reviewed['id'], $_SESSION['user_id'], $rating, $comment, $rating, $comment]);

        // rowCount(): 1 = a new row was added, 2 = the old row was changed, 0 = nothing changed
        set_flash('success', $stmt->rowCount() === 1 ? 'Thanks! Your review was added.' : 'Your review was updated.');
        redirect($back);
    }

    redirect($back);   // unknown action: just go back
}

// Find the product (deleted products count as "not found")
$slug = trim($_GET['slug'] ?? '');
$stmt = $pdo->prepare(
    'SELECT p.id, p.category_id, p.name, p.sku, p.description, p.price, p.discount_price, p.stock_qty, p.image_url,
            c.name AS category_name, c.slug AS category_slug
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE p.slug = ? AND p.deleted_at IS NULL'
);
$stmt->execute([$slug]);
$product = $stmt->fetch();

// Start values. The page below uses these only when the product is found, but giving them
// a value here means they exist on every path (and the editor stops "possible undefined" warnings).
$images       = [];
$related      = [];
$percent_off  = 0;
$review_stats = ['review_count' => 0, 'avg_rating' => null];
$reviews      = [];
$can_review   = false;
$my_review    = false;   // false = no review yet

if (!$product) {
    // 404 = "this page doesn't exist", so browsers and Google don't treat it as a real page
    http_response_code(404);
    $page_title = 'Product not found';
} else {
    $page_title = $product['name'];

    // Percent off for the red badge, e.g. 149 -> 129 = 13
    if ($product['discount_price'] !== null) {
        $percent_off = (int) round(($product['price'] - $product['discount_price']) / $product['price'] * 100);
    }

    // Gallery: the main image first (the album cover), then the extra photos (the inner pages)
    if ($product['image_url']) {
        $images[] = $product['image_url'];
    }
    $stmt = $pdo->prepare('SELECT image_url FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
    $stmt->execute([$product['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $images[] = $row['image_url'];
    }

    // Reviews: the average and the count (AVG is NULL when there are no reviews)
    $stmt = $pdo->prepare('SELECT COUNT(*) AS review_count, AVG(rating) AS avg_rating FROM reviews WHERE product_id = ?');
    $stmt->execute([$product['id']]);
    $review_stats = $stmt->fetch();

    // Reviews: the list, newest first, with the customer's name
    $stmt = $pdo->prepare(
        'SELECT r.rating, r.comment, r.created_at, u.full_name
         FROM reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.product_id = ?
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $stmt->execute([$product['id']]);
    $reviews = $stmt->fetchAll();

    // Can I review it? Do I have a review already? (only when logged in)
    if (isset($_SESSION['user_id'])) {
        $can_review = has_received_product($pdo, $_SESSION['user_id'], $product['id']);
        $stmt = $pdo->prepare('SELECT rating, comment FROM reviews WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$_SESSION['user_id'], $product['id']]);
        $my_review = $stmt->fetch();
    }

    // Related products: same category, but not this product.
    // (The HTML loop reuses the name $product, because the card reads $product.
    // That's fine: the main product is already shown by then.)
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name,
                rv.avg_rating, COALESCE(rv.review_count, 0) AS review_count
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id
         ' . REVIEW_STATS_JOIN . '
         WHERE p.category_id = ? AND p.id != ? AND p.deleted_at IS NULL
         ORDER BY p.id DESC
         LIMIT 4'
    );
    $stmt->execute([$product['category_id'], $product['id']]);
    $related = $stmt->fetchAll();
}

// Words under the stars of the review form
$rating_words = [5 => 'Excellent', 4 => 'Good', 3 => 'OK', 2 => 'Bad', 1 => 'Very bad'];

require __DIR__ . '/includes/header.php';
?>

<?php if (!$product): ?>
    <!-- Not found -->
    <div class="text-center py-5">
        <h1 class="h3">Product not found</h1>
        <p class="text-muted">This product doesn't exist or was removed.</p>
        <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary">Back to the shop</a>
    </div>
<?php else: ?>
    <!-- Breadcrumb: Home / Shop / Category / Product -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= BASE_URL ?>index.php">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= BASE_URL ?>shop.php">Shop</a></li>
            <li class="breadcrumb-item">
                <a href="<?= BASE_URL ?>shop.php?category=<?= e($product['category_slug']) ?>"><?= e($product['category_name']) ?></a>
            </li>
            <li class="breadcrumb-item active" aria-current="page"><?= e($product['name']) ?></li>
        </ol>
    </nav>

    <div class="row g-4 mb-5">
        <!-- Gallery (Bootstrap carousel: arrows only when there is more than one photo) -->
        <div class="col-md-6">
            <?php if ($images): ?>
                <div id="gallery" class="carousel slide border rounded bg-white" data-bs-theme="dark">
                    <?php if (count($images) > 1): ?>
                        <div class="carousel-indicators">
                            <?php foreach ($images as $i => $image): ?>
                                <button type="button" data-bs-target="#gallery" data-bs-slide-to="<?= $i ?>"
                                    class="<?= $i === 0 ? 'active' : '' ?>" aria-label="Photo <?= $i + 1 ?>"></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="carousel-inner">
                        <?php foreach ($images as $i => $image): ?>
                            <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                                <img src="<?= e(UPLOAD_URL . $image) ?>" class="d-block w-100" alt="<?= e($product['name']) ?>"
                                     style="height: 400px; object-fit: contain;">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($images) > 1): ?>
                        <button class="carousel-control-prev" type="button" data-bs-target="#gallery" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Previous</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#gallery" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Next</span>
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="border rounded bg-light text-muted d-flex align-items-center justify-content-center" style="height: 400px;">No image</div>
            <?php endif; ?>
        </div>

        <!-- Details -->
        <div class="col-md-6">
            <h1 class="h3"><?= e($product['name']) ?></h1>
            <p class="text-muted small mb-1">SKU: <?= e($product['sku']) ?></p>

            <!-- Average stars under the name (a link down to the reviews) -->
            <p class="mb-3">
                <a href="#reviews" class="text-decoration-none">
                    <?php if ($review_stats['review_count'] > 0): ?>
                        <span class="text-warning"><?= stars($review_stats['avg_rating']) ?></span>
                        <span class="small text-muted"><?= number_format($review_stats['avg_rating'], 1) ?> (<?= (int) $review_stats['review_count'] ?>)</span>
                    <?php else: ?>
                        <span class="small text-muted">No reviews yet</span>
                    <?php endif; ?>
                </a>
            </p>

            <p class="fs-4 mb-2">
                <?php if ($product['discount_price'] !== null): ?>
                    <del class="text-muted fs-6"><?= e($product['price']) ?></del>
                    <strong><?= e($product['discount_price']) ?> <?= CURRENCY ?></strong>
                    <span class="badge text-bg-danger fs-6 align-middle">-<?= $percent_off ?>%</span>
                <?php else: ?>
                    <strong><?= e($product['price']) ?> <?= CURRENCY ?></strong>
                <?php endif; ?>
            </p>

            <p class="mb-4">
                <?php if ($product['stock_qty'] == 0): ?>
                    <span class="text-danger">Out of stock</span>
                <?php elseif ($product['stock_qty'] <= LOW_STOCK_LIMIT): ?>
                    <span class="text-warning-emphasis">Low stock: only <?= e($product['stock_qty']) ?> left</span>
                <?php else: ?>
                    <span class="text-success">In stock</span>
                <?php endif; ?>
            </p>

            <!-- Add to cart (sent to cart.php). The amount can't be more than the stock -->
            <?php if ($product['stock_qty'] > 0): ?>
                <form method="POST" action="<?= BASE_URL ?>cart.php" class="d-flex gap-2 mb-4" style="max-width: 300px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                    <input type="number" name="quantity" value="1" min="1" max="<?= $product['stock_qty'] ?>"
                        class="form-control" style="width: 80px;" aria-label="Quantity" required>
                    <button type="submit" class="btn btn-primary flex-grow-1">Add to cart</button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn-secondary mb-4" disabled>Out of stock</button>
            <?php endif; ?>

            <h2 class="h6">Description</h2>
            <?php if ($product['description']): ?>
                <!-- e() first, THEN turn new lines into <br> tags (so the <br> tags are not escaped) -->
                <p><?= nl2br(e($product['description'])) ?></p>
            <?php else: ?>
                <p class="text-muted">No description yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reviews: the list on the left, my review form on the right -->
    <section id="reviews" class="mb-5">
        <h2 class="h4 mb-3">Reviews</h2>
        <div class="row g-4">
            <div class="col-lg-7">
                <?php if ($reviews): ?>
                    <p class="mb-3">
                        <span class="text-warning fs-5"><?= stars($review_stats['avg_rating']) ?></span>
                        <strong><?= number_format($review_stats['avg_rating'], 1) ?></strong> out of 5
                        <span class="text-muted">(<?= count($reviews) ?> <?= count($reviews) === 1 ? 'review' : 'reviews' ?>)</span>
                    </p>
                    <?php foreach ($reviews as $review): ?>
                        <div class="border-bottom pb-3 mb-3">
                            <div>
                                <span class="text-warning"><?= stars($review['rating']) ?></span>
                                <strong class="ms-1"><?= e($review['full_name']) ?></strong>
                                <span class="text-muted small ms-1"><?= e(date('d M Y', strtotime($review['created_at']))) ?></span>
                            </div>
                            <?php if ($review['comment'] !== null): ?>
                                <p class="mb-0 mt-1"><?= nl2br(e($review['comment'])) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted">No reviews yet.</p>
                <?php endif; ?>
            </div>

            <div class="col-lg-5">
                <?php if (!isset($_SESSION['user_id'])): ?>
                    <p class="text-muted"><a href="<?= BASE_URL ?>auth/login.php">Log in</a> to write a review.</p>
                <?php elseif (!$can_review): ?>
                    <p class="text-muted">Only customers who received this product can review it.</p>
                <?php else: ?>
                    <div class="card">
                        <div class="card-body">
                            <h3 class="h6 mb-3"><?= $my_review ? 'Your review' : 'Write a review' ?></h3>
                            <form method="POST" action="<?= BASE_URL ?>product.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="save_review">
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">

                                <!-- 5 stars first, down to 1. My old stars are already chosen -->
                                <div class="mb-3">
                                    <?php foreach ($rating_words as $stars_count => $word): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="rating" id="rating<?= $stars_count ?>"
                                                value="<?= $stars_count ?>" required
                                                <?= $my_review && (int) $my_review['rating'] === $stars_count ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="rating<?= $stars_count ?>">
                                                <span class="text-warning"><?= stars($stars_count) ?></span>
                                                <span class="small text-muted"><?= $word ?></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="mb-3">
                                    <label for="comment" class="form-label">Comment <span class="text-muted">(optional)</span></label>
                                    <textarea id="comment" name="comment" class="form-control" rows="3" maxlength="1000"
                                        placeholder="What did you like or not like?"><?= e($my_review['comment'] ?? '') ?></textarea>
                                </div>

                                <button type="submit" class="btn btn-primary"><?= $my_review ? 'Update review' : 'Save review' ?></button>
                            </form>

                            <?php if ($my_review): ?>
                                <!-- A second, separate form: delete my review -->
                                <form method="POST" action="<?= BASE_URL ?>product.php" class="mt-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_review">
                                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                    <button type="submit" class="btn btn-link text-danger p-0"
                                        onclick="return confirm('Delete your review?');">Delete my review</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Related products (only when there are some) -->
    <?php if ($related): ?>
        <h2 class="h4 mb-3">Related products</h2>
        <div class="row g-3">
            <?php foreach ($related as $product): ?>
                <?php require __DIR__ . '/includes/product_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>