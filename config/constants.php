<?php
// config/constants.php
// Values that never change while the site runs.
// Every page will load this file, like database.php.

define('SITE_NAME', 'My Store');               
define('BASE_URL', 'http://localhost/ecommerce-php/');   
define('ROOT_PATH', dirname(__DIR__) . '/');       


// Store settings
define('CURRENCY', 'JD');
define('PRODUCTS_PER_PAGE', 8);     
define('LOW_STOCK_LIMIT', 5);       

// Uploads
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024);                         
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/webp']);
define('UPLOAD_PATH', ROOT_PATH . 'assets/uploads/');                   
define('UPLOAD_URL',   BASE_URL. 'assets/uploads/'); 
                 
// Orders: the 5 statuses (the same as the ENUM in the orders table) => their Bootstrap colour.
// ONE copy for every page (orders.php, admin/orders.php, admin/invoice.php),
// and admin/orders.php also uses it to check that a status is real.
define('ORDER_STATUS_COLORS', [
    'pending'    => 'warning',
    'processing' => 'info',
    'shipped'    => 'primary',
    'delivered'  => 'success',
    'cancelled'  => 'secondary',
]);

// Payment methods (the same as the ENUM) => the name people read
define('PAYMENT_NAMES', [
    'cod'  => 'Cash on delivery',
    'card' => 'Card (simulated)',
]);