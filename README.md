# WebProgramming-FP / CustomMerch

Custom goods website where users can attach custom images and text on products, apply discount coupons, view prices in their local currency, and pay via Cash on Delivery or Midtrans Sandbox.

**Stack:** PHP 8.1+, SQLite (PDO), HTML5, Tailwind CSS, Vanilla JavaScript.

---

## Team & Responsibilities
| Name | NRP | GitHub | Responsibilities |
| --- | --- | --- | --- |
| Renato Kiran Arisandi (Kyan) | 5025251015 | [@kyan2467](https://github.com/kyan2467) | Database schema & connection (database/schema.sql, database/create_admin.php, src/db.php), authentication & login/register (src/auth.php, public/login.php, public/register.php, public/api/auth.php), CSRF & security (src/csrf.php, src/security.php, .htaccess, public/.htaccess, public/uploads/.htaccess), pricing & external geolocation currency API (src/pricing.php, public/api/location.php), discount coupons CRUD (public/api/coupons.php, public/admin/coupons.php), and backend tests (	ests/test_backend.php) |
| Lina Fatima Azzahra Badr | 5025251168 | [@odie-prog](https://github.com/odie-prog) | Storefront & product customizer frontend (public/index.php, public/product.php, public/orders.php, public/assets/js/customizer.js, public/assets/mockups/), product reviews CRUD, quotes API for custom text suggestions, Midtrans Sandbox payment implementation (src/midtrans.php, public/api/midtrans_notify.php) |
| Nisha | 5999261087 | [@nishagiri297](https://github.com/nishagiri297) | Shopping cart, design upload & checkout (public/cart.php, public/checkout.php, public/assets/js/cart.js, public/api/cart_action.php, public/api/upload_design.php, public/api/save_order.php), admin products & orders CRUD (public/admin/index.php, public/admin/products.php, public/api/admin_action.php), and live exchange rates API (public/api/exchange_rates.php) |

---

## Requirements Implemented

### User Management (Login & Role)
- **Relational Table:** `users` (`id`, `name`, `email`, `password_hash`, `role` constrained to `'customer'` or `'admin'`, `created_at`) in `database/schema.sql`.
- **Auth & Role Guards:** `register_user()`, `attempt_login()`, `require_login()`, `require_admin()` in `src/auth.php`; login/register UI in `public/login.php` and `public/register.php`; API in `public/api/auth.php`; CLI admin seeder in `database/create_admin.php`.

### Features worked on by each member

| Member | 1. CRUD Relational Tables | 2. Read External API | 3. Secure API | 4. Security Hardening |
| --- | --- | --- | --- | --- |
| **Renato Kiran Arisandi (Kyan)** | **Coupons ↔ Orders (`coupons`, `orders.coupon_id`)**: Full CRUD via `public/admin/coupons.php` & `public/api/coupons.php`, plus atomic `redeem_coupon()` incrementing `used_count`. | **IP Geolocation (`https://ipwho.is/`)**: `fetch_location_from_external_api()` in `src/pricing.php` & `public/api/location.php` with TLS verification, 2s timeout, session cache, and fallbacks. | `public/api/coupons.php` & `public/api/location.php` enforce HTTP methods, `require_login()` / `require_admin()`, CSRF tokens (`verify_csrf()`), and `read_json_body()` 1 MB limits. | PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), `password_hash()`, `session_regenerate_id(true)`, `HttpOnly` + `SameSite=Lax` cookies, 30-min idle TTL, 5-fail/60s login rate limiter (`429`), CSP headers, and `.htaccess` blocking `src/` & `database/`. |
| **Lina Fatima Azzahra Badr** | **Orders Payment Tracking (`orders`)**: Updates `payment_method`, `payment_status`, `midtrans_order_id`, `midtrans_redirect_url`, and `status` across `public/checkout.php`, `public/orders.php`, and `public/admin/index.php`. | **Midtrans Sandbox Snap & Status API**: Creates Snap transactions (`app.sandbox.midtrans.com/snap/v1/transactions`) and polls status (`/snap/v1/transactions/{token}/status`) in `src/midtrans.php`. | `public/api/midtrans_notify.php` validates JSON payloads, verifies SHA-512 `signature_key` with `hash_equals()`, verifies `gross_amount`, and checks Snap `redirect_url` origin. | Server key stored in `.env` (gitignored & blocked by `.htaccess`), strict cURL TLS verification (`SSL_VERIFYPEER` / `SSL_VERIFYHOST`), XSS-safe `textContent` preview in `customizer.js`, and HTML output escaping. |
| **Nisha** | **Products ↔ Variants & Orders ↔ Items**: Full CRUD on `products` & `product_variants` (`public/admin/product.php`, `public/api/admin_action.php`), plus transactional `orders` / `order_items` creation (`public/api/save_order.php`). | **Exchange Rates (`https://api.frankfurter.dev/v2/rates`)**: Live currency rates in `public/api/exchange_rates.php` with cURL, 5s timeout, 6-hour file cache, and strict code/rate validation. | `public/api/cart_action.php`, `public/api/upload_design.php`, `public/api/save_order.php`, and `public/api/admin_action.php` enforce method checks, login/admin auth, CSRF, and DB-authoritative pricing. | Real MIME/image verification (`finfo` + `getimagesize()`), 2 MB cap, random hex filenames, PHP/script execution disabled in `public/uploads/.htaccess`, and foreign-key delete guards on ordered items. |

---

## Project structure

```text
custom-merch-store/
├── .htaccess                   # Server security rules (blocks direct access to src/, database/, tests/, .env, .sqlite)
├── .env                        # Local secrets (gitignored, blocked by .htaccess; holds MIDTRANS_SERVER_KEY)
├── .env.example                # Sample config keys (DB_PATH, MIDTRANS_SERVER_KEY; no real secrets)
├── .gitignore                  # Ignores .env, SQLite DB/WAL files, and user uploads
├── README.md                   # Project overview, setup instructions, and security notes
├── database/
│   ├── create_admin.php        # CLI helper to seed an admin user
│   ├── schema.sql              # Table definitions (users, products, product_variants, coupons, orders, order_items)
│   └── store.sqlite            # Local SQLite DB file (kept outside public/)
├── src/
│   ├── db.php                  # PDO connection (SQLite), auto-schema init & order payment column migrations
│   ├── auth.php                # Session init, login/logout/register helpers, and role guards (customer/admin)
│   ├── csrf.php                # CSRF token generation and hash_equals() verification helpers
│   ├── security.php            # Output escaping, secure session cookies, login rate limiting, and CSP headers
│   ├── pricing.php             # Server-side price, coupon validation/redemption, and location-based currency
│   ├── midtrans.php            # Midtrans Snap transaction creation, status sync, and SHA-512 signature verification
│   └── ui.php                  # Shared theme head (Google Font McLaren, Tailwind config, palette, container widths)
├── public/                     # Web document root
│   ├── .htaccess               # Disables script execution inside uploads/ + security headers
│   ├── index.php               # Storefront home & catalog grid
│   ├── login.php               # Login form page (and logout action handler)
│   ├── register.php            # Customer sign-up page
│   ├── product.php             # Product detail + variant mockup switcher + adaptive print-area customizer UI
│   ├── cart.php                # Cart items, quantities, removal, and converted currency preview
│   ├── checkout.php            # Checkout form (coupon input + COD/Midtrans choice) & payment confirmation
│   ├── orders.php              # Logged-in customer order history, coupon cut-off, & Midtrans payment status sync
│   ├── admin/
│   │   ├── index.php           # Admin dashboard (orders, Midtrans payment sync, fulfillment status updates)
│   │   ├── product.php         # Admin product & variant management (CRUD + variant mockup paths)
│   │   └── coupons.php         # Admin discount coupon management UI (CRUD)
│   ├── api/
│   │   ├── auth.php            # Login, register, and logout (3s HTML redirect on form logout, JSON for API)
│   │   ├── upload_design.php   # Validates MIME/bytes & saves renamed artwork files
│   │   ├── cart_action.php     # Adds/updates/removes customized items in $_SESSION['cart']
│   │   ├── coupons.php         # Coupon preview (GET) & admin CRUD REST API
│   │   ├── exchange_rates.php  # External exchange rate API (frankfurter.dev) with 6h cache
│   │   ├── location.php        # External IP geolocation API (ipwho.is) & currency preference endpoint
│   │   ├── save_order.php      # Verifies CSRF, recalculates prices, redeems coupons, starts Midtrans Snap, saves order
│   │   ├── midtrans_notify.php # Midtrans HTTP webhook handler (SHA-512 signature & gross_amount verification)
│   │   └── admin_action.php    # Admin-only endpoints (order status + product/variant CRUD)
│   ├── assets/
│   │   ├── css/
│   │   │   └── theme.css       # Global McLaren font, palette CSS variables, input focus, and root font scale
│   │   ├── js/
│   │   │   ├── customizer.js   # Live text/artwork preview, variant mockup switching, & per-mockup print-area box
│   │   │   └── cart.js         # Cart quantity/removal fetch calls & live currency conversion UI
│   │   └── mockups/            # Blank apparel/merch templates (PNG/JPG: t-shirt, hoodie, totebag, mug)
│   └── uploads/                # Customer artwork storage (renamed random filenames + .htaccess protection)
└── tests/
    └── test_backend.php        # Backend automated test suite (DB, auth, CSRF, rate limit, pricing, coupons, Midtrans)
```

---

## Setup & Testing

```bash
# 1. Configure environment (copy .env.example to .env and set MIDTRANS_SERVER_KEY)
copy .env.example .env

# 2. Run the backend tests (106 assertions)
php tests/test_backend.php

# 3. Create an admin account (public sign-up only creates customers)
php database/create_admin.php "[Admin Name]" admin@example.com "[StrongPassword123]"

# 4. Run the site (PHP 8.1+ with pdo_sqlite, curl, and fileinfo)
php -S localhost:8000 -t public
```

The SQLite database and tables (with sample products and coupons) are created automatically on first run from `database/schema.sql`.


### Reference of Key Modules

| Piece | Where |
| --- | --- |
| `db()` returns PDO + auto-migration | `src/db.php` |
| `current_user()`, `require_login()`, `require_admin()` | `src/auth.php` |
| CSRF token in `$_SESSION['csrf_token']` | `src/csrf.php` |
| Prices (whole IDR), coupons, & IP geolocation | `src/pricing.php` |
| Midtrans Snap payment, status sync, & webhook verification | `src/midtrans.php`, `public/api/midtrans_notify.php` |
| Coupons CRUD API (admin) & preview (customer) | `public/api/coupons.php`, `public/admin/coupons.php` |
| Location & exchange rate APIs | `public/api/location.php`, `public/api/exchange_rates.php` |

**Using a coupon at checkout** (inside the same transaction that inserts the order):

```php
require_once __DIR__ . '/../../src/pricing.php';
$r = redeem_coupon($code, $subtotalIdr, $db);   // also adds +1 to used_count
if ($r['ok']) { /* orders.coupon_id = $r['coupon_id']; orders.discount_amount = $r['discount_idr']; total = $r['final_total_idr'] */ }
```
