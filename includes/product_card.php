<?php
// includes/product_card.php
// One product card (like Figure 1). The page sets $product before each require, inside a foreach loop.
// $product needs: id, name, slug, price, discount_price, stock_qty, image_url, category_name
// (and avg_rating + review_count from REVIEW_STATS_JOIN, for the stars)

/** @var array $product */

// Percent off for the red badge, e.g. 149 -> 129 = 13
$percent_off = 0;
if ($product['discount_price'] !== null) {
    $percent_off = (int) round(($product['price'] - $product['discount_price']) / $product['price'] * 100);
}

$product_url = BASE_URL . 'product.php?slug=' . $product['slug'];
?>
<div class="col-6 col-md-3">
    <div class="card h-100 store-card">
        <!-- Image with the category (left) and discount (right) badges on top -->
        <a href="<?= e($product_url) ?>" class="position-relative d-block text-decoration-none">
            <?php if ($product['image_url']): ?>
                <img src="<?= e(UPLOAD_URL . $product['image_url']) ?>" class="card-img-top product-img" alt="<?= e($product['name']) ?>">
            <?php else: ?>
                <div class="card-img-top product-img bg-light text-muted d-flex align-items-center justify-content-center">No image</div>
            <?php endif; ?>
            <span class="badge text-bg-dark position-absolute top-0 start-0 m-2"><?= e($product['category_name']) ?></span>
            <?php if ($percent_off > 0): ?>
                <span class="badge text-bg-danger position-absolute top-0 end-0 m-2">-<?= $percent_off ?>%</span>
            <?php endif; ?>
        </a>

        <div class="card-body d-flex flex-column">
            <h3 class="h6 card-title">
                <a href="<?= e($product_url) ?>" class="text-decoration-none text-dark"><?= e($product['name']) ?></a>
            </h3>

            <!-- Stars (only when the product has reviews) -->
            <?php if (($product['review_count'] ?? 0) > 0): ?>
                <div class="small mb-2">
                    <span class="text-warning"><?= stars($product['avg_rating']) ?></span>
                    <span class="text-muted">(<?= (int) $product['review_count'] ?>)</span>
                </div>
            <?php endif; ?>

            <!-- Price (left, orange) and stock label (right, colored) -->
            <div class="d-flex flex-wrap justify-content-between align-items-center column-gap-2 row-gap-1 mt-auto">
                <span>
                    <?php if ($product['discount_price'] !== null): ?>
                        <del class="text-muted small"><?= e($product['price']) ?></del>
                        <strong class="text-accent"><?= e($product['discount_price']) ?> <?= CURRENCY ?></strong>
                    <?php else: ?>
                        <strong class="text-accent"><?= e($product['price']) ?> <?= CURRENCY ?></strong>
                    <?php endif; ?>
                </span>
                <?php if ($product['stock_qty'] == 0): ?>
                    <span class="badge bg-danger-subtle text-danger-emphasis">Out of stock</span>
                <?php elseif ($product['stock_qty'] <= LOW_STOCK_LIMIT): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis">Low stock</span>
                <?php else: ?>
                    <span class="badge bg-success-subtle text-success-emphasis">In stock</span>
                <?php endif; ?>
            </div>

            <!-- Add to cart: 1 piece, sent to cart.php (no amount box on the card) -->
            <?php if ($product['stock_qty'] > 0): ?>
                <form method="POST" action="<?= BASE_URL ?>cart.php" class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                    <button type="submit" class="btn btn-primary btn-sm w-100">Add to cart</button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn-secondary btn-sm w-100 mt-2" disabled>Out of stock</button>
            <?php endif; ?>
        </div>
    </div>
</div>