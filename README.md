# Inventory & Expense Tracker (PHP + MySQL)

A web app for a small shop to track **stock** (products, stock in/out) and **spending** (expenses), with **login**, full **CRUD**, a **dashboard** with charts and a **reports** page with CSV export.

Built with plain PHP 8 and MySQL/MariaDB, with no framework, so every line can be read and learned from. Every file has comments explaining what each line or block does.

![Dashboard](docs/screenshots/dashboard.png)

---

## Features

| Area | What you can do |
|---|---|
| **Accounts** | Register, log in, log out, change name and password |
| **Products** | Add, view, search, filter (category / low stock / out of stock), edit, delete |
| **Stock In/Out** | Record units received or sold; full history; can't sell more than you have |
| **Expenses** | Add, view, filter (date range, category, payment method, search), edit, delete |
| **Categories** | Separate product and expense categories, with add, edit and delete |
| **Dashboard** | Stock value, low-stock count, this month's spend vs last month, 6-month chart, spend by category |
| **Reports** | Any date range: spend by category/month/payment method, stock flow chart, top-selling products, inventory value and potential profit |
| **Export** | Download expenses or inventory as CSV (opens in Excel / Google Sheets) |

## Security built in

- **Passwords** stored with `password_hash()` (bcrypt), checked with `password_verify()`
- **SQL injection** blocked: every query uses PDO prepared statements (`?` placeholders)
- **XSS** blocked: all output goes through `e()` (`htmlspecialchars`)
- **CSRF** tokens on every form; deletes and logout are POST-only
- **Authorization**: every query includes `user_id = ?`, so users only ever see their own data
- **Brute-force protection**: 5 wrong passwords in 15 minutes locks that email temporarily
- **Sessions**: HttpOnly + SameSite cookies, new session ID on login
- **Transactions + row locks** on stock changes, so stock can never go negative
- **Security headers** (no iframes, no MIME sniffing) and `.htaccess` blocking the `includes/`, `config/` and `database/` folders

---

## Setup on Windows with XAMPP (step by step)

1. **Install XAMPP** from https://www.apachefriends.org (includes PHP 8 + MySQL/MariaDB).
2. Open the **XAMPP Control Panel** and click **Start** next to **Apache** and **MySQL**.
3. **Copy this project folder** into `C:\xampp\htdocs\`, so you have
   `C:\xampp\htdocs\inventory-expense-tracker\index.php`.
   (Or clone it there: `git clone https://github.com/bhavneetrana/inventory-expense-tracker.git`)
4. Open **http://localhost/phpmyadmin** in your browser.
5. Click the **Import** tab, then **Choose file** → select `database/schema.sql`, then **Go**.
   This creates the `inventory_tracker` database and its 6 tables.
6. *(Optional, recommended)* Import `database/sample_data.sql` the same way.
   It adds a demo account with 6 months of data so the charts have something to show.
7. Open **http://localhost/inventory-expense-tracker/**
8. Log in with the demo account (**demo@example.com** / **demo1234**) or click **Create an account**.

> **MySQL password not empty?** Open `config/config.php` and set `DB_PASS` (and `DB_USER` if needed).

### Setup on Linux / macOS (without XAMPP)

```bash
mysql -u root -p < database/schema.sql          # create database + tables
mysql -u root -p < database/sample_data.sql     # optional demo data
DB_PASS=yourpassword php -S localhost:8000      # PHP's built-in web server
```
Then open http://localhost:8000

---

## Project structure

```
inventory-expense-tracker/
├── index.php              Entry point: sends you to the dashboard or the login page
├── register.php           Sign-up form
├── login.php              Login form (with brute-force lockout)
├── logout.php             Ends the session (POST only)
├── profile.php            Change name / password
├── dashboard.php          Headline numbers, charts, recent activity
├── products.php           Product list: search, filters, pagination      (CRUD: Read)
├── product_form.php       Add / edit a product                           (CRUD: Create + Update)
├── product_delete.php     Delete a product                               (CRUD: Delete)
├── stock.php              Record stock in/out + movement history
├── expenses.php           Expense list with filters                      (Read)
├── expense_form.php       Add / edit an expense                          (Create + Update)
├── expense_delete.php     Delete an expense                              (Delete)
├── categories.php         Category list                                  (Read)
├── category_form.php      Add / edit a category                          (Create + Update)
├── category_delete.php    Delete a category                              (Delete)
├── reports.php            Date-range reports and stock flow chart
├── export.php             CSV downloads
├── config/
│   └── config.php         Database login, currency, page size, timezone
├── includes/
│   ├── bootstrap.php      Loaded first by every page: config, helpers, session, security headers
│   ├── db.php             db(): the shared PDO database connection
│   ├── auth.php           Sessions, login/logout, require_login(), login throttling
│   ├── functions.php      e(), redirect(), flash messages, CSRF, validation, pagination
│   ├── header.php         HTML <head>, navbar, flash messages
│   └── footer.php         Scripts and closing tags
├── assets/
│   ├── css/style.css      The design layer (colours, ledger strip, tables)
│   └── js/                app.js (delete confirmations), dashboard.js + reports.js (charts)
├── database/
│   ├── schema.sql         All tables, keys and foreign keys (commented line by line)
│   └── sample_data.sql    Optional demo account + data
└── docs/screenshots/      Images used in this README
```

## Database design

```
users ─┬─< categories  (type = 'product' | 'expense')
       ├─< products ───< stock_movements   (in / out, with note and time)
       ├─< expenses
       └   login_attempts (failed logins, for lockout)

products.category_id  → categories.id   (ON DELETE SET NULL)
expenses.category_id  → categories.id   (ON DELETE SET NULL)
stock_movements.product_id → products.id (ON DELETE CASCADE)
```

- Money uses `DECIMAL(12,2)`, never `FLOAT`, so ₹0.10 + ₹0.20 is exactly ₹0.30.
- A product's `quantity` changes **only** through `stock.php`, which writes a `stock_movements` row in the same transaction. That gives you a full audit trail of every unit.

## How a request flows (example: adding an expense)

1. Browser opens `expense_form.php` → `bootstrap.php` loads settings and starts the session.
2. `require_login()` checks `$_SESSION['user_id']`; guests are sent to `login.php`.
3. The page prints a form containing a hidden **CSRF token**.
4. On submit (POST), `verify_csrf()` checks the token, then each field is validated.
5. If valid, a **prepared INSERT** saves it with the logged-in `user_id`.
6. `flash()` stores "Expense added." and `redirect()` goes to `expenses.php`, which shows the message once.

## Design notes

The interface is styled like a shop's stock ledger: ink-blue on white paper, thin ruled lines instead of heavy boxes, and equal-width digits (IBM Plex Sans) so amounts line up in columns. **Green always means stock in; red always means money or stock going out.** Charts use one colour per measure, a colour-blind-safe blue/orange pair when two series are compared, rounded bar tops, hover tooltips, and a "Show as table" option. The layout works on phones.

| Reports | Products | Mobile |
|---|---|---|
| ![Reports](docs/screenshots/reports.png) | ![Products](docs/screenshots/products.png) | ![Mobile](docs/screenshots/mobile.png) |

## Ideas to extend it

- Roles (admin / staff) sharing one shop's data
- Suppliers table, purchase orders, and linking stock-in to an expense
- Sales/invoices with GST
- Monthly budget per expense category with alerts
- Password reset by email

## Tech

PHP 8.0+ (PDO), MySQL 5.7+ / MariaDB 10.3+, Bootstrap 5.3, Bootstrap Icons, Chart.js 4 (all loaded from a CDN).
