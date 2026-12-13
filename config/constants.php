<?php
// config/constants.php
// Values that never change while the site runs.
// Every page will load this file, like database.php.

define('SITE_NAME', 'My Store');               
define('BASE_URL', 'http://localhost/ecommerce-php/');   
define('ROOT_PATH', dirname(__DIR__) . '/');       


date_default_timezone_set('Asia/Amman');
const MAX_PRICE = 1000000;
const MAX_ORDER = 99999999.99; // DECIMAL(10,2)
const MAX_STOCK = 1000000;
const COUPON_PATTERN = '[A-Za-z0-9]{3,20}';
const MOBILE_PATTERN = '(?:0|00962|\+962)[ \-]?7[ \-]?[789](?:[ \-]?[0-9]){7}';

// Store settings
define('CURRENCY', 'JD');
define('PRODUCTS_PER_PAGE', 8);     
define('LOW_STOCK_LIMIT', 5);       

// Uploads
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024);                         
define('MAX_GALLERY_PHOTOS', 8);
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


// The steps the admin may take from each status: forward only.
// ONE copy for admin/orders.php (it checks every change) and admin/index.php (its one-click button).
// The FIRST step in each list is the forward one: the dashboard button uses it.
// "cancelled" puts the stock back, so it is allowed only while the box is in the store,
// or after a shipped box came back (e.g. the customer refused it at the door).
// delivered and cancelled are final: no steps from them.
define('ORDER_NEXT_STATUSES', [
    'pending'    => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped'    => ['delivered', 'cancelled'],
    'delivered'  => [],
    'cancelled'  => [],
]);
