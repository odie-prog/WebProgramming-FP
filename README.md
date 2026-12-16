# WebProgramming-FP
| Name | NRP | GitHub | Responsibilities |
| --- | --- | --- | --- |
| Renato Kiran Arisandi (Kyan) | 5025251015 | [@kyan2467](https://github.com/kyan2467) | Database schema & connection (database/schema.sql, database/create_admin.php, src/db.php), authentication & login/register (src/auth.php, public/login.php, public/register.php, public/api/auth.php), CSRF & security (src/csrf.php, src/security.php, .htaccess, public/.htaccess, public/uploads/.htaccess), pricing & external geolocation currency API (src/pricing.php, public/api/location.php), discount coupons CRUD (public/api/coupons.php, public/admin/coupons.php), and backend tests (	ests/test_backend.php) |
| Lina Fatima Azzahra Badr | 5025251168 | [@odie-prog](https://github.com/odie-prog) | Storefront & product customizer frontend (public/index.php, public/product.php, public/orders.php, public/assets/js/customizer.js, public/assets/mockups/), product reviews CRUD, and quotes API for custom text suggestions |
| Nisha | 5999261087 | [@nishagiri297](https://github.com/nishagiri297) | Shopping cart, design upload & checkout (public/cart.php, public/checkout.php, public/assets/js/cart.js, public/api/cart_action.php, public/api/upload_design.php, public/api/save_order.php), admin products & orders CRUD (public/admin/index.php, public/admin/products.php, public/api/admin_action.php), and live exchange rates API (public/api/exchange_rates.php) |

Custom goods website where users can attach custom images and text on products. The website takes payment and adjusts currency based on the user's location. This project implements HTML5, Tailwind CSS, Javascript, PHP, and SQLite.

## Project structure
```
custom-merch-store/
├── .htaccess                   # Server security rules (blocks direct access to src/ & database/)
├── .env.example                # Sample config keys (no real secrets)
├── README.md                   # Project overview, setup instructions, and security notes
├── database/
│   ├── schema.sql              # Table definitions (users, products, variants, orders, order_items)
│   └── store.sqlite            # Local SQLite DB file (kept outside public/)
├── src/
│   ├── db.php                  # PDO connection (SQLite/MySQL) + safe error settings
│   ├── auth.php                # Session init, login/logout helpers, and role guards (customer/admin)
│   ├── csrf.php                # CSRF token generation and hash_equals() verification helpers
│   ├── security.php            # Output escaping, secure cookie flags, and upload validation
│   └── pricing.php             # Server-side price & order total calculation from DB
├── public/                     # Web document root
│   ├── .htaccess               # Disables script execution inside uploads/ + security headers
│   ├── index.php               # Storefront home & catalog grid
│   ├── login.php               # Login form page (and logout action handler)
│   ├── register.php            # Customer sign-up page
│   ├── product.php             # Product detail + live customizer UI
│   ├── cart.php                # Cart items, quantities, and removal
│   ├── checkout.php            # Checkout form & order confirmation
│   ├── orders.php              # Logged-in customer order history & status view
│   ├── admin/
│   │   ├── index.php           # Admin dashboard (incoming orders & fulfillment status)
│   │   └── products.php        # Admin product & variant management (CRUD)
│   ├── api/
│   │   ├── auth.php            # POST login, register, and logout (session_regenerate_id / destroy)
│   │   ├── upload_design.php   # Validates MIME/bytes & saves renamed artwork files
│   │   ├── cart_action.php     # Adds/updates/removes customized items in $_SESSION['cart']
│   │   ├── save_order.php      # Verifies CSRF, recalculates prices, and persists order to DB
│   │   └── admin_action.php    # Admin-only endpoints (product CRUD & order status updates)
│   ├── assets/
│   │   ├── js/
│   │   │   ├── customizer.js   # Live text/image mockup preview (uses textContent for XSS safety)
│   │   │   └── cart.js         # Client UI helpers & fetch calls to public/api/
│   │   └── mockups/            # Blank apparel/merch templates (PNG/WebP)
│   └── uploads/                # Customer artwork storage (renamed random filenames)
└── tests/                      # Manual/smoke test checklist & SQL seed scripts
```

## Backend setup (database, auth, security, coupons, location)

```bash
# 1. Run the site (PHP 8.1+ with pdo_sqlite and fileinfo)
php -S localhost:8000 -t public

# 2. Create an admin account (public sign-up only creates customers)
php database/create_admin.php "Admin Name" admin@example.com "StrongPassword123"

# 3. Run the backend tests
php tests/test_backend.php
```

The SQLite database and tables (with sample products and coupons) are created automatically on first run from `database/schema.sql`.

| Piece | Where |
|---|---|
| `db()` returns PDO | `src/db.php` |
| `current_user()`, `require_login()`, `require_admin()` | `src/auth.php` |
| CSRF token in `$_SESSION['csrf_token']` | `src/csrf.php` |
| Prices (whole Rupiah) + currency by location | `src/pricing.php` |
| Coupons CRUD API (admin) + preview (customer) | `public/api/coupons.php`, `public/admin/coupons.php` |
| Location API (reads external `ipwho.is`) | `public/api/location.php` |

**Using a coupon at checkout** (inside the same transaction that inserts the order):

```php
require_once __DIR__ . '/../../src/pricing.php';
$r = redeem_coupon($code, $subtotalIdr, $db);   // also adds +1 to used_count
if ($r['ok']) { /* orders.coupon_id = $r['coupon_id']; orders.discount_amount = $r['discount_idr']; total = $r['final_total_idr'] */ }
```
