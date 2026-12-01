<?php
// shop.php
// The catalog: keyword search, category filter, min/max price, sorting and pages.
// The filters come from the URL ($_GET), e.g. shop.php?q=mouse&category=accessories&page=2
// GET only reads data, so this page needs no CSRF token.

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Read the filters (empty = not used)
$q        = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
$min      = filter_var($_GET['min'] ?? '', FILTER_VALIDATE_FLOAT);   // false when empty or not a number
$max      = filter_var($_GET['max'] ?? '', FILTER_VALIDATE_FLOAT);
$page     = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($page === false) {
    $page = 1;
}

// Prices only make sense from 0 to 999,999.99 (like the boxes allow). Anything else is ignored, like an empty box,
// because someone can still type it into the URL by hand.
if ($min !== false && ($min < 0 || $min > 999999.99)) {
    $min = false;
}
if ($max !== false && ($max < 0 || $max > 999999.99)) {
    $max = false;
}
// Min above max can never match a product: say why, instead of a silent "0 products found"
$price_error = '';
if ($min !== false && $max !== false && $min > $max) {
    $price_error = 'Min price can\'t be higher than max price.';
}

// Sorting menu: the URL only CHOOSES a key, the SQL text comes from this list.
// (A "?" can't be used for ORDER BY, and URL text must never go into the SQL.)
$sorts = [
    'newest'     => 'p.id DESC',
    'price_asc'  => 'COALESCE(p.discount_price, p.price) ASC',
    'price_desc' => 'COALESCE(p.discount_price, p.price) DESC',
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
if ($min !== false) {
    $where[]  = 'COALESCE(p.discount_price, p.price) >= ?';
    $params[] = $min;
}
if ($max !== false) {
    $where[]  = 'COALESCE(p.discount_price, p.price) <= ?';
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

// Categories for the filter dropdown
$stmt = $pdo->prepare('SELECT name, slug FROM categories ORDER BY name');
$stmt->execute();
$categories = $stmt->fetchAll();

// The filters that are in use, to keep them in the page links (empty ones are dropped)
$filters = array_filter([
    'q'        => $q,
    'category' => $category,
    'min'      => $min === false ? '' : $min,
    'max'      => $max === false ? '' : $max,
    'sort'     => $sort === 'newest' ? '' : $sort,
]);

// Live requests use the same results without the rest of the page.
if (($_GET['partial'] ?? '') === '1') {
    require __DIR__ . '/includes/shop_results.php';
    exit;
}

$page_title = 'Shop';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">Shop</h1>

<!-- Filters (GET form: the choices go into the URL) -->
<form id="shop-filters" method="GET" action="<?= e(BASE_URL) ?>shop.php" class="card card-body mb-4">
    <div class="row g-2">
        <div class="col-md-5">
            <label for="q" class="form-label small">Search</label>
            <input type="search" id="q" name="q" class="form-control" maxlength="100"
                value="<?= e($q) ?>" placeholder="Product name">
        </div>
        <div class="col-md-4">
            <label for="category" class="form-label small">Category</label>
            <select id="category" name="category" class="form-select">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat['slug']) ?>" <?= $cat['slug'] === $category ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="sort" class="form-label small">Sort by</label>
            <select id="sort" name="sort" class="form-select">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: low to high</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: high to low</option>
                <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Best rated</option>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label for="min" class="form-label small">Min price (<?= e(CURRENCY) ?>)</label>
            <!-- Text box + maxlength: nobody can type numbers forever. The pattern allows 0 to 999999.99 -->
            <input type="text" id="min" name="min" class="form-control" inputmode="decimal" maxlength="9"
                pattern="[0-9]{1,6}([.][0-9]{1,2})?" title="A price from 0 to 999999.99, like 25 or 25.50"
                value="<?= $min === false ? '' : e($min) ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="max" class="form-label small">Max price (<?= e(CURRENCY) ?>)</label>
            <input type="text" id="max" name="max" class="form-control" inputmode="decimal" maxlength="9"
                pattern="[0-9]{1,6}([.][0-9]{1,2})?" title="A price from 0 to 999999.99, like 25 or 25.50"
                value="<?= $max === false ? '' : e($max) ?>">
        </div>
        <div class="col-md-6 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-dark">Apply</button>
            <!-- Grey text with an x and no underline: a quiet second action next to the dark Apply button -->
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-link text-secondary text-decoration-none"><span aria-hidden="true">&times;</span> Clear filters</a>
        </div>
    </div>
</form>

<div id="shop-results">
    <?php require __DIR__ . '/includes/shop_results.php'; ?>
</div>

<!-- ?v=<file time>: when the file changes, the address changes, so browsers can't keep using an old cached copy -->
<script src="<?= BASE_URL ?>assets/js/shop-live.js?v=<?= filemtime(__DIR__ . '/assets/js/shop-live.js') ?>" defer></script>

<?php require __DIR__ . '/includes/footer.php'; ?>