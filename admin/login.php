<?php
// admin/login.php
// The admin's own login page ("dedicated admin login route" in the brief).
// Only admins can log in here; customers use auth/login.php.
// It is a standalone page (its own <head>), so it doesn't use the admin sidebar layout:
// a dark side on the left (like the sidebar) and the form on white on the right.

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Already logged in? Admins go to the dashboard, customers to the store
if (isset($_SESSION['user_id'])) {
    redirect($_SESSION['user_role'] === 'admin' ? 'admin/index.php' : 'index.php');
}

$errors = [];
$old_email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security first: stop forged forms
    verify_csrf();

    // Read the inputs (the password is never trimmed or printed back)
    $old_email = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';

    if (mb_strlen($old_email) > 150 || !filter_var($old_email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter your email and password.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id, full_name, password_hash, role, status FROM users WHERE email = ?');
        $stmt->execute([$old_email]);
        $user = $stmt->fetch();

        // A customer gets the SAME message as a wrong password,
        // so this page never tells a stranger which emails exist
        if (!$user || !password_verify($password, $user['password_hash']) || $user['role'] !== 'admin') {
            $errors[] = 'Email or password is incorrect.';
        } elseif ($user['status'] === 'blocked') {
            $errors[] = 'Your account has been blocked.';
        } else {
            // New session id after login (stops session fixation)
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];

            set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect('admin/index.php');
        }
    }
}

$flash = get_flash();   // e.g. "Please log in first." from auth_guard.php, or "You have been logged out."
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin login - <?= e(SITE_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="d-flex min-vh-100 admin-login">
<div class="row g-0 flex-grow-1">
    <!-- Left: a dark side like the admin sidebar (hidden on phones) -->
    <aside class="col-md-5 col-lg-4 bg-dark text-white d-none d-md-flex flex-column justify-content-center p-5">
        <div class="label-accent mb-2">Admin panel</div>
        <div class="h3 fw-bold mb-3"><?= e(SITE_NAME) ?></div>
        <p class="text-white-50 mb-0">Manage products, orders, customers and coupons.</p>
    </aside>

    <!-- Right: the form on white -->
    <main class="col-md-7 col-lg-8 bg-white d-flex align-items-center justify-content-center p-4">
        <div class="w-100" style="max-width: 360px;">
            <!-- On phones the dark side is hidden, so the name shows here -->
            <div class="d-md-none mb-3">
                <div class="label-accent">Admin panel</div>
                <div class="fw-bold"><?= e(SITE_NAME) ?></div>
            </div>

            <h1 class="h4 mb-1">Log in</h1>
            <p class="text-muted small mb-4">For store admins only.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= BASE_URL ?>admin/login.php">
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

                <button type="submit" class="btn btn-dark w-100">Log in</button>
            </form>

            <p class="mt-3 mb-0 text-center small">
                <a href="<?= BASE_URL ?>index.php">Back to the store</a>
            </p>
        </div>
    </main>
</div>
</body>
</html>