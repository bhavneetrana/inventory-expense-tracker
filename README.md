# Inventory & Expense Tracker

A simple web app to keep track of what's on your shelves and where your money goes.

I built this to practise PHP and MySQL properly: logging in, adding, editing and deleting records, and turning raw data into a dashboard. It's made with a small shop in mind, but anyone who wants to track stock and spending in one place can use it.

![Dashboard](docs/screenshots/dashboard.png)

## What it does

- **Sign up and log in.** Everyone gets their own account and only sees their own data.
- **Keep a list of products.** Add, edit, search and delete items, and spot the ones running low.
- **Record stock coming in and going out.** Every change is saved with a note and time, and you can't sell more than you have.
- **Log your expenses.** Rent, bills, salaries, anything. Filter them by date, category or how you paid.
- **See the big picture.** The dashboard shows what your stock is worth, what you've spent this month and charts for the last six months.
- **Get reports.** Pick any dates to see where the money went, what sold most and what your stock is worth. Download it as a file for Excel.

## Try it in 5 minutes

There's a demo account with six months of sample data already filled in:

- **Email:** demo@example.com
- **Password:** demo1234

### On a Mac

Install [Homebrew](https://brew.sh) if you don't have it, then paste these into Terminal one by one:

```bash
brew install php mysql
brew services start mysql
git clone https://github.com/bhavneetrana/inventory-expense-tracker.git
cd inventory-expense-tracker
mysql -u root < database/schema.sql
mysql -u root < database/sample_data.sql
php -S localhost:8000
```

Now open **http://localhost:8000** in your browser. Keep the Terminal window open while you use it.

### On Windows

1. Install [XAMPP](https://www.apachefriends.org) and open the XAMPP Control Panel.
2. Click **Start** next to **Apache** and **MySQL**.
3. Put this project folder inside `C:\xampp\htdocs\`.
4. Go to **http://localhost/phpmyadmin**, click **Import**, and import `database/schema.sql`. Then do the same with `database/sample_data.sql`.
5. Open **http://localhost/inventory-expense-tracker/**

**Something not working?**
- *"Database connection failed"*: MySQL isn't running. Start it again.
- *Your MySQL has a password*: open `config/config.php` and type it into `DB_PASS`.

## Put it online (free, with InfinityFree)

1. Sign up at [infinityfree.com](https://www.infinityfree.com) and create a hosting account with a free address.
2. In the control panel, open **MySQL Databases** and create a database. Note the **host**, **database name**, **username** and **password** it shows you.
3. Open **phpMyAdmin**, click your database, then **Import** `database/hosting_import.sql`.
4. Open the **File Manager**, go into the `htdocs` folder, delete the default file there, and upload everything from this project.
5. In the File Manager, edit `config/config.php` and fill in the four database details from step 2.
6. Visit your free address. Done!

Keep your real database password out of GitHub: only type it into the copy on the server.

## How it's kept safe

- Passwords are scrambled before they're saved, so not even the database knows them.
- Every form has a hidden code that stops other websites from sending fake requests.
- Searches and forms can't be used to break into the database.
- After 5 wrong passwords, the login locks for 15 minutes.
- Stock updates happen all at once or not at all, so the numbers never get out of sync.

## A quick look around

| Reports | Products | On a phone |
|---|---|---|
| ![Reports](docs/screenshots/reports.png) | ![Products](docs/screenshots/products.png) | ![Mobile](docs/screenshots/mobile.png) |

The design is inspired by an old-fashioned shop ledger: clean lines and numbers that line up neatly. Green always means stock coming in, and red always means money or stock going out.

## What's inside

```
├── login.php, register.php     Signing up and logging in
├── dashboard.php               The home screen with numbers and charts
├── products.php                Your product list (+ product_form, product_delete)
├── stock.php                   Stock in and out, with history
├── expenses.php                Your expenses (+ expense_form, expense_delete)
├── categories.php              Labels for products and expenses
├── reports.php, export.php     Reports and CSV downloads
├── includes/                   Shared code: database, login checks, helpers, page layout
├── config/config.php           Database settings (the only file you may need to edit)
├── assets/                     Styles and chart scripts
└── database/                   The tables, plus the demo data
```

Every file is commented line by line, so you can open any of them and follow along.

## How the data fits together

- A **user** has their own **categories**, **products** and **expenses**.
- Every time stock changes, a row is added to **stock movements**, so you can always see the full history.
- Delete a category and its items stay, just without a label. Delete a product and its history goes with it.

## Ideas for later

- Staff accounts that share one shop
- Suppliers and purchase orders
- Sales invoices with GST
- Monthly budgets with alerts
- "Forgot password" by email

## Built with

PHP 8, MySQL, Bootstrap 5 and Chart.js. No framework, just plain PHP, so it's easy to learn from.

---

Made by **Bhavneet Rana** as a learning project.
