<?php
// Used by both the full page and the Fetch response.
/** @var array $summary */
$coupon_code = $summary['coupon_code'];
$coupon_error = $summary['coupon_error'];
?>
<h1 class="h3 mb-3">Shopping cart <small class="text-muted fs-6">(<?= $summary['count'] ?> items)</small></h1>
<?php foreach ($summary['notices'] as $notice): ?>
    <div class="alert alert-warning"><?= e($notice) ?></div>
<?php endforeach; ?>

<?php if (!$summary['items']): ?>
    <div class="card card-body text-center align-items-center p-4">
        <h2 class="h5">Your cart is empty</h2>
        <a href="<?= BASE_URL ?>shop.php" class="btn btn-primary mt-2">Explore the shop &rarr;</a>
    </div>
<?php else: ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card px-3">
                <?php foreach ($summary['items'] as $item): ?>
                    <article class="cart-row">
                        <a class="cart-product" href="<?= BASE_URL ?>product.php?slug=<?= e($item['slug']) ?>">
                            <?php if ($item['image_url']): ?>
                                <img src="<?= e(UPLOAD_URL . $item['image_url']) ?>" alt="">
                            <?php endif; ?>
                            <span><?= e($item['name']) ?>
                                <small class="d-block text-muted fw-normal"><?= e($item['unit_price']) ?> <?= CURRENCY ?> each</small>
                            </span>
                        </a>
                        <form method="POST" class="quantity-control">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                            <button id="decrease-<?= $item['id'] ?>" type="button" hidden data-step="-1" aria-label="Decrease quantity">&minus;</button>
                            <input id="quantity-<?= $item['id'] ?>" type="number" name="quantity" min="0" max="<?= $item['stock_qty'] ?>" required
                                   aria-label="Quantity for <?= e($item['name']) ?>" value="<?= $item['quantity'] ?>">
                            <button id="increase-<?= $item['id'] ?>" type="button" hidden data-step="1" aria-label="Increase quantity">+</button>
                            <noscript><button type="submit">Save</button></noscript>
                        </form>
                        <div class="text-end">
                            <strong><?= number_format($item['line_total'], 2) ?> <?= CURRENCY ?></strong>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                <button class="btn btn-link text-danger p-0 btn-sm">Remove</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-link mt-2">&larr; Continue shopping</a>
        </div>
        <div class="col-lg-4">
            <aside class="card card-body cart-summary">
                <h2 class="h5 mb-3">Order summary</h2>
                <!-- Coupon: the code + Remove when one is applied, otherwise the form -->
                <?php if ($coupon_code !== ''): ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span>Coupon <span class="badge text-bg-success"><?= e($coupon_code) ?></span></span>
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="remove_coupon">
                            <button type="submit" class="btn btn-link btn-sm text-danger p-0">Remove</button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="POST" class="d-flex gap-2 mb-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="apply_coupon">
                        <input id="coupon-code" type="text" name="coupon_code" class="form-control text-uppercase" placeholder="Coupon code"
                            maxlength="20" pattern="<?= e(COUPON_PATTERN) ?>" aria-label="Coupon code" required>
                        <button type="submit" class="btn btn-sm btn-outline-dark">Apply</button>
                    </form>
                    <?php if ($coupon_error !== ''): ?>
                        <p class="small text-danger mb-2" role="alert" id="coupon-error"><?= e($coupon_error) ?></p>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="d-flex justify-content-between border-top pt-3">
                    <span>Subtotal</span><span><?= number_format($summary['subtotal'], 2) ?> <?= CURRENCY ?></span>
                </div>
                <div class="d-flex justify-content-between text-success my-2">
                    <span>Discount</span><span><?= $summary['discount'] > 0 ? '&minus;' : '' ?><?= number_format($summary['discount'], 2) ?> <?= CURRENCY ?></span>
                </div>
                <div class="d-flex justify-content-between fs-5 border-top pt-2">
                    <strong>Total</strong><strong><?= number_format($summary['total'], 2) ?> <?= CURRENCY ?></strong>
                </div>
                <?php if ($summary['subtotal'] > MAX_ORDER): ?>
                    <p class="text-danger mt-2">Reduce the subtotal to 99,999,999.99 JD or less.</p>
                <?php elseif (($_SESSION['user_role'] ?? '') === 'admin'): ?>
                    <p class="mt-2 mb-0">Checkout requires a customer account.</p>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>checkout.php" class="btn btn-primary mt-3" id="checkout-link">Checkout &rarr;</a>
                <?php endif; ?>
            </aside>
        </div>
    </div>
<?php endif; ?>
