-- =====================================================================
-- Inventory & Expense Tracker - database schema
-- ---------------------------------------------------------------------
-- How to run it (pick one):
--   * phpMyAdmin  -> Import tab -> choose this file -> Go
--   * Terminal    -> mysql -u root -p < database/schema.sql
-- Running it twice is safe: every statement uses "IF NOT EXISTS".
-- =====================================================================

-- Create the database. utf8mb4 can store every character (including the ₹ sign).
CREATE DATABASE IF NOT EXISTS inventory_tracker
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

-- Make the new database the active one, so the tables below are created inside it.
USE inventory_tracker;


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
