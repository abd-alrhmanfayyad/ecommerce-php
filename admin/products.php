<?php
// admin/products.php
// Admin: list, add, edit and soft-delete products, and turn "featured" on/off.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';

$errors = [];
$old = [
    'id' => 0,
    'category_id' => 0,
    'name' => '',
    'sku' => '',
    'description' => '',
    'price' => '',
    'discount_price' => '',
    'stock_qty' => '',
    'is_featured' => 0,
    'image_url' => null,
];

// Add extra photos
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_photos') {
    // Security first
    verify_csrf();

    $product_id = whole_number($_POST['product_id'] ?? '');
    $gallery = $_FILES['gallery'] ?? [];
    $files = [];

    // PHP groups the upload fields by column, but image_error needs one file at a time
    if (is_array($gallery['error'] ?? null)) {
        foreach ($gallery['error'] as $i => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (!is_int($error)) {
                $errors[] = 'The upload failed. Please try again.';
                continue;
            }
            $files[] = [
                'name' => $gallery['name'][$i],
                'type' => $gallery['type'][$i],
                'tmp_name' => $gallery['tmp_name'][$i],
                'error' => $error,
                'size' => $gallery['size'][$i],
            ];
        }
    }

    if (!$files) {
        $errors[] = 'Choose at least one photo.';
    }

    // Check the whole batch before moving any files
    foreach ($files as $file) {
        $image_problem = image_error($file);
        if ($image_problem !== '') {
            $errors[] = $image_problem;
        }
    }

    $back = 'admin/products.php';
    $saved_images = [];
    try {
        $pdo->beginTransaction();

        // Lock the product so two uploads cannot use the same photo count or sort order
        $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
        if (!$product) {
            $pdo->rollBack();
            set_flash('danger', 'Product not found.');
            redirect($back);
        }
        $back .= '?edit=' . $product['id'];

        if (!$errors) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) AS photo_count, COALESCE(MAX(sort_order), 0) AS last_sort_order
                 FROM product_images WHERE product_id = ?'
            );
            $stmt->execute([$product['id']]);
            $gallery_info = $stmt->fetch();
            if ($gallery_info['photo_count'] + count($files) > MAX_GALLERY_PHOTOS) {
                $errors[] = 'A product can have up to ' . MAX_GALLERY_PHOTOS . ' extra photos.';
            }
        }

        if ($errors) {
            $pdo->rollBack();
            set_flash('danger', $errors[0]);
            redirect($back);
        }

        $sort_order = $gallery_info['last_sort_order'] + 1;
        $stmt = $pdo->prepare('INSERT INTO product_images (product_id, image_url, sort_order) VALUES (?, ?, ?)');
        foreach ($files as $file) {
            $image_url = save_image($file, 'products');
            $saved_images[] = $image_url;

            $stmt->execute([$product['id'], $image_url, $sort_order]);
            $sort_order++;
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // A failed batch must leave neither gallery rows nor uploaded files
        foreach ($saved_images as $image_url) {
            delete_image($image_url);
        }
        error_log($error->getMessage());
        set_flash('danger', 'Could not save the photos. Please try again.');
        redirect($back);
    }

    set_flash('success', count($files) . ' photo(s) added.');
    redirect($back);
}

// Delete an extra photo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_photo') {
    // Security first
    verify_csrf();

    $photo_id = whole_number($_POST['photo_id'] ?? '');

    // Use the saved path and product id from the database
    $stmt = $pdo->prepare('SELECT id, product_id, image_url FROM product_images WHERE id = ?');
    $stmt->execute([$photo_id]);
    $photo = $stmt->fetch();
    if (!$photo) {
        set_flash('danger', 'Photo not found.');
        redirect('admin/products.php');
    }

    $stmt = $pdo->prepare('DELETE FROM product_images WHERE id = ?');
    $stmt->execute([$photo['id']]);
    if ($stmt->rowCount() === 0) {
        set_flash('danger', 'Photo not found.');
        redirect('admin/products.php');
    }
    delete_image($photo['image_url']);

    set_flash('success', 'Photo deleted.');
    redirect('admin/products.php?edit=' . $photo['product_id']);
}

// Edit mode
$found = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare(
        'SELECT id, category_id, name, sku, description, price, discount_price, stock_qty, is_featured, image_url
         FROM products WHERE id = ? AND deleted_at IS NULL'
    );
    $stmt->execute([whole_number($_GET['edit'])]);
    $found = $stmt->fetch();
    if (!$found) {
        set_flash('danger', 'Product not found.');
        redirect('admin/products.php');
    }
    $old = $found;
}

