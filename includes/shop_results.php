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
?>
<?php if ($price_error): ?>
    <div class="alert alert-warning py-2"><?= e($price_error) ?></div>
<?php endif; ?>
<p class="text-muted"><?= e($total) ?> <?= $total == 1 ? 'product' : 'products' ?> found</p>

<!-- Results -->
<?php if ($products): ?>
    <div class="row g-3 mb-4">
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
        <ul class="pagination justify-content-center">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(BASE_URL) ?>shop.php?<?= e(http_build_query($filters + ['page' => $i])) ?>"><?= e($i) ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>