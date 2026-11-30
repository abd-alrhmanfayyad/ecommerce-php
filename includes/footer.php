<?php
// includes/footer.php
// The bottom of every page. Closes what header.php (store) or admin_nav.php (admin) opened.

/** @var bool $is_admin_page  set in header.php */
?>
</main>
<?php if ($is_admin_page): ?>
    </div>   <!-- closes .admin-content (opened in admin_nav.php) -->
</div>       <!-- closes .admin-layout (opened in admin_nav.php) -->
<?php else: ?>
<footer class="bg-dark text-white-50 py-4 mt-4">
    <div class="container d-flex flex-wrap justify-content-between gap-2 small">
        <span>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?></span>
        <span>Tech and accessories, delivered to your door.</span>
    </div>
</footer>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>