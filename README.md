# My Store: E-Commerce Web App (PHP + MySQL)

An online store with two sides: a **storefront** where customers browse, filter, add to cart, use a coupon and check out, and a **role-protected admin panel** where the store owner manages products, categories and orders.

This is **version 1**, written on purpose in plain **procedural PHP** (one file per page, no classes, no framework). The next versions will rebuild the same project with OOP, then with MVC.

## Features

### Storefront (customers)
- **Home:** hero banner from the newest featured product, promo strip from the newest active coupon, featured products, top categories, latest arrivals.
- **Shop:** search by name, category filter, min/max price, sorting (newest, price low to high, price high to low), pagination.
- **Product page:** image carousel, SKU, price with discount badge, stock label (In stock / Low stock / Out of stock), description, related products.
- **Cart:** works for guests (session) and for logged-in users (saved in the database). When a guest logs in, the guest cart is merged into the saved cart. Quantities are always checked against the stock.
- **Coupons:** percent or fixed amount, expiry date, minimum order. The coupon is checked again on every cart view and at checkout.
- **Checkout:** shipping address and phone, order summary, payment by **Cash on delivery** or **simulated card**. Stock, order, order lines and cart are saved in **one MySQL transaction**.
- **Account:** register, log in, log out, **My orders** with live statuses and order details.

### Admin panel (`/admin`)
- **Products:** add, edit, soft delete, image upload, stock, featured toggle.
- **Categories:** add, edit, delete (blocked while the category has products), slug, thumbnail, product count.
- **Orders:** all orders with a status filter, order details with customer and shipping info, status changes in fixed steps, cancelling puts the stock back, printable invoice.

### Coming next (from the project brief)
- Dashboard: KPI cards, monthly revenue chart, low-stock alerts
- Customers: list and block/activate accounts
- Coupons: create and deactivate codes
- Reviews and ratings
- Profile editing and saved shipping addresses
- Uploading extra product photos (gallery) from the admin panel

## Tech stack
- **PHP 8.1 or newer** with **PDO** (prepared statements everywhere)
- **MySQL 8 / MariaDB** (InnoDB, foreign keys). Tested on **MariaDB in XAMPP** with PHP 8.3.
- **Bootstrap 5.3** (from a CDN) and a little plain JavaScript
- No frameworks, no Composer

## Setup (XAMPP on Windows)

