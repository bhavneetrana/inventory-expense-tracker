-- =====================================================================
-- ONE-FILE IMPORT FOR WEB HOSTING (InfinityFree, cPanel, etc.)
-- ---------------------------------------------------------------------
-- Free hosts create the database for you and don't allow CREATE DATABASE,
-- so this file only creates the tables and adds the demo data.
--
-- How to use: open phpMyAdmin from your hosting panel, click your database
-- on the left, then Import -> choose this file -> Go.
--
-- (For your own computer, use schema.sql and sample_data.sql instead.)
-- =====================================================================



-- ---------------------------------------------------------------------
-- 1) users : one row per person who can log in
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,          -- unique number MySQL generates for each user
  name          VARCHAR(100) NOT NULL,                         -- display name shown in the navbar
  email         VARCHAR(190) NOT NULL,                         -- used to log in (190 keeps the unique index within InnoDB limits)
  password_hash VARCHAR(255) NOT NULL,                         -- output of PHP password_hash(); the real password is never stored
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,-- filled in automatically when the row is inserted
  PRIMARY KEY (id),                                            -- id identifies the row
  UNIQUE KEY uq_users_email (email)                            -- two accounts can never share one email
) ENGINE=InnoDB;                                               -- InnoDB supports foreign keys and transactions


-- ---------------------------------------------------------------------
-- 2) categories : labels for products ("Electronics") and expenses ("Rent")
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,                            -- owner: every user has their own categories
  name       VARCHAR(100) NOT NULL,                            -- the label itself
  type       ENUM('product','expense') NOT NULL,               -- which part of the app the category belongs to
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categories_name (user_id, type, name),         -- no duplicate names inside the same user + type
  CONSTRAINT fk_categories_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE                    -- deleting a user deletes their categories too
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 3) products : the inventory items
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED  NOT NULL,                        -- owner of the product
  category_id   INT UNSIGNED  NULL,                            -- optional category (NULL = uncategorised)
  name          VARCHAR(150)  NOT NULL,                        -- product name
  sku           VARCHAR(60)   NOT NULL,                        -- Stock Keeping Unit: your own short product code
  description   TEXT          NULL,                            -- optional longer notes
  quantity      INT           NOT NULL DEFAULT 0,              -- units in stock right now (changed only through stock movements)
  unit_cost     DECIMAL(12,2) NOT NULL DEFAULT 0.00,           -- what one unit costs you (DECIMAL avoids float rounding errors)
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,           -- what you sell one unit for
  reorder_level INT UNSIGNED  NOT NULL DEFAULT 5,              -- at or below this quantity the item counts as "low stock"
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,                   -- MySQL refreshes this on every UPDATE
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_sku (user_id, sku),                   -- a SKU is unique within one user's inventory
  KEY idx_products_category (category_id),                     -- speeds up "products in category X"
  CONSTRAINT fk_products_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id)
    REFERENCES categories (id) ON DELETE SET NULL              -- deleting a category keeps the product, just uncategorised
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 4) stock_movements : every stock-in / stock-out, so quantity has a history
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_movements (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,                           -- which product moved
  type        ENUM('in','out') NOT NULL,                       -- in = received/purchased, out = sold/used/damaged
  quantity    INT UNSIGNED NOT NULL,                           -- how many units moved (always positive)
  note        VARCHAR(255) NULL,                               -- e.g. "Invoice #42" or "Sold to walk-in customer"
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,    -- when the movement happened
  PRIMARY KEY (id),
  KEY idx_movements_product (product_id),
  KEY idx_movements_user_date (user_id, created_at),           -- speeds up reports filtered by date
  CONSTRAINT fk_movements_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_movements_product FOREIGN KEY (product_id)
    REFERENCES products (id) ON DELETE CASCADE                 -- deleting a product removes its history too
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 5) expenses : money going out of the business
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS expenses (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED  NOT NULL,
  category_id    INT UNSIGNED  NULL,                           -- optional expense category
  title          VARCHAR(150)  NOT NULL,                       -- short description, e.g. "Shop rent - March"
  amount         DECIMAL(12,2) NOT NULL,                       -- how much was spent
  expense_date   DATE          NOT NULL,                       -- the day the money was spent
  payment_method ENUM('cash','card','upi','bank_transfer','other')
                 NOT NULL DEFAULT 'cash',                      -- how it was paid
  notes          TEXT          NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_expenses_user_date (user_id, expense_date),          -- most queries filter by user + date range
  KEY idx_expenses_category (category_id),
  CONSTRAINT fk_expenses_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_expenses_category FOREIGN KEY (category_id)
    REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 6) login_attempts : failed logins, used to slow down password guessing
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email        VARCHAR(190) NOT NULL,                          -- the email that was typed
  ip_address   VARCHAR(45)  NOT NULL,                          -- 45 chars fits IPv6 addresses
  attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempts_email (email, attempted_at),
  KEY idx_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- 7) sessions : logins kept in the database (only used when SESSION_DRIVER=database, e.g. on Vercel)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
  id         VARCHAR(128) NOT NULL,                            -- the session id from the visitor's cookie
  data       MEDIUMTEXT   NOT NULL,                            -- PHP's serialized $_SESSION array
  updated_at INT UNSIGNED NOT NULL,                            -- last activity (Unix time), used to expire old sessions
  PRIMARY KEY (id),
  KEY idx_sessions_updated (updated_at)
) ENGINE=InnoDB;


