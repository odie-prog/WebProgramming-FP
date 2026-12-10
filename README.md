# WebProgramming-FP
| Name | NRP |
|--- | --- |
| Renato Kiran Arisandi | 5025251015 |
| Lina Fatima Azzahra Badr | 5025251168 |
| Nisha | 5999261087 |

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
