<?php
// includes/header.php
// The top of every page: <head>, Bootstrap + our style.css, then the menu.
// Store pages get the navbar here. Admin pages get the sidebar from admin_nav.php instead.
// A page can set $page_title before including this file.
$flash = get_flash();   // (1) take the one-time message (or null)

// (2) Is this page inside the admin/ folder? e.g. /ecommerce-php/admin/index.php -> 'admin'
$is_admin_page = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title ?? SITE_NAME) ?></title>   <!-- (3) make it safe -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">   <!-- (4) after Bootstrap, so our rules win -->
</head>
<body class="d-flex flex-column min-vh-100">   <!-- (5) column layout: keeps the footer at the bottom -->
<?php if (!$is_admin_page): ?>
    <?php require __DIR__ . '/navbar.php'; ?>
    <main class="container py-4 flex-grow-1">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
<?php endif; ?>