-- =====================================================================
-- OPTIONAL demo data
-- ---------------------------------------------------------------------
-- Creates a ready-to-explore account so the dashboard and reports have
-- something to show:
--     email:    demo@example.com
--     password: demo1234
--
-- Import it AFTER schema.sql. Dates are relative to today (CURDATE/NOW),
-- so the charts always show the last six months.
-- Re-running it is safe: it deletes the old demo account first.
-- =====================================================================


-- Remove an earlier demo account. ON DELETE CASCADE removes its categories,
-- products, stock movements and expenses too.
DELETE FROM users WHERE email = 'demo@example.com';

-- The hash below is password_hash('demo1234', PASSWORD_DEFAULT).
INSERT INTO users (name, email, password_hash)
VALUES ('Demo User', 'demo@example.com', '$2y$10$JWlX..z/7k45LP0uZFIl..rjpTTNlyxvvNLJGCnf8mQHhvzHbtvnW');

-- Remember the new user's id in a MySQL session variable.
SET @uid = LAST_INSERT_ID();

-- ---------------------------------------------------------------------
-- Categories
-- ---------------------------------------------------------------------
INSERT INTO categories (user_id, name, type) VALUES
  (@uid, 'Electronics', 'product'),
  (@uid, 'Groceries',   'product'),
  (@uid, 'Stationery',  'product'),
  (@uid, 'Clothing',    'product'),
  (@uid, 'Rent',        'expense'),
  (@uid, 'Utilities',   'expense'),
  (@uid, 'Salaries',    'expense'),
  (@uid, 'Supplies',    'expense'),
  (@uid, 'Transport',   'expense'),
  (@uid, 'Marketing',   'expense'),
  (@uid, 'Other',       'expense');

-- ---------------------------------------------------------------------
-- Products (quantity starts at 0 and is calculated from the movements below)
-- The derived table "d" lists the products; the JOIN finds each category id by name.
-- ---------------------------------------------------------------------
INSERT INTO products (user_id, category_id, name, sku, quantity, unit_cost, selling_price, reorder_level)
SELECT @uid, c.id, d.name, d.sku, 0, d.cost, d.price, d.reorder
FROM (
            SELECT 'Electronics' AS cat, 'USB-C Charger 20W'      AS name, 'ELE-CHG-20W'  AS sku, 450.00 AS cost, 699.00 AS price, 5 AS reorder
  UNION ALL SELECT 'Electronics', 'Wireless Mouse',          'ELE-MSE-01',   380.00,  599.00,  6
  UNION ALL SELECT 'Electronics', 'Bluetooth Earbuds',       'ELE-EAR-02',   900.00, 1499.00,  4
  UNION ALL SELECT 'Electronics', 'HDMI Cable 1.5m',         'ELE-HDMI-15',  120.00,  249.00,  5
  UNION ALL SELECT 'Groceries',   'Basmati Rice 5kg',        'GRO-RICE-5',   520.00,  650.00,  8
  UNION ALL SELECT 'Groceries',   'Assam Tea 500g',          'GRO-TEA-500',  180.00,  240.00, 10
  UNION ALL SELECT 'Groceries',   'Sunflower Oil 1L',        'GRO-OIL-1L',   140.00,  175.00, 10
  UNION ALL SELECT 'Stationery',  'A4 Paper Ream (500)',     'STA-A4-500',   230.00,  320.00, 10
  UNION ALL SELECT 'Stationery',  'Blue Ball Pens (10 pack)','STA-PEN-BL10',  45.00,   80.00, 15
  UNION ALL SELECT 'Stationery',  'Spiral Notebook 200pg',   'STA-NB-200',    60.00,   99.00, 10
  UNION ALL SELECT 'Clothing',    'Cotton T-Shirt (M)',      'CLO-TS-M',     210.00,  399.00,  6
  UNION ALL SELECT '',            'Gift Wrap Roll',          'MISC-WRAP',     35.00,   60.00,  5
) AS d
LEFT JOIN categories c ON c.user_id = @uid AND c.type = 'product' AND c.name = d.cat;

