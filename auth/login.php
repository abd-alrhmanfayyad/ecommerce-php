<?php
// auth/login.php
// Log in: check the email and password, then save the user in the session.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Already logged in?
if (isset($_SESSION['user_id'])) {
    redirect('index.php');
}

$page_title = 'Login';
$errors = [];
$old_email = '';
$show_admin_link = false;   // true when an admin tries this (customer) page

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security first: stop forged forms
    verify_csrf();

    // Read the inputs (the password is never trimmed or printed back)
    $old_email = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';

    // Validation
    if (mb_strlen($old_email) > 150 || !filter_var($old_email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter your email and password.';
    }

    if (!$errors) {
        // Find the user by email
        $stmt = $pdo->prepare('SELECT id, full_name, password_hash, role, status FROM users WHERE email = ?');
        $stmt->execute([$old_email]);
        $user = $stmt->fetch();

        // One message for a wrong email AND a wrong password,
        // so nobody can use this form to find out which emails are registered
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Email or password is incorrect.';
        } elseif ($user['status'] === 'blocked') {
            // Checked only after the password is right, so a stranger can't learn the account is blocked
            $errors[] = 'Your account has been blocked.';
        } elseif ($user['role'] === 'admin') {
            // Admins have their own login page (admin/login.php). Checked after the password too.
            $errors[] = 'Admins log in at the admin login page.';
            $show_admin_link = true;
        } else {
            // New session id after login (stops session fixation: an old, stolen id stops working)
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];

            // Move the guest cart (session) into this user's saved cart (database)
            $guestCount = array_sum($_SESSION['cart'] ?? []);
            $moved = cart_merge($pdo);

            // Tell the customer about the moved items, so the merge is never a surprise
            $message = 'Welcome back, ' . $user['full_name'] . '!';
            if ($moved > 0) {
                $message .= ' We added ' . $moved . ($moved === 1 ? ' item' : ' items') . ' from before you logged in to your cart.';
            }

            if ($moved < $guestCount) {
                $message .= ' Some items were unavailable or exceeded current stock.';
            }
            set_flash('success', $message);

            // Back to the page that asked for the login (e.g. checkout.php), otherwise the home page
            $next = $_SESSION['after_login'] ?? 'index.php';
            unset($_SESSION['after_login']);
            redirect($next);
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5 auth-panel">
        <div class="label-accent mb-2">Customer account</div>
        <h1 class="h3 mb-3">Log in</h1>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($show_admin_link): ?>
                    <a href="<?= BASE_URL ?>admin/login.php" class="alert-link">Go to the admin login</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" maxlength="150" class="form-control"
                    value="<?= e($old_email) ?>" required autofocus>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-primary w-100">Log in</button>
        </form>

        <p class="mt-3 text-center">
            New here? <a href="<?= BASE_URL ?>auth/register.php">Create an account</a>
        </p>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>