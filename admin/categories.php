<?php
// admin/categories.php
// Admin: list, add, edit and delete categories.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // admins only

$errors = [];
$old = ['id' => 0, 'name' => '', 'description' => '', 'image_url' => null];   // id 0 = adding

// Edit mode: categories.php?edit=5 fills the form with category 5
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT id, name, description, image_url FROM categories WHERE id = ?');
    $stmt->execute([whole_number($_GET['edit'])]);
    $found = $stmt->fetch();
    if (!$found) {
        set_flash('danger', 'Category not found.');
        redirect('admin/categories.php');
    }
    $old = $found;
}

// Delete a category (the small form on each row sends action=delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    // Security first
    verify_csrf();

    $id = whole_number($_POST['id'] ?? '');
    $stmt = $pdo->prepare('SELECT id, image_url FROM categories WHERE id = ?');
    $stmt->execute([$id]);
    $to_delete = $stmt->fetch();
    if (!$to_delete) {
        set_flash('danger', 'Category not found.');
        redirect('admin/categories.php');
    }

    // Count ALL its products, even soft-deleted ones (the database still sees them)
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() > 0) {
        set_flash('danger', 'This category is linked to active or archived products and cannot be deleted.');
        redirect('admin/categories.php');
    }

    // No products: delete the row, then its image file
    $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
    $stmt->execute([$id]);
    delete_image($to_delete['image_url']);

    set_flash('success', 'Category deleted.');
    redirect('admin/categories.php');
}

// Add or edit a category (the form below sends POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security first
    verify_csrf();

    // Read the inputs, and make the slug from the name
    $old['id']          = whole_number($_POST['id'] ?? '', 0);
    if ($old['id'] === false) {
        set_flash('danger', 'Invalid record ID.');
        redirect('admin/categories.php');
    }
    $old['name']        = trim($_POST['name'] ?? '');
    $old['description'] = trim($_POST['description'] ?? '');
    $slug = make_slug($old['name']);

    // Editing? Load the category first (we need its current image)
    $current = null;
    if ($old['id'] > 0) {
        $stmt = $pdo->prepare('SELECT id, image_url FROM categories WHERE id = ?');
        $stmt->execute([$old['id']]);
        $current = $stmt->fetch();
        if (!$current) {
            set_flash('danger', 'Category not found.');
            redirect('admin/categories.php');
        }
        $old['image_url'] = $current['image_url'];
    }

    // Validation
    if ($old['name'] === '') {
        $errors[] = 'Name is required.';
    } elseif (mb_strlen($old['name']) > 100) {
        $errors[] = 'Name is too long.';
    } elseif ($slug === '') {
        $errors[] = 'Name must contain English letters or numbers.';
    }

    // The image is optional: check it only if the admin chose a file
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

    // Is the slug used by ANOTHER category? (when adding, id is 0, so nothing is skipped)
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE slug = ? AND id != ?');
        $stmt->execute([$slug, $old['id']]);
        if ($stmt->fetch()) {
            $errors[] = 'A category with this name already exists.';
        }
    }

    // Save, then flash + redirect
    if (!$errors) {
        $image_url = null;
        try {
            $image_url = $has_image ? save_image($image, 'categories') : ($current['image_url'] ?? null);
            if ($current) {
                $stmt = $pdo->prepare(
                    'UPDATE categories SET name = ?, slug = ?, description = ?, image_url = ? WHERE id = ?'
                );
                $stmt->execute([
                    $old['name'],
                    $slug,
                    $old['description'] === '' ? null : $old['description'],
                    $image_url,
                    $old['id'],
                ]);

                set_flash('success', 'Category updated.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO categories (name, slug, description, image_url) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([
                    $old['name'],
                    $slug,
                    $old['description'] === '' ? null : $old['description'],
                    $image_url,
                ]);
                set_flash('success', 'Category added.');
            }
        } catch (RuntimeException $error) {
            if ($has_image && $image_url) {
                delete_image($image_url);
            }
            set_flash('danger', 'Could not save the category. Check the image and try again.');
            redirect('admin/categories.php');
        }
        if ($current && $has_image) {
            delete_image($current['image_url']);
        }
        redirect('admin/categories.php');
    }
}

// List: every category + how many products it has
$stmt = $pdo->prepare(
    'SELECT c.id, c.name, c.slug, c.image_url, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id
     ORDER BY c.name'
);
$stmt->execute();
$categories = $stmt->fetchAll();

$page_title = 'Categories';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
$open_modal = $old['id'] || $errors;
?>
<div class="d-flex align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h3 mb-0">Categories</h1>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#formModal">+ Add category</button>
</div>

<div class="table-responsive">
    <table class="table admin-list align-middle">
        <thead>
            <tr>
                <th>Category</th>
                <th>Products (including archived)</th>
                <th class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($categories as $category): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($category['image_url']): ?>
                                <img class="admin-thumb" src="<?= e(UPLOAD_URL . $category['image_url']) ?>" alt="">
                            <?php else: ?>
                                <span class="admin-thumb"><?= e(mb_substr($category['name'], 0, 1)) ?></span>
                            <?php endif; ?>
                            <strong><?= e($category['name']) ?></strong>
                        </div>
                    </td>
                    <td data-label="Products (including archived)">
                        <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= e($category['product_count']) ?></span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= BASE_URL ?>admin/categories.php?edit=<?= e($category['id']) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <form method="POST" action="<?= BASE_URL ?>admin/categories.php" class="d-inline"
                            onsubmit="return confirm('Delete this category?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= e($category['id']) ?>">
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
                <h2 class="modal-title h5" id="formTitle"><?= $old['id'] ? 'Edit category' : 'Add category' ?></h2>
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

                <form method="POST" action="<?= BASE_URL ?>admin/categories.php" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e($old['id']) ?>">

                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" id="name" name="name" class="form-control" maxlength="100"
                            value="<?= e($old['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description <span class="text-muted">(optional)</span></label>
                        <textarea id="description" name="description" maxlength="10000" class="form-control" rows="2"><?= e($old['description']) ?></textarea>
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

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary"><?= $old['id'] ? 'Save changes' : 'Add category' ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
