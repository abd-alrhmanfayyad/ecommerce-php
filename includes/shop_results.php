<?php
// includes/shop_results.php
// The results part of the shop: the count line, the product cards and the page links.
// shop.php includes it twice: inside the full page, and alone for live search (?partial=1).
// These variables are made by shop.php. The @var lines only help the editor; PHP ignores them.
/** @var int $total */
/** @var array $products */
/** @var int $total_pages */
/** @var int $page */
/** @var array $filters */
/** @var string $price_error */
/** @var string $sort */
?>
<?php if ($price_error): ?>
    <div class="alert alert-warning py-2"><?= e($price_error) ?></div>
<?php endif; ?>
<div class="card shop-toolbar">
    <span role="status"><?= $total ?> <?= $total === 1 ? 'product' : 'products' ?> found</span>
    <div class="d-flex align-items-center gap-2">
        <label for="sort" class="text-nowrap">Sort by</label>
        <select id="sort" name="sort" form="shop-filters" class="form-select form-select-sm">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
            <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Best rated</option>
        </select>
    </div>
</div>

<?php if ($products): ?>
    <div class="shop-grid">
        <?php foreach ($products as $product): ?>
            <?php require __DIR__ . '/product_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p>No products match your filters. <a href="<?= e(BASE_URL) ?>shop.php">Clear filters</a></p>
<?php endif; ?>

<!-- Page links (only when there is more than one page) -->
<?php if ($total_pages > 1): ?>
    <nav aria-label="Pages">
        <ul class="pagination flex-wrap gap-2 justify-content-center">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link rounded-3" <?= $i === $page ? 'aria-current="page"' : '' ?> href="<?= e(BASE_URL) ?>shop.php?<?= e(http_build_query($filters + ['page' => $i])) ?>"><?= e($i) ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>