<?php
// admin/users.php
// Admin: the list of customers (with how many orders and how much money each one spent),
// and a button to block or unblock a customer.
// A blocked customer can't log in (auth/login.php) and can't place an order (checkout.php).

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_guard.php';   // admins only

// Block / unblock (the small form on each row sends action=toggle_status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    // Security first
    verify_csrf();

    // Never trust the form: the id must belong to a real CUSTOMER (an admin can't be blocked here)
    $id = whole_number($_POST['id'] ?? '');
    $stmt = $pdo->prepare('SELECT id, full_name, status FROM users WHERE id = ? AND role = ?');
    $stmt->execute([$id, 'customer']);
    $customer = $stmt->fetch();
    if (!$customer) {
        set_flash('danger', 'Customer not found.');
        redirect('admin/users.php');
    }

    // Flip the status: active -> blocked, blocked -> active
    $new_status = $customer['status'] === 'active' ? 'blocked' : 'active';
    $stmt = $pdo->prepare('UPDATE users SET status = ? WHERE id = ?');
    $stmt->execute([$new_status, $customer['id']]);

    if ($new_status === 'blocked') {
        set_flash('success', $customer['full_name'] . ' is blocked now.');
    } else {
        set_flash('success', $customer['full_name'] . ' is active again.');
    }
    redirect('admin/users.php');
}

// All customers, newest first, with their orders count and the money they spent.
// LEFT JOIN keeps customers with no orders (they get 0). Cancelled orders don't count as money spent.
$stmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.email, u.phone, u.status, u.created_at,
            COUNT(o.id) AS order_count,
            COALESCE(SUM(CASE WHEN o.status <> ? THEN o.total_amount END), 0) AS spent
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id
     WHERE u.role = ?
     GROUP BY u.id
     ORDER BY u.id DESC'
);
$stmt->execute(['cancelled', 'customer']);
$customers = $stmt->fetchAll();

$page_title = 'Customers';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/admin_nav.php';
?>
<h1 class="h3 mb-3">Customers <span class="text-muted fs-5 fw-normal">(<?= count($customers) ?>)</span></h1>

<?php if ($customers): ?>
    <div class="table-responsive">
        <table class="table admin-list align-middle">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th>Joined</th>
                    <th>Orders</th>
                    <th>Total spent</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $customer): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($customer['full_name']) ?></div>
                            <div class="small text-muted"><?= e($customer['email']) ?></div>
                        </td>
                        <td data-label="Phone"><?= e($customer['phone'] ?? '-') ?></td>
                        <td data-label="Joined"><?= e(date('d M Y', strtotime($customer['created_at']))) ?></td>
                        <td data-label="Orders"><?= (int) $customer['order_count'] ?></td>
                        <td data-label="Total spent" class="text-nowrap fw-semibold"><?= number_format($customer['spent'], 2) ?> <?= CURRENCY ?></td>
                        <td data-label="Status">
                            <?php if ($customer['status'] === 'active'): ?>
                                <span class="badge bg-success-subtle text-success-emphasis">Active</span>
                            <?php else: ?>
                                <span class="badge bg-danger-subtle text-danger-emphasis">Blocked</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <form method="POST" action="<?= BASE_URL ?>admin/users.php" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= e($customer['id']) ?>">
                                <?php if ($customer['status'] === 'active'): ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                        onclick="return confirm('Block this customer? They will not be able to log in or order.');">Block</button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-sm btn-outline-success">Unblock</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <p class="text-muted">No customers yet.</p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>