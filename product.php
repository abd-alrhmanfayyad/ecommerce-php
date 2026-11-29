<?php
// product.php
// One product, found by its slug: product.php?slug=usb-mouse
// Shows the gallery, price, stock, description and related products.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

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

$images  = [];
$related = [];

if (!$product) {
    // 404 = "this page doesn't exist", so browsers and Google don't treat it as a real page
    http_response_code(404);
    $page_title = 'Product not found';
} else {
    $page_title = $product['name'];

    // Percent off for the red badge, e.g. 149 -> 129 = 13
    $percent_off = 0;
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

    // Related products: same category, but not this product.
    // (The HTML loop reuses the name $product, because the card reads $product.
    // That's fine: the main product is already shown by then.)
    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id
         WHERE p.category_id = ? AND p.id != ? AND p.deleted_at IS NULL
         ORDER BY p.id DESC
         LIMIT 4'
    );
    $stmt->execute([$product['category_id'], $product['id']]);
    $related = $stmt->fetchAll();
}

require __DIR__ . '/includes/header.php';
?>

<?php if (!$product): ?>
    <!-- Not found -->
    <div class="text-center py-5">
        <h1 class="h3">Product not found</h1>
        <p class="text-muted">This product doesn't exist or was removed.</p>
        <a href="<?= BASE_URL ?>shop.php" class="btn btn-dark">Back to the shop</a>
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
            <p class="text-muted small mb-3">SKU: <?= e($product['sku']) ?></p>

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
                    <button type="submit" class="btn btn-dark flex-grow-1">Add to cart</button>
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