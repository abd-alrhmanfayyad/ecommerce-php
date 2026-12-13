# My Store: E-Commerce Web App (PHP + MySQL)

An online store with two sides: a **storefront** where customers browse, search, filter, add to cart, use a coupon, check out and review what they bought, and a **separate, role-protected admin panel** where the store owner manages products, categories, orders, customers and coupons.

This is **version 1**, written on purpose in plain **procedural PHP** (one file per page, no classes, no framework). The next versions will rebuild the same project with OOP, then with MVC.

## Features

### Storefront (customers)
- **Home:** Bootstrap carousel with up to three in-stock featured products, active coupon, top categories, featured products and latest arrivals.
- **Navbar search** suggests up to five products after two characters. Enter opens the full Shop results.
- **Shop:** **live search** (the cards update while you type, without reloading the page), category filter, min/max price, sorting (newest, price low to high, price high to low, **best rated**), pagination. The address bar keeps the filters, so a refresh or a shared link shows the same results.
- **Product page:** photo gallery (main image + extra photos), SKU, price with discount badge, stock label (In stock / Low stock / Out of stock), description, average rating, reviews, related products.
- **Reviews:** only a customer who **received** the product (a delivered order) can review it. One review per customer per product (1 to 5 stars + a comment), which he can edit or delete. Stars show on the product cards.
- **Cart:** works for guests (session) and for logged-in users (saved in the database). When a guest logs in, the guest cart is merged into the saved cart. Quantities are always checked against the stock.
- **Coupons:** percent or fixed amount, expiry date, minimum order. The coupon is checked again on every cart view and at checkout.
- **Checkout:** choose a **saved address** with one click or type a new one, phone, order summary, payment by **Cash on delivery** or **simulated card**. Stock, order, order lines and cart are saved in **one MySQL transaction**.
- **My account:** edit name and phone, change password (the current password is required), and up to **5 saved shipping addresses** (one is the default, used first at checkout).
- **My orders:** order history with live statuses and order details.
- Register, log in, log out.

### Admin panel (`/admin`, own login page)
- **Separate admin login** at `admin/login.php`. Only admins can log in there, and the customer login page refuses admins.
- **Dashboard:** 4 KPI cards (revenue, orders, active products, customers), revenue bars for the last 6 months, low-stock alerts, the 5 newest orders with a one-click "next step" button. Every number is calculated from the tables on each visit.
- **Products:** add, edit, soft delete, main image upload, **extra gallery photos** (up to 8 per product, delete one by one), stock, featured toggle.
- **Categories:** add, edit, delete (blocked while the category has products), slug, thumbnail, product count.
- **Orders:** all orders with a status filter, order details with customer and shipping info, status changes in fixed steps, cancelling puts the stock back, printable invoice.
- **Customers:** every customer with phone, join date, number of orders and money spent, and a **block / unblock** button. A blocked customer can't log in or place an order.
- **Coupons:** add a coupon, turn it on/off, see how many orders used it and how much discount it gave. Expired coupons are marked. (No edit or delete: old orders keep the code they used.)

### Look
Orange and dark theme (Bootstrap 5 variables in `assets/css/style.css`), store navbar with search, admin pages with a dark sidebar.

## Tech stack
- **PHP 8.1 or newer** with **PDO** (prepared statements everywhere)
- **MySQL 8 / MariaDB** (InnoDB, foreign keys). Tested on **MariaDB in XAMPP** with PHP 8.3.
- **Bootstrap 5.3** (from a CDN) and a little plain JavaScript (no jQuery)
- No frameworks, no Composer

## Setup (XAMPP on Windows)

