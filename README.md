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
├── .htaccess                   # Server security rules (blocks hidden/sensitive paths)
├── .env.example                # Sample config keys (no real secrets)
├── README.md                   # Project overview, setup, and security notes
├── database/
│   ├── schema.sql              # Table definitions (products, variants, orders, items)
│   └── store.sqlite            # Local SQLite DB file (keep outside public/)
├── src/
│   ├── db.php                  # PDO connection (SQLite/MySQL) + error settings
│   ├── csrf.php                # CSRF token generation and verification helpers
│   ├── security.php            # Output escaping, session cookie setup, upload checks
│   └── pricing.php             # Server-side price & total calculation
├── public/                     # Web document root
│   ├── .htaccess               # Disables script execution inside uploads/
│   ├── index.php               # Home & catalog grid
│   ├── product.php             # Product detail + customizer UI
│   ├── cart.php                # Cart items, quantities, and removal
│   ├── checkout.php            # Checkout form & order confirmation
│   ├── api/
│   │   ├── upload_design.php   # Validates & saves uploaded artwork files
│   │   ├── cart_action.php     # Adds/updates/removes cart items in $_SESSION
│   │   └── save_order.php      # Recalculates price & persists order to DB
│   ├── assets/
│   │   ├── js/
│   │   │   ├── customizer.js   # Live text/image mockup preview (uses textContent)
│   │   │   └── cart.js         # Client UI helpers & fetch calls to api/
│   │   └── mockups/            # Blank apparel/merch templates (PNG/WebP)
│   └── uploads/                # Customer artwork storage (renamed random files)
└── tests/                      # Optional manual/smoke test notes or SQL seed scripts
```