// Soft delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    // Security first
    verify_csrf();

    // Soft delete = hide the row, don't DELETE it: old orders still point to this product,
    // and the product can come back with its image (so the image file is NOT deleted)
    $stmt = $pdo->prepare('UPDATE products SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([whole_number($_POST['id'] ?? '')]);

    if ($stmt->rowCount() === 0) {
        set_flash('danger', 'Product not found.');
        redirect('admin/products.php');
    }
    set_flash('success', 'Product deleted.');
    redirect('admin/products.php');
}

// Featured on/off
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_featured') {
    // Security first
    verify_csrf();

    // 1 - is_featured flips it in one query: 1 becomes 0, and 0 becomes 1
    $stmt = $pdo->prepare('UPDATE products SET is_featured = 1 - is_featured WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([whole_number($_POST['id'] ?? '')]);

    if ($stmt->rowCount() === 0) {
        set_flash('danger', 'Product not found.');
        redirect('admin/products.php');
    }
    set_flash('success', 'Featured setting changed.');
    redirect('admin/products.php');
}

// Add or edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security first
    verify_csrf();

    // Read the inputs
    $old['id']             = whole_number($_POST['id'] ?? '', 0);
    if ($old['id'] === false) {
        set_flash('danger', 'Invalid record ID.');
        redirect('admin/products.php');
    }
    $old['category_id']    = whole_number($_POST['category_id'] ?? '');
    $old['name']           = trim($_POST['name'] ?? '');
    $old['sku']            = strtoupper(trim($_POST['sku'] ?? ''));   // capitals: 'st-001' and 'ST-001' are one code
    $old['description']    = trim($_POST['description'] ?? '');
    $old['price']          = trim($_POST['price'] ?? '');
    $old['discount_price'] = trim($_POST['discount_price'] ?? '');
    $old['stock_qty']      = trim($_POST['stock_qty'] ?? '');
    $old['is_featured']    = isset($_POST['is_featured']) ? 1 : 0;   // an unticked checkbox isn't sent at all
    $slug = make_slug($old['name']);

    $old['original_stock'] = $_POST['original_stock'] ?? '';

    // Editing? Load the product first
    $current = null;
    if ($old['id'] > 0) {
        $stmt = $pdo->prepare('SELECT id, image_url, stock_qty FROM products WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$old['id']]);
        $current = $stmt->fetch();
        if (!$current) {
            set_flash('danger', 'Product not found.');
            redirect('admin/products.php');
        }
        if (whole_number($old['original_stock'], 0) !== (int) $current['stock_qty']) {
            set_flash('danger', 'Stock changed while you were editing. Review the current product and try again.');
            redirect('admin/products.php?edit=' . $old['id']);
        }
        $old['image_url'] = $current['image_url'];
    }

    // Validation
    if ($old['name'] === '') {
        $errors[] = 'Name is required.';
    } elseif (mb_strlen($old['name']) > 150) {
        $errors[] = 'Name is too long.';
    } elseif ($slug === '') {
        $errors[] = 'Name must contain English letters or numbers.';
    }
    if ($old['sku'] === '') {
        $errors[] = 'SKU is required.';
    } elseif (mb_strlen($old['sku']) > 50) {
        $errors[] = 'SKU is too long.';
    }

    // Never trust the dropdown: make sure this category really exists
    $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
    $stmt->execute([$old['category_id']]);
    if (!$stmt->fetch()) {
        $errors[] = 'Please choose a category.';
    }

    $price = $old['price'];
    if (!valid_money($price)) {
        $errors[] = 'Price must be 0.01 to 1,000,000 with at most two decimal places.';
    }
    $discount = $old['discount_price'] === '' ? null : $old['discount_price'];
    if ($discount !== null && (!valid_money($discount) || $discount >= $price)) {
        $errors[] = 'Discount price must be positive, below the price and have at most two decimals.';
    }

    $stock = whole_number($old['stock_qty'], 0, MAX_STOCK);
    if ($stock === false) {
        $errors[] = 'Stock must be a whole number (0 or more).';
    }

    if (mb_strlen($old['description']) > 10000) {
        $errors[] = 'Please shorten the description to 10,000 characters.';
    }

    $image = $_FILES['image'] ?? null;
    $has_image = $image && $image['error'] !== UPLOAD_ERR_NO_FILE;
    if ($has_image) {
        $image_problem = image_error($image);
        if ($image_problem !== '') {
            $errors[] = $image_problem;
        }
    }

    // Is the SKU or the slug already used?
    // No deleted_at filter here: the UNIQUE index still sees soft-deleted products
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM products WHERE sku = ? AND id != ?');
        $stmt->execute([$old['sku'], $old['id']]);
        if ($stmt->fetch()) {
            $errors[] = 'This SKU is already used (maybe by a deleted product).';
        }
        $stmt = $pdo->prepare('SELECT id FROM products WHERE slug = ? AND id != ?');
        $stmt->execute([$slug, $old['id']]);
        if ($stmt->fetch()) {
            $errors[] = 'A product with this name already exists (maybe a deleted one).';
        }
    }

    // Save, then flash + redirect
    if (!$errors) {
        $description = $old['description'] === '' ? null : $old['description'];

        $image_url = null;
        try {
            $image_url = $has_image ? save_image($image, 'products') : ($current['image_url'] ?? null);
            if ($current) {
                // Reject a sale or stock change that happened after we loaded the form.
                $stmt = $pdo->prepare(
                    'UPDATE products
                     SET category_id = ?, name = ?, sku = ?, slug = ?, description = ?,
                         price = ?, discount_price = ?, stock_qty = ?, is_featured = ?, image_url = ?
                     WHERE id = ? AND stock_qty = ? AND deleted_at IS NULL'
                );
                $stmt->execute([
                    $old['category_id'],
                    $old['name'],
                    $old['sku'],
                    $slug,
                    $description,
                    $price,
                    $discount,
                    $stock,
                    $old['is_featured'],
                    $image_url,
                    $old['id'],
                    $old['original_stock'],
                ]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Stock changed while saving.');
                }

                set_flash('success', 'Product updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO products
                     (category_id, name, sku, slug, description, price, discount_price, stock_qty, is_featured, image_url)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $old['category_id'],
                    $old['name'],
                    $old['sku'],
                    $slug,
                    $description,
                    $price,
                    $discount,
                    $stock,
                    $old['is_featured'],
                    $image_url,
                ]);
                // Open the new product's edit page so extra photos can be added right away
                set_flash('success', 'Product added. Now you can add more photos.');
                redirect('admin/products.php?edit=' . (int) $pdo->lastInsertId());
            }
        } catch (RuntimeException $error) {
            if ($has_image && $image_url) {
                delete_image($image_url);
            }
            set_flash('danger', 'Could not save the changes. Reload the record and check the image or stock.');
            redirect('admin/products.php');
        }
        if ($current && $has_image) {
            delete_image($current['image_url']);
        }
        redirect('admin/products.php');
    }
}

