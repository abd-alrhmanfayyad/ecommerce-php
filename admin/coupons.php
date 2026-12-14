<?php
// admin/coupons.php
// Admin: add a coupon, turn a coupon on/off, and see how many orders used each one.
// No edit and no delete: to fix a coupon, turn it off and add a new one
// (old orders keep the coupon code they used).

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // admins only

$errors = [];
$old = ['code' => '', 'discount_type' => 'percent', 'discount_value' => '', 'min_order' => '', 'expires_at' => ''];

// Turn a coupon on/off (the small form on each row sends action=toggle_active)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_active') {
    // Security first
    verify_csrf();

    $id = whole_number($_POST['id'] ?? '');
    $stmt = $pdo->prepare('SELECT id, code, is_active, expires_at < NOW() AS is_expired FROM coupons WHERE id = ?');
    $stmt->execute([$id]);
    $coupon = $stmt->fetch();
    if (!$coupon) {
        set_flash('danger', 'Coupon not found.');
        redirect('admin/coupons.php');
    }

    // An expired coupon can't be turned ON: customers couldn't use it anyway (coupon_check() checks the date).
    // Turning it OFF is still allowed. To bring a deal back, add a new coupon with a new end date.
    if (!$coupon['is_active'] && $coupon['is_expired']) {
        set_flash('danger', $coupon['code'] . ' has expired, so it can\'t be turned on. Add a new coupon instead.');
        redirect('admin/coupons.php');
    }

    // Flip it: 1 -> 0, 0 -> 1
    $new_active = $coupon['is_active'] ? 0 : 1;
    $stmt = $pdo->prepare('UPDATE coupons SET is_active = ? WHERE id = ?');
    $stmt->execute([$new_active, $coupon['id']]);

    set_flash('success', $coupon['code'] . ($new_active ? ' is on again.' : ' is off now. Customers can\'t use it.'));
    redirect('admin/coupons.php');
}

// Add a coupon (the form at the top sends action=add)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    // Security first
    verify_csrf();

    // Read the inputs (the code is saved in CAPITALS, like the cart saves it: save10 -> SAVE10)
    $old['code']           = strtoupper(trim($_POST['code'] ?? ''));
    $old['discount_type']  = $_POST['discount_type'] ?? '';
    $old['discount_value'] = trim($_POST['discount_value'] ?? '');
    $old['min_order']      = trim($_POST['min_order'] ?? '');
    $old['expires_at']     = trim($_POST['expires_at'] ?? '');

    // Validation
    if (!preg_match('/^' . COUPON_PATTERN . '$/D', $old['code'])) {
        $errors[] = 'The code must be 3 to 20 English letters or numbers (no spaces).';
    }

    if (!in_array($old['discount_type'], ['percent', 'fixed'], true)) {
        $errors[] = 'Choose the discount type.';
    }

    $value = $old['discount_value'];
    if (!valid_money($value, false, MAX_ORDER)) {
        $errors[] = 'Enter a positive discount up to 99,999,999.99 with at most two decimals.';
    } elseif ($old['discount_type'] === 'percent' && $value > 100) {
        $errors[] = 'A percent discount can\'t be more than 100%.';
    }

    // Min order is optional: empty means 0 (any order)
    $min_order = $old['min_order'] === '' ? '0' : $old['min_order'];
    if (!valid_money($min_order, true, MAX_ORDER)) {
        $errors[] = 'Minimum order must be 0 to 99,999,999.99 with at most two decimals.';
    }

    // The last day must be a real date (Y-m-d from the date box), today or later
    $last_day = date_create_from_format('Y-m-d', $old['expires_at']);
    // PHP can roll an impossible day into the next month. Check the exact date.
    if (!$last_day || date_format($last_day, 'Y-m-d') !== $old['expires_at']) {
        $errors[] = 'Choose the last day of the coupon.';
    } elseif ($old['expires_at'] < date('Y-m-d')) {
        $errors[] = 'The last day can\'t be in the past.';
    }

    // The code must be new (even an old coupon that is off keeps its code)
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM coupons WHERE code = ?');
        $stmt->execute([$old['code']]);
        if ($stmt->fetch()) {
            $errors[] = 'This code already exists. Choose another one.';
        }
    }

    // Save: the coupon works until the END of its last day (23:59:59)
    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO coupons (code, discount_type, discount_value, min_order, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$old['code'], $old['discount_type'], $value, $min_order, $old['expires_at'] . ' 23:59:59']);

        set_flash('success', 'Coupon ' . $old['code'] . ' added.');
        redirect('admin/coupons.php');
    }
}

