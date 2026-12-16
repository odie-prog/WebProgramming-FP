-- Custom Merch Store SQLite Schema
-- Prices are stored as whole numbers in Indonesian Rupiah (IDR).

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE COLLATE NOCASE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'customer' CHECK (role IN ('customer', 'admin')),
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    image TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS product_variants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    price INTEGER NOT NULL CHECK (price >= 0),
    image TEXT NOT NULL DEFAULT '',
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS coupons (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE COLLATE NOCASE,
    description TEXT NOT NULL DEFAULT '',
    discount_type TEXT NOT NULL CHECK (discount_type IN ('percent', 'fixed')),
    discount_value INTEGER NOT NULL CHECK (discount_value > 0),
    min_order INTEGER NOT NULL DEFAULT 0 CHECK (min_order >= 0),
    max_uses INTEGER DEFAULT NULL CHECK (max_uses IS NULL OR max_uses > 0),
    used_count INTEGER NOT NULL DEFAULT 0 CHECK (used_count >= 0),
    expires_at TEXT DEFAULT NULL,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_by INTEGER DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    customer_name TEXT NOT NULL,
    phone TEXT NOT NULL,
    address TEXT NOT NULL,
    total INTEGER NOT NULL CHECK (total >= 0),
    status TEXT NOT NULL DEFAULT 'pending',
    payment_method TEXT NOT NULL DEFAULT 'cod' CHECK (payment_method IN ('cod', 'midtrans')),
    payment_status TEXT NOT NULL DEFAULT 'unpaid',
    midtrans_order_id TEXT DEFAULT NULL,
    midtrans_redirect_url TEXT DEFAULT NULL,
    coupon_id INTEGER DEFAULT NULL,
    discount_amount INTEGER NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    variant_id INTEGER NOT NULL,
    qty INTEGER NOT NULL CHECK (qty >= 1),
    unit_price INTEGER NOT NULL CHECK (unit_price >= 0),
    custom_text TEXT NOT NULL DEFAULT '',
    design_path TEXT NOT NULL DEFAULT '',
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_product_variants_product_id ON product_variants(product_id);
CREATE INDEX IF NOT EXISTS idx_orders_user_id ON orders(user_id);
CREATE INDEX IF NOT EXISTS idx_orders_coupon_id ON orders(coupon_id);
CREATE INDEX IF NOT EXISTS idx_order_items_order_id ON order_items(order_id);

-- Seed sample catalog (idempotent: only inserts if IDs do not already exist)
INSERT OR IGNORE INTO products (id, name, description, image) VALUES
    (1, 'Custom Classic T-Shirt', 'Soft 100% combed cotton tee ready for your custom artwork and text.', 'assets/mockups/t-shirt.png'),
    (2, 'Custom Heavyweight Hoodie', 'Warm fleece hoodie with front chest print area for custom designs.', 'assets/mockups/hoodie.jpg'),
    (3, 'Custom Canvas Tote Bag', 'Durable everyday canvas tote bag with full-color custom printing.', 'assets/mockups/totebag.png'),
    (4, 'Custom Ceramic Mug', '11oz glossy ceramic mug personalized with your image or message.', 'assets/mockups/mug.jpg');

INSERT OR IGNORE INTO product_variants (id, product_id, name, price, image) VALUES
    (1, 1, 'White / S', 95000, ''),
    (2, 1, 'White / M', 95000, ''),
    (3, 1, 'White / L', 100000, ''),
    (4, 1, 'Black / M', 105000, 'assets/mockups/t-shirt_black.png'),
    (5, 1, 'Black / L', 110000, 'assets/mockups/t-shirt_black.png'),
    (6, 2, 'Black / M', 245000, 'assets/mockups/hoodie_black.jpg'),
    (7, 2, 'Black / L', 255000, 'assets/mockups/hoodie_black.jpg'),
    (8, 2, 'Heather Gray / L', 255000, 'assets/mockups/hoodie_grey.jpg'),
    (9, 3, 'Natural Canvas', 65000, ''),
    (10, 4, 'White 11oz', 55000, '');

INSERT OR IGNORE INTO coupons (id, code, description, discount_type, discount_value, min_order, max_uses, is_active) VALUES
    (1, 'WELCOME10', '10% off your first custom merch order', 'percent', 10, 50000, 100, 1),
    (2, 'MERCH20K', 'Rp 20.000 off orders Rp 100.000 or more', 'fixed', 20000, 100000, 50, 1);