// Load extra photos only for the product opened for editing
$photos = [];
if ($found) {
    $stmt = $pdo->prepare('SELECT id, image_url FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
    $stmt->execute([$found['id']]);
    $photos = $stmt->fetchAll();
}

// Categories for the dropdown
$stmt = $pdo->prepare('SELECT id, name FROM categories ORDER BY name');
$stmt->execute();
$categories = $stmt->fetchAll();

// List (INNER JOIN: every product has a category, because category_id is NOT NULL)
$stmt = $pdo->prepare(
    'SELECT p.id, p.name, p.sku, p.price, p.discount_price, p.stock_qty, p.image_url, p.is_featured,
            c.name AS category_name
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE p.deleted_at IS NULL
     ORDER BY p.id DESC'
);
$stmt->execute();
$products = $stmt->fetchAll();

$page_title = 'Products';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
$open_modal = $old['id'] || $errors;
?>
<div class="d-flex align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h3 mb-0">Products</h1>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#formModal">+ Add product</button>
</div>

<div class="table-responsive">
    <table class="table admin-list align-middle">
        <thead>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th>Price</th>
                <th>Stock</th>
                <th>Featured</th>
                <th class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($products as $product): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($product['image_url']): ?>
                                <img class="admin-thumb" src="<?= e(UPLOAD_URL . $product['image_url']) ?>" alt="">
                            <?php else: ?>
                                <span class="admin-thumb"><?= e(mb_substr($product['name'], 0, 1)) ?></span>
                            <?php endif; ?>
                            <div>
                                <strong><?= e($product['name']) ?></strong>
                                <small class="d-block text-muted"><?= e($product['sku']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td data-label="Category"><?= e($product['category_name']) ?></td>
                    <td data-label="Price" class="text-nowrap fw-semibold">
                        <?php if ($product['discount_price'] !== null): ?>
                            <span class="text-accent"><?= e($product['discount_price']) ?> <?= CURRENCY ?></span>
                            <del class="d-block small text-muted fw-normal"><?= e($product['price']) ?> <?= CURRENCY ?></del>
                        <?php else: ?>
                            <?= e($product['price']) ?> <?= CURRENCY ?>
                        <?php endif; ?>
                    </td>
                    <td data-label="Stock">
                        <?php if ($product['stock_qty'] == 0): ?>
                            <span class="badge bg-danger-subtle text-danger-emphasis">Out of stock</span>
                        <?php elseif ($product['stock_qty'] <= LOW_STOCK_LIMIT): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis"><?= e($product['stock_qty']) ?> left</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success-emphasis"><?= e($product['stock_qty']) ?> in stock</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Featured">
                        <?php if ($product['is_featured']): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis">★ Yes</span>
                        <?php else: ?>
                            <span class="text-muted">No</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <!-- Row buttons: Edit, Feature, Delete -->
                        <a href="<?= BASE_URL ?>admin/products.php?edit=<?= e($product['id']) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="POST" action="<?= BASE_URL ?>admin/products.php" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_featured">
                            <input type="hidden" name="id" value="<?= e($product['id']) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $product['is_featured'] ? 'Unfeature' : 'Feature' ?></button>
                        </form>
                        <form method="POST" action="<?= BASE_URL ?>admin/products.php" class="d-inline"
                            onsubmit="return confirm('Delete this product?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= e($product['id']) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="modal" id="formModal" tabindex="-1" aria-labelledby="formTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="formTitle"><?= $old['id'] ? 'Edit product' : 'Add product' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Post to this URL so ?edit keeps the gallery open after a validation error. -->
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="original_stock" value="<?= e($old['original_stock'] ?? $old['stock_qty']) ?>">
                    <input type="hidden" name="id" value="<?= e($old['id']) ?>">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Name</label>
                            <input type="text" id="name" name="name" class="form-control" maxlength="150"
                                value="<?= e($old['name']) ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="sku" class="form-label">SKU</label>
                            <input type="text" id="sku" name="sku" class="form-control" maxlength="50"
                                value="<?= e($old['sku']) ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="category_id" class="form-label">Category</label>
                            <select id="category_id" name="category_id" class="form-select" required>
                                <option value="">Choose...</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= e($category['id']) ?>" <?= $category['id'] == $old['category_id'] ? 'selected' : '' ?>>
                                        <?= e($category['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="price" class="form-label">Price (<?= CURRENCY ?>)</label>
                            <input type="number" id="price" name="price" class="form-control" step="0.01" min="0.01" max="<?= MAX_PRICE ?>"
                                value="<?= e($old['price']) ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="discount_price" class="form-label">Discount price <span class="text-muted">(optional)</span></label>
                            <input type="number" id="discount_price" name="discount_price" class="form-control" step="0.01" min="0.01" max="<?= MAX_PRICE ?>"
                                value="<?= e($old['discount_price']) ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="stock_qty" class="form-label">Stock</label>
                            <input type="number" id="stock_qty" name="stock_qty" class="form-control" step="1" min="0" max="<?= MAX_STOCK ?>"
                                value="<?= e($old['stock_qty']) ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Description <span class="text-muted">(optional)</span></label>
                        <textarea id="description" name="description" maxlength="10000" class="form-control" rows="3"><?= e($old['description']) ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="image" class="form-label">Image <span class="text-muted">(optional, JPG / PNG / WEBP, max 2 MB)</span></label>
                        <?php if ($old['image_url']): ?>
                            <div class="mb-2">
                                <img src="<?= e(UPLOAD_URL . $old['image_url']) ?>" alt="" width="80" height="80" class="rounded object-fit-cover">
                                <span class="text-muted small ms-2">Current image. Choose a new file to replace it.</span>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="image" name="image" class="form-control"
                            accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" id="is_featured" name="is_featured" value="1" class="form-check-input"
                            <?= $old['is_featured'] ? 'checked' : '' ?>>
                        <label for="is_featured" class="form-check-label">Featured (show on the home page)</label>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><?= $old['id'] ? 'Save changes' : 'Add product' ?></button>
                    </div>
                </form>

                <?php if ($found): ?>
                    <!-- Keep the gallery forms outside the edit form so each sends its own action -->
                    <hr>
                    <h2 class="h5 mb-3">More photos</h2>

                    <?php if ($photos): ?>
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            <?php foreach ($photos as $photo): ?>
                                <div class="text-center">
                                    <img src="<?= e(UPLOAD_URL . $photo['image_url']) ?>" alt="Extra product photo"
                                        width="80" height="80" class="rounded object-fit-cover">
                                    <form method="POST" action="<?= e(BASE_URL) ?>admin/products.php" class="mt-1"
                                        onsubmit="return confirm('Delete this photo?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_photo">
                                        <input type="hidden" name="photo_id" value="<?= e($photo['id']) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete this photo">×</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small">No extra photos yet.</p>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(BASE_URL) ?>admin/products.php" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_photos">
                        <input type="hidden" name="product_id" value="<?= e($found['id']) ?>">
                        <div class="mb-3">
                            <label for="gallery" class="form-label">Extra photos</label>
                            <input type="file" id="gallery" name="gallery[]" class="form-control"
                                multiple accept="image/jpeg,image/png,image/webp" aria-describedby="gallery_help">
                            <div id="gallery_help" class="form-text">Up to <?= e(MAX_GALLERY_PHOTOS) ?> extra photos per product</div>
                        </div>
                        <button type="submit" class="btn btn-dark">Upload photos</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