// All coupons, newest first, with how many orders used each one and how much discount it gave.
// The "not cancelled" check is inside ON (not WHERE), so coupons with no orders still show with 0.
$stmt = $pdo->prepare(
    'SELECT c.id, c.code, c.discount_type, c.discount_value, c.min_order, c.expires_at, c.is_active,
            c.expires_at < NOW() AS is_expired,
            COUNT(o.id) AS used_count,
            COALESCE(SUM(o.discount_amount), 0) AS given
     FROM coupons c
     LEFT JOIN orders o ON o.coupon_code = c.code AND o.status <> ?
     GROUP BY c.id
     ORDER BY c.id DESC'
);
$stmt->execute(['cancelled']);
$coupons = $stmt->fetchAll();

$page_title = 'Coupons';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
$open_modal = !empty($errors);
?>
<div class="d-flex align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h3 mb-0">Coupons</h1>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#formModal">+ Add coupon</button>
</div>

<?php if ($coupons): ?>
    <div class="table-responsive">
        <table class="table admin-list align-middle">
            <thead>
                <tr>
                    <th>Coupon code</th>
                    <th>Discount</th>
                    <th>Minimum order</th>
                    <th>Expires on</th>
                    <th>Orders</th>
                    <th>Total discounted</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($coupons as $coupon): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($coupon['code']) ?></td>
                        <td data-label="Discount">
                            <?php if ($coupon['discount_type'] === 'percent'): ?>
                                <?= (float) $coupon['discount_value'] ?>%
                            <?php else: ?>
                                <?= e($coupon['discount_value']) ?> <?= CURRENCY ?>
                            <?php endif; ?>
                        </td>
                        <td data-label="Minimum order"><?= $coupon['min_order'] > 0 ? e($coupon['min_order']) . ' ' . CURRENCY : 'None' ?></td>
                        <td data-label="Expires on"><?= e(date('d M Y', strtotime($coupon['expires_at']))) ?></td>
                        <td data-label="Orders"><?= (int) $coupon['used_count'] ?></td>
                        <td data-label="Total discounted"><?= number_format($coupon['given'], 2) ?> <?= CURRENCY ?></td>
                        <td data-label="Status">
                            <?php if ($coupon['is_expired']): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis">Expired</span>
                            <?php elseif ($coupon['is_active']): ?>
                                <span class="badge bg-success-subtle text-success-emphasis">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if ($coupon['is_expired'] && !$coupon['is_active']): ?>
                                <!-- Expired and off: nothing to switch (the server refuses it too) -->
                                <span class="text-muted small">Ended</span>
                            <?php else: ?>
                                <form method="POST" action="<?= BASE_URL ?>admin/coupons.php" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="id" value="<?= e($coupon['id']) ?>">
                                    <?php if ($coupon['is_active']): ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Deactivate</button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-sm btn-outline-success">Activate</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <p class="text-muted">No coupons yet.</p>
<?php endif; ?>

<div class="modal" id="formModal" tabindex="-1" aria-labelledby="formTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="formTitle">Add coupon</h2>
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

                <form method="POST" action="<?= BASE_URL ?>admin/coupons.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">

                    <!-- align-items-end: if a label is long and wraps, the boxes still line up at the bottom -->
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-sm-6">
                            <label for="code" class="form-label">Code</label>
                            <input type="text" id="code" name="code" class="form-control text-uppercase" maxlength="20"
                                pattern="<?= e(COUPON_PATTERN) ?>" placeholder="SAVE10" value="<?= e($old['code']) ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="discount_type" class="form-label">Type</label>
                            <select id="discount_type" name="discount_type" class="form-select">
                                <option value="percent" <?= $old['discount_type'] === 'percent' ? 'selected' : '' ?>>Percent (%)</option>
                                <option value="fixed" <?= $old['discount_type'] === 'fixed' ? 'selected' : '' ?>>Fixed (<?= CURRENCY ?>)</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label for="discount_value" class="form-label">Discount</label>
                            <input type="number" id="discount_value" name="discount_value" class="form-control"
                                step="0.01" max="<?= MAX_ORDER ?>" min="0.01" value="<?= e($old['discount_value']) ?>" required>
                        </div>
                        <div class="col-sm-4">
                            <label for="min_order" class="form-label">Minimum order <span class="text-muted">(<?= CURRENCY ?>)</span></label>
                            <input type="number" id="min_order" name="min_order" class="form-control"
                                step="0.01" max="<?= MAX_ORDER ?>" min="0" placeholder="0" value="<?= e($old['min_order']) ?>">
                        </div>
                        <div class="col-sm-4">
                            <label for="expires_at" class="form-label">Expires on</label>
                            <input type="date" id="expires_at" name="expires_at" class="form-control"
                                min="<?= date('Y-m-d') ?>" value="<?= e($old['expires_at']) ?>" required>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add coupon</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