-- ---------------------------------------------------------------------
-- Stock movements (days = how many days ago it happened)
-- ---------------------------------------------------------------------
INSERT INTO stock_movements (user_id, product_id, type, quantity, note, created_at)
SELECT @uid, p.id, m.type, m.qty, m.note, NOW() - INTERVAL m.days DAY
FROM (
            SELECT 'ELE-CHG-20W' AS sku, 'in' AS type, 30 AS qty, 'Opening stock' AS note, 170 AS days
  UNION ALL SELECT 'ELE-CHG-20W', 'out',  6, 'Counter sales',         140
  UNION ALL SELECT 'ELE-CHG-20W', 'out',  5, 'Counter sales',          95
  UNION ALL SELECT 'ELE-CHG-20W', 'in',  10, 'Supplier invoice #218',  80
  UNION ALL SELECT 'ELE-CHG-20W', 'out',  7, 'Bulk order - school',    40
  UNION ALL SELECT 'ELE-CHG-20W', 'out',  4, 'Counter sales',           6
  UNION ALL SELECT 'ELE-MSE-01',  'in',  20, 'Opening stock',         170
  UNION ALL SELECT 'ELE-MSE-01',  'out',  8, 'Counter sales',         120
  UNION ALL SELECT 'ELE-MSE-01',  'out',  5, 'Counter sales',          60
  UNION ALL SELECT 'ELE-MSE-01',  'out',  3, 'Online order',           10
  UNION ALL SELECT 'ELE-EAR-02',  'in',  15, 'Opening stock',         150
  UNION ALL SELECT 'ELE-EAR-02',  'out',  4, 'Counter sales',          90
  UNION ALL SELECT 'ELE-EAR-02',  'in',   6, 'Supplier invoice #241',  45
  UNION ALL SELECT 'ELE-EAR-02',  'out',  5, 'Diwali sale',            12
  UNION ALL SELECT 'ELE-HDMI-15', 'in',  25, 'Opening stock',         165
  UNION ALL SELECT 'ELE-HDMI-15', 'out', 10, 'Office order',          100
  UNION ALL SELECT 'ELE-HDMI-15', 'out',  9, 'Counter sales',          50
  UNION ALL SELECT 'ELE-HDMI-15', 'out',  6, 'Counter sales',           4
  UNION ALL SELECT 'GRO-RICE-5',  'in',  40, 'Opening stock',         160
  UNION ALL SELECT 'GRO-RICE-5',  'out', 12, 'Counter sales',         110
  UNION ALL SELECT 'GRO-RICE-5',  'in',  20, 'Wholesale market',       70
  UNION ALL SELECT 'GRO-RICE-5',  'out', 15, 'Counter sales',          30
  UNION ALL SELECT 'GRO-RICE-5',  'out',  8, 'Counter sales',           2
  UNION ALL SELECT 'GRO-TEA-500', 'in',  50, 'Opening stock',         155
  UNION ALL SELECT 'GRO-TEA-500', 'out', 14, 'Counter sales',         100
  UNION ALL SELECT 'GRO-TEA-500', 'out',  6, 'Counter sales',          20
  UNION ALL SELECT 'GRO-OIL-1L',  'in',  30, 'Opening stock',         140
  UNION ALL SELECT 'GRO-OIL-1L',  'out', 12, 'Counter sales',          85
  UNION ALL SELECT 'GRO-OIL-1L',  'out', 11, 'Counter sales',          15
  UNION ALL SELECT 'STA-A4-500',  'in',  60, 'Opening stock',         168
  UNION ALL SELECT 'STA-A4-500',  'out', 10, 'Office order',          120
  UNION ALL SELECT 'STA-A4-500',  'out',  6, 'Counter sales',          60
  UNION ALL SELECT 'STA-A4-500',  'out',  4, 'Counter sales',           8
  UNION ALL SELECT 'STA-PEN-BL10','in',  80, 'Opening stock',         160
  UNION ALL SELECT 'STA-PEN-BL10','out', 15, 'School order',           90
  UNION ALL SELECT 'STA-PEN-BL10','out', 10, 'Counter sales',          25
  UNION ALL SELECT 'STA-NB-200',  'in',  30, 'Opening stock',         150
  UNION ALL SELECT 'STA-NB-200',  'out', 12, 'School order',          100
  UNION ALL SELECT 'STA-NB-200',  'out', 15, 'Exam season sales',      35
  UNION ALL SELECT 'CLO-TS-M',    'in',  30, 'Opening stock',         130
  UNION ALL SELECT 'CLO-TS-M',    'out',  5, 'Counter sales',          70
  UNION ALL SELECT 'CLO-TS-M',    'out',  3, 'Counter sales',           3
  UNION ALL SELECT 'MISC-WRAP',   'in',  20, 'Opening stock',         120
  UNION ALL SELECT 'MISC-WRAP',   'out',  5, 'Counter sales',           1
) AS m
JOIN products p ON p.user_id = @uid AND p.sku = m.sku;

