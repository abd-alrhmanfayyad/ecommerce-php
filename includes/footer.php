<?php
// includes/footer.php
// The bottom of every page. Closes what header.php (store) or admin_nav.php (admin) opened.

/** @var bool $is_admin_page  set in header.php */
/** @var string $current_page */
?>
</main>
<?php if ($is_admin_page): ?>
    </div>   <!-- closes .admin-content (opened in admin_nav.php) -->
</div>       <!-- closes .admin-layout (opened in admin_nav.php) -->
<?php else: ?>
<footer class="bg-dark text-white-50 py-3 mt-2">
    <div class="container d-flex flex-wrap justify-content-between gap-2 small">
        <span>&copy; <?= date('Y') ?> <?= e(SITE_NAME) ?></span>
        <span>Tech and accessories, delivered to your door.</span>
    </div>
</footer>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($is_admin_page && !empty($open_modal)): ?>
    <script>
        // Edit links and validation errors use the form already filled in by PHP.
        const formModal = document.getElementById('formModal');
        const message = document.querySelector('main > .alert');
        if (message) {
            formModal.querySelector('.modal-body').prepend(message);
        }
        bootstrap.Modal.getOrCreateInstance(formModal).show();

        // Return to a blank Add form after closing an edit or failed submission.
        formModal.addEventListener('hidden.bs.modal', function () {
            window.location.replace(window.location.pathname);
        });
    </script>
<?php endif; ?>
<?php if (!$is_admin_page): ?>
    <div class="toast-container position-fixed bottom-0 end-0 p-3" role="status" aria-live="polite">
        <div class="toast" id="cart-toast"><div class="toast-body"></div></div>
    </div>
    <script src="<?= BASE_URL ?>assets/js/cart.js?v=<?= filemtime(__DIR__ . '/../assets/js/cart.js') ?>"></script>
    <?php if ($current_page !== 'shop.php'): ?>
        <script src="<?= BASE_URL ?>assets/js/navbar-search.js?v=<?= filemtime(__DIR__ . '/../assets/js/navbar-search.js') ?>"></script>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
