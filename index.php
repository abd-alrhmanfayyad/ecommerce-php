<?php
// index.php
// Home page: hero banner, promo strip, top categories, featured products, latest arrivals.
// Every product query has "deleted_at IS NULL", so soft-deleted products never show here.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Pick the newest eligible featured product from each category first.
$slide_limit = 5;
$stmt = $pdo->prepare(
    'SELECT p.category_id, p.name, p.slug, p.price, p.discount_price, p.image_url, c.name AS category_name
     FROM products p INNER JOIN categories c ON c.id = p.category_id
     WHERE p.is_featured = 1 AND p.stock_qty > 0 AND p.deleted_at IS NULL
       AND p.price > 0 AND p.price <= :max_price
     ORDER BY p.id DESC'
);
$stmt->execute(['max_price' => MAX_PRICE]);

$slides = [];
$used_categories = [];
$extra_slides = [];
foreach ($stmt as $product) {
    $category_id = $product['category_id'];
    if (!isset($used_categories[$category_id])) {
        $slides[] = $product;
        $used_categories[$category_id] = true;
        if (count($slides) === $slide_limit) {
            break;
        }
    } elseif (count($extra_slides) < $slide_limit) {
        $extra_slides[] = $product;
    }
}

// Fill any remaining spots with the newest products we skipped.
foreach ($extra_slides as $product) {
    if (count($slides) === $slide_limit) {
        break;
    }
    $slides[] = $product;
}

// Promo strip: the newest coupon that is active and not expired yet
$stmt = $pdo->prepare(
    'SELECT code, discount_type, discount_value, min_order
     FROM coupons
     WHERE is_active = 1 AND expires_at >= NOW() AND discount_value > 0
     ORDER BY id DESC
     LIMIT 1'
);
$stmt->execute();
$coupon = $stmt->fetch();

// Featured products: newest 4 with is_featured = 1
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name,
            rv.avg_rating, COALESCE(rv.review_count, 0) AS review_count
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     ' . REVIEW_STATS_JOIN . '
     WHERE p.is_featured = 1 AND p.deleted_at IS NULL AND p.stock_qty > 0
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

<h1 class="visually-hidden"><?= e(SITE_NAME) ?> electronics and accessories</h1>
<section id="promotions" class="carousel slide hero" aria-label="Featured offers">
    <div class="carousel-inner">
        <?php foreach ($slides as $i => $slide): ?>
            <?php $sale = sale_price($slide); ?>
            <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                <div class="hero-panel">
                    <div class="hero-art">
                        <?php if ($slide['image_url']): ?>
                            <img src="<?= e(UPLOAD_URL . $slide['image_url']) ?>" alt="">
                        <?php endif; ?>
                    </div>
                    <div class="hero-copy">
                        <div class="label-accent">Featured &nbsp; / &nbsp; <?= e($slide['category_name']) ?></div>
                        <h2><?= e($slide['name']) ?></h2>
                        <div class="hero-price">
                            <strong><?= e($sale ?? $slide['price']) ?> <?= CURRENCY ?></strong>
                            <?php if ($sale): ?>
                                <del><?= e($slide['price']) ?> <?= CURRENCY ?></del>
                                <span>Save <?= number_format($slide['price'] - $sale, 2) ?> <?= CURRENCY ?></span>
                            <?php endif; ?>
                        </div>
                        <a class="btn btn-primary stretched-link" href="<?= BASE_URL ?>product.php?slug=<?= e($slide['slug']) ?>">
                            Shop now <span class="ms-2">&rarr;</span>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$slides): ?>
            <div class="carousel-item active">
                <div class="hero-panel">
                    <div class="hero-art"></div>
                    <div class="hero-copy">
                        <div class="label-accent"><?= e(SITE_NAME) ?></div>
                        <h2>Tech for your everyday setup</h2>
                        <a class="btn btn-primary" href="<?= BASE_URL ?>shop.php">Explore the shop &rarr;</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php if (count($slides) > 1): ?>
        <div class="carousel-indicators">
            <?php foreach ($slides as $i => $slide): ?>
                <button type="button" data-bs-target="#promotions" data-bs-slide-to="<?= $i ?>"
                        class="<?= $i === 0 ? 'active' : '' ?>" aria-label="Slide <?= $i + 1 ?>"></button>
            <?php endforeach; ?>
        </div>
        <div class="hero-controls">
            <button data-bs-target="#promotions" data-bs-slide="prev" aria-label="Previous offer">&larr;</button>
            <button id="rotate" aria-label="Pause offers">&#10074;&#10074;</button>
            <button data-bs-target="#promotions" data-bs-slide="next" aria-label="Next offer">&rarr;</button>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const hero = document.getElementById('promotions');
                const slider = bootstrap.Carousel.getOrCreateInstance(hero, { interval: 6000, pause: false });
                const button = document.getElementById('rotate');
                let playing = !matchMedia('(prefers-reduced-motion: reduce)').matches;
                function rotateOffers() {
                    if (playing) slider.cycle();
                    else slider.pause();
                    button.textContent = playing ? '❚❚' : '▶';
                    button.setAttribute('aria-label', playing ? 'Pause offers' : 'Play offers');
                }
                rotateOffers();
                button.addEventListener('click', function () {
                    playing = !playing;
                    rotateOffers();
                });
            });
        </script>
    <?php endif; ?>
</section>
<?php if ($coupon): ?>
    <div class="promo-strip">
        <strong><?= $coupon['discount_type'] === 'percent' ? (float) $coupon['discount_value'] . '%' : e($coupon['discount_value']) . ' ' . CURRENCY ?> off</strong>
        <?php if ($coupon['min_order'] > 0): ?>
            orders of <?= e($coupon['min_order']) ?> <?= CURRENCY ?> or more
        <?php endif; ?>
        with code <b><?= e($coupon['code']) ?></b>
    </div>
<?php endif; ?>

<?php if ($top_categories): ?>
    <div class="section-heading">
        <h2>Top categories</h2>
        <a href="<?= BASE_URL ?>shop.php">Shop all &rarr;</a>
    </div>
    <div class="row g-2 g-lg-3">
        <?php foreach ($top_categories as $category): ?>
            <div class="col-6 col-md-3">
                <a href="<?= BASE_URL ?>shop.php?category=<?= e($category['slug']) ?>" class="category-tile">
                    <?php if ($category['image_url']): ?>
                        <img src="<?= e(UPLOAD_URL . $category['image_url']) ?>" alt="">
                    <?php endif; ?>
                    <span><?= e($category['name']) ?>
                        <small><?= $category['product_count'] ?> <?= $category['product_count'] == 1 ? 'product' : 'products' ?></small>
                    </span>
                    <span aria-hidden="true">&rsaquo;</span>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($featured): ?>
    <div class="section-heading"><h2>Featured products</h2></div>
    <div class="row g-3">
        <?php foreach ($featured as $product): ?>
            <?php require __DIR__ . '/includes/product_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Latest arrivals -->
<div class="section-heading"><h2>Latest arrivals</h2><a href="<?= BASE_URL ?>shop.php">View all &rarr;</a></div>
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