-- Set each product's quantity = total in - total out, so it always matches its history.
UPDATE products p
SET p.quantity = (
  SELECT COALESCE(SUM(CASE WHEN m.type = 'in' THEN m.quantity ELSE -m.quantity END), 0)
  FROM stock_movements m
  WHERE m.product_id = p.id
)
WHERE p.user_id = @uid;

-- ---------------------------------------------------------------------
-- Expenses over the last ~6 months
-- ---------------------------------------------------------------------
INSERT INTO expenses (user_id, category_id, title, amount, expense_date, payment_method)
SELECT @uid, c.id, x.title, x.amount, CURDATE() - INTERVAL x.days DAY, x.method
FROM (
            SELECT 'Rent' AS cat, 'Shop rent' AS title, 15000.00 AS amount, 2 AS days, 'bank_transfer' AS method
  UNION ALL SELECT 'Rent',      'Shop rent',              15000.00,  32, 'bank_transfer'
  UNION ALL SELECT 'Rent',      'Shop rent',              15000.00,  62, 'bank_transfer'
  UNION ALL SELECT 'Rent',      'Shop rent',              15000.00,  93, 'bank_transfer'
  UNION ALL SELECT 'Rent',      'Shop rent',              15000.00, 123, 'bank_transfer'
  UNION ALL SELECT 'Rent',      'Shop rent',              15000.00, 154, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           22000.00,   1, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           22000.00,  31, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           22000.00,  61, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           22000.00,  92, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           20000.00, 122, 'bank_transfer'
  UNION ALL SELECT 'Salaries',  'Staff salary',           20000.00, 153, 'bank_transfer'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        3240.00,   5, 'upi'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        3010.00,  36, 'upi'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        2875.00,  66, 'upi'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        2650.00,  97, 'upi'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        2980.00, 127, 'upi'
  UNION ALL SELECT 'Utilities', 'Electricity bill',        3120.00, 158, 'upi'
  UNION ALL SELECT 'Utilities', 'Internet plan',            999.00,   9, 'card'
  UNION ALL SELECT 'Utilities', 'Internet plan',            999.00,  39, 'card'
  UNION ALL SELECT 'Utilities', 'Internet plan',            999.00,  69, 'card'
  UNION ALL SELECT 'Utilities', 'Internet plan',            999.00, 100, 'card'
  UNION ALL SELECT 'Utilities', 'Internet plan',            999.00, 130, 'card'
  UNION ALL SELECT 'Supplies',  'Packing boxes and tape',  1450.00,   4, 'cash'
  UNION ALL SELECT 'Supplies',  'Cleaning supplies',        620.00,  25, 'cash'
  UNION ALL SELECT 'Supplies',  'Packing boxes',           1300.00,  47, 'cash'
  UNION ALL SELECT 'Supplies',  'Shelf brackets',          2100.00,  80, 'card'
  UNION ALL SELECT 'Supplies',  'Packing material',         980.00, 110, 'cash'
  UNION ALL SELECT 'Supplies',  'Printer ink',             1750.00, 140, 'card'
  UNION ALL SELECT 'Transport', 'Delivery van fuel',       2200.00,   3, 'upi'
  UNION ALL SELECT 'Transport', 'Courier charges',          480.00,  18, 'upi'
  UNION ALL SELECT 'Transport', 'Delivery van fuel',       2050.00,  44, 'upi'
  UNION ALL SELECT 'Transport', 'Delivery van fuel',       1980.00,  73, 'upi'
  UNION ALL SELECT 'Transport', 'Delivery van fuel',       1890.00, 104, 'upi'
  UNION ALL SELECT 'Transport', 'Delivery van fuel',       2100.00, 135, 'upi'
  UNION ALL SELECT 'Marketing', 'Instagram ads',           2500.00,   7, 'card'
  UNION ALL SELECT 'Marketing', 'Flyer printing',          1800.00,  50, 'cash'
  UNION ALL SELECT 'Marketing', 'Instagram ads',           2000.00,  88, 'card'
  UNION ALL SELECT 'Marketing', 'Local newspaper ad',      3500.00, 150, 'bank_transfer'
  UNION ALL SELECT 'Other',     'Tea and snacks for staff', 650.00,  12, 'cash'
  UNION ALL SELECT 'Other',     'Shop shutter repair',     2400.00,  58, 'cash'
  UNION ALL SELECT 'Other',     'Accountant fee',          3000.00, 115, 'bank_transfer'
  UNION ALL SELECT '',          'Misc. small purchases',    340.00,  21, 'cash'
) AS x
LEFT JOIN categories c ON c.user_id = @uid AND c.type = 'expense' AND c.name = x.cat;
