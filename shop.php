<?php
// shop.php
// The catalog: keyword search, category filter, min/max price, sorting and pages.
// The filters come from the URL ($_GET), e.g. shop.php?q=mouse&category=accessories&page=2
// GET only reads data, so this page needs no CSRF token.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Read the filters (empty = not used)
$q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
if (($_GET['suggest'] ?? '') === '1') {
    if (mb_strlen($q) < 2) {
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT name, slug, price, discount_price, image_url FROM products
         WHERE deleted_at IS NULL AND name LIKE ? ORDER BY stock_qty > 0 DESC, name LIMIT 5'
    );
    $stmt->execute(['%' . $q . '%']);
    $matches = $stmt->fetchAll();
    foreach ($matches as $match): ?>
        <a href="<?= BASE_URL ?>product.php?slug=<?= e($match['slug']) ?>">
            <?php if ($match['image_url']): ?>
                <img src="<?= e(UPLOAD_URL . $match['image_url']) ?>" width="44" height="44" alt="">
            <?php endif; ?>
            <span><?= e($match['name']) ?></span>
            <strong><?= e(sale_price($match) ?? $match['price']) ?> <?= CURRENCY ?></strong>
        </a>
    <?php endforeach; ?>
    <?php if (!$matches): ?>
        <div class="p-2">No products found.</div>
    <?php else: ?>
        <a class="text-accent" href="<?= BASE_URL ?>shop.php?q=<?= urlencode($q) ?>">View all results &rarr;</a>
    <?php endif;
    exit;
}

$category = mb_substr(trim($_GET['category'] ?? ''), 0, 120);
$page = whole_number($_GET['page'] ?? '1') ?: 1;
$min = trim($_GET['min'] ?? '');
$max = trim($_GET['max'] ?? '');
$price_error = '';
if (($min !== '' && !valid_money($min, true)) || ($max !== '' && !valid_money($max, true))) {
    $price_error = 'Use prices from 0 to 1,000,000 with up to two decimal places.';
    $min = $max = '';
} elseif ($min !== '' && $max !== '' && $min > $max) {
    $price_error = 'Min price cannot be higher than max price.';
}

$priceSql = 'CASE WHEN p.discount_price > 0 AND p.discount_price < p.price THEN p.discount_price ELSE p.price END';
// Sorting menu: the URL only CHOOSES a key, the SQL text comes from this list.
// (A "?" can't be used for ORDER BY, and URL text must never go into the SQL.)
$sorts = [
    'newest'     => 'p.id DESC',
    'price_asc'  => $priceSql . ' ASC, p.id DESC',
    'price_desc' => $priceSql . ' DESC, p.id DESC',
    'rating'     => 'COALESCE(rv.avg_rating, 0) DESC, review_count DESC, p.id DESC',   // no reviews = 0, at the end
];
$sort = $_GET['sort'] ?? 'newest';
if (!isset($sorts[$sort])) {
    $sort = 'newest';   // not on the menu: use the default
}

// Build the WHERE: the first rule is always there, then one rule per filter that was used
$where  = ['p.deleted_at IS NULL'];
$params = [];

if ($q !== '') {
    $where[]  = 'p.name LIKE ?';
    $params[] = '%' . $q . '%';   // % = any letters, so "mouse" is found anywhere in the name
}
if ($category !== '') {
    $where[]  = 'c.slug = ?';
    $params[] = $category;
}
// Prices use what the customer pays: the discount price if there is one, else the price
if ($min !== '') {
    $where[]  = $priceSql . ' >= ?';
    $params[] = $min;
}
if ($max !== '') {
    $where[]  = $priceSql . ' <= ?';
    $params[] = $max;
}

$sql_where = implode(' AND ', $where);   // glue the rules: "rule1 AND rule2 AND ..."

// Query 1: how many products match (for the page links)
$stmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE ' . $sql_where
);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
// Pages: round UP, so the last few products still get a page (17 products = 3 pages)
$total_pages = max(1, (int) ceil($total / PRODUCTS_PER_PAGE));
if ($page > $total_pages) {
    $page = $total_pages;   // page=99 shows the last page
}
$offset = ($page - 1) * PRODUCTS_PER_PAGE;   // page 1 skips 0, page 2 skips 8, page 3 skips 16

// Query 2: only the products of this page
// (LIMIT ? and OFFSET ? work because EMULATE_PREPARES is false in database.php)
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.stock_qty, p.image_url, c.name AS category_name,
            rv.avg_rating, COALESCE(rv.review_count, 0) AS review_count
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     ' . REVIEW_STATS_JOIN . '
     WHERE ' . $sql_where . '
     ORDER BY ' . $sorts[$sort] . '
     LIMIT ? OFFSET ?'
);
$stmt->execute(array_merge($params, [PRODUCTS_PER_PAGE, $offset]));
$products = $stmt->fetchAll();

