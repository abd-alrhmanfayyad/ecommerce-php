<?php
// index.php
// Home page: hero banner, promo strip, featured products, top categories, latest arrivals.
// Every product query has "deleted_at IS NULL", so soft-deleted products never show here.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Hero box: the newest featured product (the admin controls it with the Feature button)
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.image_url
     FROM products p
     WHERE p.is_featured = 1 AND p.deleted_at IS NULL
     ORDER BY p.id DESC
     LIMIT 1'
);
$stmt->execute();
$hero = $stmt->fetch();   // one row, or false when there is no featured product

// Promo strip: the newest coupon that is active and not expired yet
$stmt = $pdo->prepare(
    'SELECT code, discount_type, discount_value, min_order
     FROM coupons
     WHERE is_active = 1 AND expires_at > NOW()
     ORDER BY id DESC
     LIMIT 1'
);
$stmt->execute();
$coupon = $stmt->fetch();

// Build the promo text, e.g. "Use code SAVE10 to get 10% off orders over 50 JD."
$promo_text = '';
if ($coupon) {
    $amount = (float) $coupon['discount_value'];   // (float) turns '10.00' into 10
    $off = $coupon['discount_type'] === 'percent' ? $amount . '%' : $amount . ' ' . CURRENCY;
    $promo_text = 'Use code ' . $coupon['code'] . ' to get ' . $off . ' off';
    if ($coupon['min_order'] > 0) {
        $promo_text .= ' orders over ' . (float) $coupon['min_order'] . ' ' . CURRENCY;
    }
    $promo_text .= '.';
}

// Featured products: newest 4 with is_featured = 1
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name,
            rv.avg_rating, COALESCE(rv.review_count, 0) AS review_count
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     ' . REVIEW_STATS_JOIN . '
     WHERE p.is_featured = 1 AND p.deleted_at IS NULL
     ORDER BY p.id DESC
     LIMIT 4'
);
$stmt->execute();
$featured = $stmt->fetchAll();

// Top categories: the 4 with the most products.
// INNER JOIN drops categories with no (not deleted) products, so empty ones are hidden.
$stmt = $pdo->prepare(
    'SELECT c.name, c.slug, c.image_url, COUNT(p.id) AS product_count
     FROM categories c
     INNER JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL
     GROUP BY c.id
     ORDER BY product_count DESC, c.name
     LIMIT 4'
);
$stmt->execute();
$top_categories = $stmt->fetchAll();

// Latest arrivals: the 4 newest products.
// id DESC, not created_at: the seed products share the same created_at, id never ties.
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name,
            rv.avg_rating, COALESCE(rv.review_count, 0) AS review_count
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     ' . REVIEW_STATS_JOIN . '
     WHERE p.deleted_at IS NULL
     ORDER BY p.id DESC
     LIMIT 4'
);
$stmt->execute();
$latest = $stmt->fetchAll();

$page_title = 'Home';
require __DIR__ . '/includes/header.php';
?>

<!-- Hero banner (like Figure 1): small orange label, big title, orange button; featured product on the right -->
<div class="bg-dark text-white rounded-4 p-4 p-md-5 mb-4">
    <div class="row align-items-center g-4">
        <div class="col-md-7">
            <div class="label-accent mb-2">Tech and accessories</div>
            <h1 class="display-5 fw-bold">Welcome to <?= e(SITE_NAME) ?></h1>
            <p class="lead text-white-50 mb-4">Keyboards, headphones and desk gear, delivered to your door.</p>
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary btn-lg">Shop collection</a>
        </div>
        <?php if ($hero): ?>
            <div class="col-md-5">
                <a href="<?= BASE_URL ?>product.php?slug=<?= e($hero['slug']) ?>"
                   class="hero-product d-flex align-items-center gap-3 rounded-4 p-3 text-white text-decoration-none">
                    <?php if ($hero['image_url']): ?>
                        <img src="<?= e(UPLOAD_URL . $hero['image_url']) ?>" alt="<?= e($hero['name']) ?>"
                             width="140" height="140" class="rounded-3 bg-white" style="object-fit: cover;">
                    <?php endif; ?>
                    <div>
                        <div class="label-accent mb-1">Featured</div>
                        <div class="h5 mb-1"><?= e($hero['name']) ?></div>
                        <?php if ($hero['discount_price'] !== null): ?>
                            <del class="text-white-50"><?= e($hero['price']) ?></del>
                            <?= e($hero['discount_price']) ?> <?= CURRENCY ?>
                        <?php else: ?>
                            <?= e($hero['price']) ?> <?= CURRENCY ?>
                        <?php endif; ?>
                    </div>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Promo strip (only when there is a valid coupon) -->
<?php if ($promo_text): ?>
    <div class="alert alert-warning text-center mb-4"><?= e($promo_text) ?></div>
<?php endif; ?>

<!-- Featured products, with category chips on the right (like Figure 1).
     Each chip opens the shop filtered by that category. -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h4 mb-0">Featured products</h2>
    <?php if ($top_categories): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-sm btn-outline-dark rounded-pill">All</a>
            <?php foreach ($top_categories as $category): ?>
                <a href="<?= BASE_URL ?>shop.php?category=<?= e($category['slug']) ?>"
                   class="btn btn-sm btn-outline-dark rounded-pill"><?= e($category['name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php if ($featured): ?>
    <div class="row g-3 mb-5">
        <?php foreach ($featured as $product): ?>
            <?php require __DIR__ . '/includes/product_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p class="text-muted mb-5">No featured products yet.</p>
<?php endif; ?>

<!-- Top categories -->
<?php if ($top_categories): ?>
    <h2 class="h4 mb-3">Top categories</h2>
    <div class="row g-3 mb-5">
        <?php foreach ($top_categories as $category): ?>
            <div class="col-6 col-md-3">
                <a href="<?= BASE_URL ?>shop.php?category=<?= e($category['slug']) ?>"
                   class="card h-100 store-card text-center text-decoration-none text-dark">
                    <?php if ($category['image_url']): ?>
                        <img src="<?= e(UPLOAD_URL . $category['image_url']) ?>" class="card-img-top" alt="<?= e($category['name']) ?>"
                             style="height: 120px; object-fit: cover;">
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="fw-semibold"><?= e($category['name']) ?></div>
                        <div class="small text-muted">
                            <?= e($category['product_count']) ?> <?= $category['product_count'] == 1 ? 'product' : 'products' ?>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Latest arrivals -->
<h2 class="h4 mb-3">Latest arrivals</h2>
<?php if ($latest): ?>
    <div class="row g-3">
        <?php foreach ($latest as $product): ?>
            <?php require __DIR__ . '/includes/product_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p class="text-muted">No products yet.</p>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>