1. Put the project in your `htdocs` folder. The folder name must be `ecommerce-php`:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/abd-alrhmanfayyad/ecommerce-php.git
   ```
   (If you use another folder name, change `BASE_URL` in `config/constants.php`.)
2. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open **phpMyAdmin** (http://localhost/phpmyadmin) → **Import** → choose `database.sql` → **Import**.
   The file creates the `ecommerce_php` database by itself, so you don't need to create or select a database first.
   Importing it again resets all the data.
4. Check the database login in `config/database.php`. The default is the XAMPP default: user `root`, empty password.
5. Open **http://localhost/ecommerce-php/**

Uploaded images are saved in `assets/uploads/`. The folders are created automatically on the first upload, and Git ignores them.

## Demo accounts and test data

| Role | Email | Password |
|---|---|---|
| Admin | `admin@store.com` | `Admin@123` |
| Customer | register a new account on the site | (your choice, 8+ characters) |

- **Coupon:** `SAVE10` = 10% off orders of 50 JD or more (valid until 31 Dec 2027).
- **Simulated card:** `4242 4242 4242 4242`, any future date (MM/YY), any 3-digit CVC. No real payment happens, and card details are never saved.
- The seed products have no images. Add images from **Admin → Products → Edit**.

## Demo flow

1. Log in as the **admin** → **Admin → Products** → add a product with an image.
2. Log out, **register** a customer account and log in.
3. **Shop:** filter by category or price, then add products to the cart.
4. **Cart:** apply the coupon `SAVE10`.
5. **Checkout:** enter an address and phone, choose a payment method, place the order. The stock goes down (see **Admin → Products**).
6. Log in as the admin → **Admin → Orders** → open the order and move it to *Processing*, then *Shipped*, then *Delivered*. The customer sees the new status in **My orders**. Click **Print invoice** for the invoice.

### Order status steps

```
pending     ->  processing  or  cancelled
processing  ->  shipped     or  cancelled
shipped     ->  delivered   or  cancelled   (the box came back to the store)
delivered   ->  final
cancelled   ->  final
```

Cancelling an order puts its stock back, so it is only allowed before the customer receives the order. The server checks every step, not only the form.

## Security

| Risk | What the code does |
|---|---|
| SQL injection | Every query uses **PDO prepared statements** (`prepare` → `execute`). |
| Passwords | `password_hash()` (bcrypt) and `password_verify()`. Wrong email and wrong password show the same message. |
| Sessions | `session_regenerate_id(true)` on login and logout. The cookie is `httponly` and `SameSite=Lax`. |
| CSRF | A token on **every POST form**, checked with `hash_equals()` (`verify_csrf()`). Logout is a POST form too. |
| XSS | Everything printed on a page goes through `e()` (`htmlspecialchars`). |
| File uploads | The real type is read from the file content (`mime_content_type`), only JPEG/PNG/WebP, max 2 MB, and the file gets a random name (`random_bytes`) with its real extension. |
| Admin access | `includes/auth_guard.php` runs at the top of every admin page: visitors go to the login page, customers go to the home page. |
| Other people's orders | Customers only see their own orders (`WHERE id = ? AND user_id = ?`). |
| Prices and stock | Prices are always read from the database, never from a form or the cart. Order lines keep the price at the time of purchase. Stock can't go below zero (`AND stock_qty >= ?` inside the checkout transaction). |
| Validation | In the browser (`required`, `min`/`max`, `pattern`) **and** again on the server. |

On a real HTTPS server, set `'secure' => true` in the session cookie settings in `includes/functions.php`.

Admins and customers use the same login page (`auth/login.php`). After login, admins go to the admin panel. Every file in `/admin` checks the role first.

## Database

10 InnoDB tables with primary keys, foreign keys and indexes: `users`, `categories`, `products`, `product_images`, `cart_items`, `coupons`, `orders`, `order_items`, `reviews`, `addresses`. The full schema and the sample data are in `database.sql`.

- A category with products can't be deleted (`ON DELETE RESTRICT`).
- Products are **soft deleted** (`deleted_at`), so old orders still show them.
- `cart_items` has a unique key on (`user_id`, `product_id`): one row per product per customer.
- `order_items.unit_price` is a snapshot of the price when the order was placed.

## Project structure

```
ecommerce-php/
├── config/
│   ├── database.php     # PDO connection ($pdo)
│   └── constants.php    # site URL, paths, currency, upload rules, order statuses
├── includes/
│   ├── functions.php    # e(), redirect(), flash messages, CSRF, uploads, cart, coupon
│   ├── header.php / navbar.php / footer.php
│   ├── auth_guard.php   # admin-only pages
│   ├── admin_nav.php    # admin menu
│   └── product_card.php # one product card (home, shop, related products)
├── auth/                # register.php, login.php, logout.php
├── admin/
│   ├── index.php        # dashboard (coming next)
│   ├── products.php
│   ├── categories.php
│   ├── orders.php
│   ├── invoice.php      # printable invoice
│   ├── users.php        # coming next
│   └── coupons.php      # coming next
├── index.php            # home page
├── shop.php             # catalog with search, filters and pagination
├── product.php          # product details
├── cart.php             # cart and coupon
├── checkout.php         # order placement (transaction)
├── orders.php           # customer order history
└── database.sql         # schema + sample data (admin account, products, coupon)
```

## Settings

Store settings are in `config/constants.php`: site name, currency (`JD`), products per page, low-stock limit, upload size and image types.