// The filters that are in use, to keep them in the page links (empty ones are dropped)
$filters = [
    'q'        => $q,
    'category' => $category,
    'min'      => $min,
    'max'      => $max,
    'sort'     => $sort === 'newest' ? '' : $sort,
];
foreach ($filters as $name => $value) {
    if ($value === '') {
        unset($filters[$name]); // Keep a price of "0".
    }
}

// Live requests use the same results without the rest of the page.
if (($_GET['partial'] ?? '') === '1') {
    require __DIR__ . '/includes/shop_results.php';
    exit;
}

// Show catalog counts beside the radios, excluding archived products.
$categories = $pdo->query(
    'SELECT c.name, c.slug, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL
     GROUP BY c.id, c.name, c.slug ORDER BY c.name'
)->fetchAll();

$page_title = 'Shop';
// Allow up to six digits or exactly one million, with up to two decimal places.
$price_pattern = '([0-9]{1,6}([.][0-9]{1,2})?|1000000([.]0{1,2})?)';
require __DIR__ . '/includes/header.php';
?>
<nav aria-label="Breadcrumb">
    <ol class="breadcrumb small mb-2">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>index.php">Home</a></li>
        <li class="breadcrumb-item active" aria-current="page">Shop</li>
    </ol>
</nav>
<h1 class="h3 mb-3">Shop</h1>

<div class="shop-layout">
    <aside class="card shop-sidebar" aria-label="Product filters">
        <form id="shop-filters" method="GET" action="<?= BASE_URL ?>shop.php">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="h6 mb-0 d-flex align-items-center gap-2">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M2 5h20M5 12h14M8 19h8M7 2v6m9 1v6m-5 1v6"/>
                    </svg>
                    <span class="d-none d-lg-inline">Filters</span>
                    <button type="button" class="shop-toggle d-lg-none" data-bs-toggle="collapse"
                            data-bs-target="#shop-options" aria-expanded="false" aria-controls="shop-options">Filters</button>
                </h2>
                <a href="<?= BASE_URL ?>shop.php" class="small fw-semibold" id="clear-filters">Clear all</a>
            </div>
            <div id="shop-options" class="collapse d-lg-block">
                <fieldset>
                    <legend>Category</legend>
                    <label class="category-option">
                        <input class="form-check-input" type="radio" name="category" value="" <?= $category === '' ? 'checked' : '' ?>>
                        All categories
                        <small>(<?= array_sum(array_column($categories, 'product_count')) ?>)</small>
                    </label>
                    <?php foreach ($categories as $cat): ?>
                        <label class="category-option">
                            <input class="form-check-input" type="radio" name="category" value="<?= e($cat['slug']) ?>"
                                   <?= $cat['slug'] === $category ? 'checked' : '' ?>>
                            <?= e($cat['name']) ?>
                            <small>(<?= $cat['product_count'] ?>)</small>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset>
                    <legend>Price range (<?= e(CURRENCY) ?>)</legend>
                    <div class="d-flex align-items-center gap-2">
                        <input type="text" id="min" name="min" class="form-control" inputmode="decimal" maxlength="10"
                               aria-label="Min price (<?= e(CURRENCY) ?>)" placeholder="Min" value="<?= e($min) ?>"
                               pattern="<?= e($price_pattern) ?>" title="0 to 1000000, up to two decimals">
                        <span aria-hidden="true">&ndash;</span>
                        <input type="text" id="max" name="max" class="form-control" inputmode="decimal" maxlength="10"
                               aria-label="Max price (<?= e(CURRENCY) ?>)" placeholder="Max" value="<?= e($max) ?>"
                               pattern="<?= e($price_pattern) ?>" title="0 to 1000000, up to two decimals">
                    </div>
                </fieldset>
            </div>
            <noscript>
                <style>#shop-options { display: block; }</style>
                <button class="btn btn-dark mt-3 w-100" type="submit">Apply filters</button>
            </noscript>
        </form>
    </aside>

    <div class="shop-catalog">
        <div id="shop-error" role="alert" class="text-danger"></div>
        <div id="shop-results">
            <?php require __DIR__ . '/includes/shop_results.php'; ?>
        </div>
    </div>
</div>

<!-- ?v=<file time>: when the file changes, the address changes, so browsers can't keep using an old cached copy -->
<script src="<?= BASE_URL ?>assets/js/shop-live.js?v=<?= filemtime(__DIR__ . '/assets/js/shop-live.js') ?>" defer></script>

<?php require __DIR__ . '/includes/footer.php'; ?>