1. Put the project in your `htdocs` folder. The folder name must be `ecommerce-php`:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/abd-alrhmanfayyad/ecommerce-php.git
   ```
   (If you use another folder name, change `BASE_URL` in `config/constants.php`.)
2. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Use your existing database. **Never re-import database.sql over existing data.** It drops the database.
4. Create `config/db_config.php` locally. Start the file with `<?php` and define these five string constants using your local settings. Git ignores this file. Keep it private, use a dedicated database account and rotate any real credentials previously committed.

   | PHP constant | What to set |
   |---|---|
   | `DB_HOST` | Database server hostname or IP address |
   | `DB_NAME` | Name of the existing store database |
   | `DB_USER` | Database account username |
   | `DB_PASS` | Password for that account |
   | `DB_CHARSET` | Connection character set, normally `utf8mb4` |

5. Open the store: **http://localhost/ecommerce-php/**
6. Open the admin panel: **http://localhost/ecommerce-php/admin/login.php**

Uploaded images are saved in `assets/uploads/`. The folders are created automatically on the first upload, and Git ignores them.

## Demo accounts and test data

| Role | Where to log in | Email | Password |
|---|---|---|---|
| Admin | `admin/login.php` | `admin@store.com` | `Admin@123` |
| Customer | `auth/login.php` | register a new account on the site | (your choice, 8+ characters) |

- **Coupon:** `SAVE10` = 10% off orders of 50 JD or more (valid until 31 Dec 2027).
- **Simulated card:** `4242 4242 4242 4242`, any future date (MM/YY), any 3-digit CVC. No real payment happens, and card details are never saved.
- The seed products have no images. Add images from **Admin → Products → Edit** (main image and extra photos).

## How the cart works

- The product forms post the product ID, quantity and CSRF token. The browser requests JSON with Fetch. Without JavaScript, the same PHP handler redirects to the cart.
- PHP reads prices and stock from MariaDB. The cart_summary() function totals available units, checks the coupon and rounds amounts to two decimals. The browser displays the returned badge and cart HTML.
- Checkout accepts active customers only. It reads the cart again, checks the submitted total for changes and locks the cart inside a transaction. A conditional stock update must succeed for each product before the order can be committed.
- An admin status update must match the previous status before cancellation can restore stock. Both changes share a transaction.
- New Jordanian mobile numbers use +962 followed by the nine-digit mobile number. Registration and profile phones are optional. Shipping requires a valid number.

## Demo flow

1. Log in at **`admin/login.php`** as the admin → **Products** → add a product with a main image, then **Edit** it and upload 2 extra photos.
2. Log out, **register** a customer account and log in at the normal login page.
3. **Shop:** type in the search box (the results change while you type), filter by category or price, then add products to the cart.
4. **Cart:** try the current homepage coupon above its minimum. Reduce the quantity below the threshold and check that PHP removes the discount.
5. **My account:** add a shipping address.
6. **Checkout:** the saved address is already selected. Choose a payment method and place the order. The stock goes down (see **Admin → Products** or the dashboard).
7. Log in as the admin → **Orders** → open the order and move it to *Processing*, *Shipped*, then *Delivered*. The customer sees each new status in **My orders**. Click **Print invoice** for the invoice.
8. As the customer, open the product page again: now he can **write a review**, and the stars appear on the product card.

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
| SQL injection | Every query uses **PDO prepared statements** (`prepare` → `execute`), fixed values too. Sorting uses a fixed list of `ORDER BY` options, never text from the URL. |
| Passwords | `password_hash()` (bcrypt) and `password_verify()`. Changing the password needs the current password. |
| User enumeration | On both login pages, a wrong email and a wrong password show the **same message** ("Email or password is incorrect."). On the admin login page, a customer account gets that same message too. Blocked and role checks run only after the password is correct. |
| Sessions | `session_regenerate_id(true)` on login, logout and password change. The cookie is `httponly` and `SameSite=Lax`. |
| CSRF | A token on **every POST form**, checked with `hash_equals()` (`verify_csrf()`). Logout and every row button (delete, block, status) are POST forms too. |
| XSS | Everything printed on a page goes through `e()` (`htmlspecialchars`), also in the live-search results. |
| File uploads | The real type is read from the file content (`mime_content_type`), only JPEG/PNG/WebP, max 2 MB, and the file gets a random name (`random_bytes`) with its real extension. A gallery upload is all or nothing: if one photo is bad, none is saved. |
| Admin access | A separate admin login page, and `includes/auth_guard.php` at the top of every admin page: visitors go to the admin login, customers go to the home page. |
| Other people's data (IDOR) | The owner always comes from the **session**, never from the form: `WHERE id = ? AND user_id = ?` for orders, reviews and saved addresses. At checkout the form sends only the address **id**, and the server reads the text of **his** address. |
| Open redirect | After login the page goes to a fixed page or a value the server saved in the session, never to an address from the form or the URL. |
| Prices and stock | Prices are always read from the database, never from a form or the cart. Order lines keep the price at the time of purchase. Stock can't go below zero (`AND stock_qty >= ?` inside the checkout transaction). |
| Blocked customers | Checked again at checkout (the admin may block someone who is already logged in). |
| Fake reviews | Only a customer with a **delivered** order of that product can review it, one review per product (`UNIQUE (user_id, product_id)`). |
| Validation | In the browser (`required`, `min`/`max`, `pattern`) **and** again on the server. |

On a real HTTPS server, set `'secure' => true` in the session cookie settings in `includes/functions.php`.

## Database

10 InnoDB tables with primary keys, foreign keys and indexes: `users`, `categories`, `products`, `product_images`, `cart_items`, `coupons`, `orders`, `order_items`, `reviews`, `addresses`. The full schema and the sample data are in `database.sql`.

- A category with products can't be deleted (`ON DELETE RESTRICT`).
- Products are **soft deleted** (`deleted_at`), so old orders still show them.
- `cart_items` has a unique key on (`user_id`, `product_id`): one row per product per customer.
- `reviews` has a unique key on (`user_id`, `product_id`) and a `CHECK` for a rating from 1 to 5.
- `order_items.unit_price` is a snapshot of the price when the order was placed, and `orders` keeps a **copy** of the shipping address, so deleting a saved address never changes an old order.
- `product_images.sort_order` keeps the gallery photos in the order they were uploaded.

## Project structure

```
ecommerce-php/
├── config/
│   ├── db_config.php      # private database settings (ignored by Git)
│   ├── database.php       # PDO connection ($pdo)
│   └── constants.php      # site URL, paths, currency, upload rules, order statuses
├── includes/
│   ├── functions.php      # e(), redirect(), flash messages, CSRF, uploads, cart, coupon, reviews
│   ├── header.php / navbar.php / footer.php
│   ├── auth_guard.php     # admin-only pages
│   ├── admin_nav.php      # admin sidebar
│   ├── product_card.php   # one product card (home, shop, related products)
│   ├── cart_contents.php  # cart view for full-page and Fetch requests
│   └── shop_results.php   # the shop results (used by shop.php and by live search)
├── auth/                  # register.php, login.php, logout.php (customers)
├── admin/
│   ├── login.php          # admin login page
│   ├── index.php          # dashboard
│   ├── products.php       # products + gallery photos
│   ├── categories.php
│   ├── orders.php
│   ├── invoice.php        # printable invoice
│   ├── users.php          # customers (block / unblock)
│   └── coupons.php        # coupons (add, on/off, usage)
├── assets/
│   ├── css/style.css      # theme
│   └── js/                # cart.js, navbar-search.js, shop-live.js
├── index.php              # home page
├── shop.php               # catalog with live search, filters and pagination
├── product.php            # product details, gallery and reviews
├── cart.php               # cart and coupon
├── checkout.php           # order placement (transaction), saved addresses
├── orders.php             # customer order history
├── account.php            # profile, password, saved addresses
└── database.sql           # schema + sample data (admin account, products, coupon)
```

## Settings

Store settings are in `config/constants.php`: site name, currency (`JD`), products per page, low-stock limit, upload size and image types.
