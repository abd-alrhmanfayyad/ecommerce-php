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

$page_title = 'Shop';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">Shop</h1>

<!-- Filters (GET form: the choices go into the URL) -->
<form method="GET" action="<?= BASE_URL ?>shop.php" class="card card-body mb-4">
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
            <label for="min" class="form-label small">Min price (<?= CURRENCY ?>)</label>
            <input type="number" id="min" name="min" class="form-control" step="1" min="0"
                value="<?= $min === false ? '' : e($min) ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="max" class="form-label small">Max price (<?= CURRENCY ?>)</label>
            <input type="number" id="max" name="max" class="form-control" step="1" min="0"
                value="<?= $max === false ? '' : e($max) ?>">
        </div>
        <div class="col-md-6 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-dark">Apply</button>
            <a href="<?= BASE_URL ?>shop.php" class="btn btn-link">Clear filters</a>
        </div>
    </div>
</form>

<p class="text-muted"><?= $total ?> <?= $total == 1 ? 'product' : 'products' ?> found</p>

<!-- Results -->
<?php if ($products): ?>
    <div class="row g-3 mb-4">
        <?php foreach ($products as $product): ?>
            <?php require __DIR__ . '/includes/product_card.php'; ?>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p>No products match your filters. <a href="<?= BASE_URL ?>shop.php">Clear filters</a></p>
<?php endif; ?>

<!-- Page links (only when there is more than one page) -->
<?php if ($total_pages > 1): ?>
    <nav aria-label="Pages">
        <ul class="pagination justify-content-center">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= BASE_URL ?>shop.php?<?= e(http_build_query($filters + ['page' => $i])) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>