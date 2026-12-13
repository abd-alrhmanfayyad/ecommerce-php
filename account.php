<?php
// account.php
// My account (customers only): change my name and phone, change my password,
// and keep up to 5 saved shipping addresses that checkout can use.
// The owner always comes from the session: every address query has "AND user_id = ?" (no IDOR).

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Only logged-in customers have this page
if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'account.php';   // login.php sends him back here
    set_flash('danger', 'Please log in first.');
    redirect('auth/login.php');
}
// Admins have no addresses or orders: their place is the admin panel
if ($_SESSION['user_role'] !== 'customer') {
    redirect('admin/index.php');
}

$user_id = $_SESSION['user_id'];   // the owner of everything on this page
$action  = $_POST['action'] ?? '';
$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';

// Each form keeps its own errors, so a mistake in one form is shown above that form only
$errors = ['profile' => [], 'password' => [], 'address' => []];

// The profile form starts with the saved name and phone
$stmt = $pdo->prepare('SELECT full_name, email, phone FROM users WHERE id = ?');
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$profile     = ['full_name' => $user['full_name'], 'phone' => (string) $user['phone']];
$new_address = ['label' => '', 'address' => '', 'phone' => (string) $user['phone']];

// 1) Profile: name and phone (the email is the login, so it can't be changed here)
if ($is_post && $action === 'profile') {
    // Security first
    verify_csrf();

    $profile['full_name'] = trim($_POST['full_name'] ?? '');
    $profile['phone']     = normalize_phone(trim($_POST['phone'] ?? ''));

    if ($profile['full_name'] === '') {
        $errors['profile'][] = 'Full name is required.';
    } elseif (mb_strlen($profile['full_name']) > 100) {
        $errors['profile'][] = 'Full name is too long (max 100 characters).';
    }
    // The phone is optional here, but when it is filled it follows the same rule as checkout
    if ($profile['phone'] !== '' && !valid_phone($profile['phone'])) {
        $errors['profile'][] = 'Enter a Jordanian mobile number such as 0791234567.';
    }

    if (!$errors['profile']) {
        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?');
        $stmt->execute([$profile['full_name'], $profile['phone'] === '' ? null : $profile['phone'], $user_id]);

        $_SESSION['user_name'] = $profile['full_name'];   // the navbar says "Hi, <name>"
        set_flash('success', 'Your profile was saved.');
        redirect('account.php');
    }
}

// 2) Password: the current one must be right before a new one is saved
if ($is_post && $action === 'password') {
    // Security first
    verify_csrf();

    $current_password     = $_POST['current_password'] ?? '';
    $new_password         = $_POST['new_password'] ?? '';
    $new_password_confirm = $_POST['new_password_confirm'] ?? '';

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$user_id]);
    if (!password_verify($current_password, (string) $stmt->fetchColumn())) {
        $errors['password'][] = 'Your current password is incorrect.';
    }
    if (strlen($new_password) < 8) {
        $errors['password'][] = 'The new password must be at least 8 characters.';
    }
    if ($new_password !== $new_password_confirm) {
        $errors['password'][] = 'The new passwords do not match.';
    }

    if (!$errors['password']) {
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), $user_id]);

        session_regenerate_id(true);   // a new session id after a password change, like after login
        set_flash('success', 'Your password was changed.');
        redirect('account.php');
    }
}

// 3) Add an address
if ($is_post && $action === 'add_address') {
    // Security first
    verify_csrf();

    $new_address['label']   = trim($_POST['label'] ?? '');
    $new_address['address'] = trim($_POST['address'] ?? '');
    $new_address['phone']   = normalize_phone(trim($_POST['phone'] ?? ''));

    if (mb_strlen($new_address['label']) > 50) {
        $errors['address'][] = 'The label is too long (max 50 characters).';
    }
    if ($new_address['address'] === '') {
        $errors['address'][] = 'Please enter the address.';
    } elseif (mb_strlen($new_address['address']) > 500) {
        $errors['address'][] = 'The address is too long (max 500 characters).';
    }
    if (!valid_phone($new_address['phone'])) {   // the same rule as checkout
        $errors['address'][] = 'Enter a Jordanian mobile number such as 0791234567.';
    }

    // How many does he have? Max 5, and his first one becomes the default
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM addresses WHERE user_id = ?');
    $stmt->execute([$user_id]);
    $address_count = (int) $stmt->fetchColumn();
    if ($address_count >= 5) {
        $errors['address'][] = 'You can save up to 5 addresses. Delete one first.';
    }

    if (!$errors['address']) {
        // is_default is always sent: the column's DEFAULT is 1, which would make EVERY new address a default
        $stmt = $pdo->prepare('INSERT INTO addresses (user_id, label, address, phone, is_default) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            $user_id,
            $new_address['label'] === '' ? null : $new_address['label'],
            $new_address['address'],
            $new_address['phone'],
            $address_count === 0 ? 1 : 0,
        ]);

        set_flash('success', 'The address was saved.');
        redirect('account.php');
    }
}

// 4) Make an address the default
if ($is_post && $action === 'default_address') {
    // Security first
    verify_csrf();

    // Never trust the form: the address must be HIS
    $stmt = $pdo->prepare('SELECT id FROM addresses WHERE id = ? AND user_id = ?');
    $stmt->execute([whole_number($_POST['address_id'] ?? ''), $user_id]);
    $address = $stmt->fetch();
    if (!$address) {
        set_flash('danger', 'Address not found.');
        redirect('account.php');
    }

    // One query for all his addresses: (id = ?) is 1 for the chosen one and 0 for the others
    $stmt = $pdo->prepare('UPDATE addresses SET is_default = (id = ?) WHERE user_id = ?');
    $stmt->execute([$address['id'], $user_id]);

    set_flash('success', 'Your default address was changed.');
    redirect('account.php');
}

// 5) Delete an address
if ($is_post && $action === 'delete_address') {
    // Security first
    verify_csrf();

    // Never trust the form: the address must be HIS
    $stmt = $pdo->prepare('SELECT id, is_default FROM addresses WHERE id = ? AND user_id = ?');
    $stmt->execute([whole_number($_POST['address_id'] ?? ''), $user_id]);
    $address = $stmt->fetch();
    if (!$address) {
        set_flash('danger', 'Address not found.');
        redirect('account.php');
    }

    $stmt = $pdo->prepare('DELETE FROM addresses WHERE id = ? AND user_id = ?');
    $stmt->execute([$address['id'], $user_id]);

    // The default is gone: his newest address (if he still has one) becomes the default
    if ($address['is_default']) {
        $stmt = $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$user_id]);
    }

    // Old orders don't change: an order keeps its own COPY of the address text
    set_flash('success', 'The address was deleted.');
    redirect('account.php');
}

// His addresses: the default one first, then the newest
$stmt = $pdo->prepare(
    'SELECT id, label, address, phone, is_default
     FROM addresses
     WHERE user_id = ?
     ORDER BY is_default DESC, id DESC'
);
$stmt->execute([$user_id]);
$addresses = $stmt->fetchAll();

$page_title = 'My account';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">My account</h1>

<div class="row g-4">
    <!-- Left: profile + password -->
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5 mb-3">Profile</h2>

                <?php if ($errors['profile']): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors['profile'] as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= BASE_URL ?>account.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">

                    <div class="mb-3">
                        <label for="full_name" class="form-label">Full name</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" maxlength="100"
                            value="<?= e($profile['full_name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email <span class="text-muted small">(your login, can't be changed)</span></label>
                        <input type="email" id="email" class="form-control" value="<?= e($user['email']) ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="profile_phone" class="form-label">Phone <span class="text-muted">(optional)</span></label>
                        <input type="tel" title="Jordanian mobile, e.g. 0791234567 or +962791234567" pattern="<?= e(MOBILE_PATTERN) ?>" id="profile_phone" name="phone" class="form-control" maxlength="20"
                            value="<?= e($profile['phone']) ?>" placeholder="0791234567">
                    </div>
                    <button type="submit" class="btn btn-primary">Save profile</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h5 mb-3">Change password</h2>

                <?php if ($errors['password']): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors['password'] as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Passwords are never sent back into the form -->
                <form method="POST" action="<?= BASE_URL ?>account.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current password</label>
                        <input type="password" id="current_password" name="current_password" class="form-control"
                            autocomplete="current-password" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New password</label>
                        <input type="password" id="new_password" name="new_password" class="form-control"
                            minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_password_confirm" class="form-label">Confirm new password</label>
                        <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-control"
                            minlength="8" autocomplete="new-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Change password</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right: saved addresses -->
    <div class="col-lg-7">
        <h2 class="h5 mb-3">My addresses <span class="text-muted fs-6">(<?= count($addresses) ?> of 5)</span></h2>

        <?php if (!$addresses): ?>
            <p class="text-muted">No saved addresses yet. Add one below, and choose it at checkout with one click.</p>
        <?php endif; ?>

        <?php foreach ($addresses as $address): ?>
            <div class="card mb-3 <?= $address['is_default'] ? 'border-dark' : '' ?>">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <strong><?= e($address['label'] ?: 'Address') ?></strong>
                        <?php if ($address['is_default']): ?>
                            <span class="badge text-bg-dark ms-1">Default</span>
                        <?php endif; ?>
                        <div class="small mt-1"><?= nl2br(e($address['address'])) ?></div>
                        <div class="small text-muted"><?= e($address['phone']) ?></div>
                    </div>

                    <!-- Row buttons: small POST forms (they change data, so never a GET link) -->
                    <div class="d-flex gap-1 flex-shrink-0">
                        <?php if (!$address['is_default']): ?>
                            <form method="POST" action="<?= BASE_URL ?>account.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="default_address">
                                <input type="hidden" name="address_id" value="<?= e($address['id']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Make default</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="<?= BASE_URL ?>account.php"
                            onsubmit="return confirm('Delete this address?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_address">
                            <input type="hidden" name="address_id" value="<?= e($address['id']) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="card">
            <div class="card-body">
                <h2 class="h6 mb-3">Add an address</h2>

                <?php if ($errors['address']): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors['address'] as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if (count($addresses) >= 5): ?>
                    <p class="text-muted mb-0">You have 5 addresses (the maximum). Delete one to add another.</p>
                <?php else: ?>
                    <form method="POST" action="<?= BASE_URL ?>account.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_address">

                        <div class="mb-3">
                            <label for="label" class="form-label">Label <span class="text-muted">(optional)</span></label>
                            <input type="text" id="label" name="label" class="form-control" maxlength="50"
                                value="<?= e($new_address['label']) ?>" placeholder="Home, Work...">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Address</label>
                            <textarea id="address" name="address" class="form-control" rows="2" maxlength="500" required
                                placeholder="City, street, building, floor"><?= e($new_address['address']) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="address_phone" class="form-label">Phone</label>
                            <input type="tel" title="Jordanian mobile, e.g. 0791234567 or +962791234567" pattern="<?= e(MOBILE_PATTERN) ?>" id="address_phone" name="phone" class="form-control" maxlength="20"
                                value="<?= e($new_address['phone']) ?>" placeholder="0791234567" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Save address</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
