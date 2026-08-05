# Supermarket POS (PHP + MySQL)

A complete supermarket point-of-sale and back-office built with **HTML, CSS,
JavaScript, PHP and MySQL** only. Barcode till, departments, inventory with
landed costs, receipts, returns, expenses, profit & loss, staff management,
audit log and a switchable weighted-average / FIFO costing engine.

---

## What it does

**At the till**
- Barcode-first scanning — USB laser scanner, typed code, or the device camera
  (native `BarcodeDetector` for EAN/UPC where the browser supports it, jsQR for
  the QR shelf labels the app prints).
- Department tabs and instant search over the whole catalogue.
- Basket with quantity steppers, a whole-basket discount, and live stock limits.
- Payment by cash, card, mobile money, bank transfer or credit.
- Cash drawer: every cash sale asks what the customer handed over — keypad and
  note buttons, blocked until the amount covers the total — then shows the change
  to give back, stores it on the sale and prints it on the receipt.
- Hold and resume baskets, so a customer who forgot something never blocks the queue.
- Printable receipt right after the sale.

**Behind the shop**
- Departments (Bakery, Dairy, Beverages…) drive the till tabs and the reports.
- Products carry a barcode, department, unit, pack size, cost and shelf price;
  own-label goods get a printable QR shelf label instead of a barcode.
- Goods received notes spread transport and other costs into each item's landed cost.
- Stock adjustments for expiry, spoilage, damage, theft, supplier returns and counts.
- Returns put resellable items back on the shelf and write off the rest; refunds
  are pro-rated when the original sale carried a discount, so nothing over-refunds.
- Reports: profit & loss (+ saved snapshots), sales summary, sales by department,
  best sellers, cashier performance and stock valuation — all exportable to CSV.

---

## Tech stack

| Layer     | Technology |
|-----------|------------|
| Frontend  | HTML, CSS, vanilla JavaScript (single-page app, no framework). Chart.js, jsQR and a QR generator load from a CDN. |
| Backend   | PHP 8 (no framework, no Composer) — a small REST API under `/api`. |
| Database  | MySQL / MariaDB (works with XAMPP's bundled MariaDB). |
| Auth      | JSON Web Tokens (HS256), hand-rolled in `api/lib/jwt.php`. |
| Passwords | `password_hash()` / `password_verify()` (bcrypt). |

No build step, no bundler, no external PHP libraries.

---

## Requirements

- **XAMPP** (or any Apache + PHP 8 + MySQL/MariaDB stack). PHP must have the
  `pdo_mysql` extension (on by default in XAMPP).
- Apache **mod_rewrite** enabled (on by default in XAMPP) for clean `/api` URLs.
  If rewriting is unavailable the API still works via `/api/index.php/...`.

---

## GitHub and Vercel

This repository is now prepared for GitHub hosting and frontend deployment on
Vercel.

- `.gitignore` excludes local config and editor files.
- `.github/workflows/ci.yml` validates frontend JavaScript syntax on push/pull
  requests.
- `vercel.json` rewrites `/api/*` calls to an external PHP backend host.
- `api/config.local.example.php` shows a local override pattern so secrets do not
  need to be committed.

> Note: the backend remains PHP + MySQL and cannot run directly on Vercel.
> Vercel can host the static frontend only; `/api` calls must point to a
> PHP-hosted API endpoint.

### Deploying the frontend to Vercel

1. Push the repo to GitHub.
2. Create a Vercel project from the GitHub repository.
3. Replace `YOUR_PHP_BACKEND_HOST` in `vercel.json` with your live backend URL.
4. Deploy the frontend.

The frontend will serve the static app, while API requests under `/api/*` are
proxied to the configured PHP backend.

---

## Setup (XAMPP, ~2 minutes)

1. **Copy the project** into XAMPP's web root, e.g. `C:\xampp\htdocs\pos`
   (so the app lives at `http://localhost/pos/`). You can also make it a
   virtual host's document root to serve it at the web root.

2. **Start Apache and MySQL** from the XAMPP Control Panel.

3. **Check the database settings** in [`api/config.php`](api/config.php).
   Defaults match a stock XAMPP install (host `127.0.0.1`, user `root`, no
   password, database `supermarket_pos`). Edit if your MySQL differs.

4. **Run the installer** in your browser — this creates the database, all tables,
   and demo data. The token is the `install_token` value in `api/config.php`:

   ```
   http://localhost/pos/api/install.php?token=supermarket-setup-cbbf64f3eb81
   ```

   Add `&fresh=1` to wipe and rebuild everything from scratch at any time, or
   `&fresh=1&demo=0` to start with a clean, empty shop.

5. **Open the app:**

   ```
   http://localhost/pos/
   ```

### Demo logins (password `super123`)

| Username | Role    | Sees |
|----------|---------|------|
| `admin`  | Admin   | Everything |
| `amina`  | Cashier | Till + their own sales |
| `brian`  | Cashier | Till + their own sales |

The demo shop is called *Freshmart Supermarket* — rename it under
**Settings → Store Settings**; the name flows through to the sign-in screen,
the sidebar and every printed receipt.

---

## Command-line alternatives

From the project folder (adjust the PHP path for your system):

```bash
C:\xampp\php\php.exe api\seed.php --force
```

`api\seed.php` on its own seeds only when the database is empty; `--force`
wipes and reseeds. You can also import [`api/schema.sql`](api/schema.sql)
directly via phpMyAdmin (create a database named `supermarket_pos` first),
then run the seed command above.

---

## Using the till

| Action | How |
|--------|-----|
| Add an item | Scan its barcode, type the barcode/SKU and press Enter, or tap it in the grid |
| Change quantity | − / + buttons, or type the number in the basket line |
| Discount | Type an amount in the Discount row (it applies to the whole basket) |
| Cash | Press **Complete Sale** and the till asks what the customer handed over (keypad + note buttons). It will not finish until the amount covers the total, then shows the change to give back. Type the amount in the till panel first to skip the prompt |
| Card / MoMo / bank | Pick the method and record the transaction reference |
| Hold a basket | **⏸ Hold**, then **📋** to resume it later (held baskets survive a page reload) |
| New product | Products & Barcodes → Add Product; scan the barcode straight into the barcode field |
| Own-label goods | Leave the barcode blank and print a QR shelf label from the 🏷 button |

Completed sales are immutable; returns and stock adjustments reverse stock and
cost through the same costing engine, so every report reconciles.

---

## After editing the JavaScript or CSS

`.htaccess` tells browsers to revalidate `.js` / `.css` on every load, and
`index.html` loads them with a `?v=` query. If you change a frontend file and a
browser still shows old behaviour, bump every `?v=2` in `index.html` to `?v=3`
(or press Ctrl+F5 once). A half-cached mix of old and new files is the usual
cause of odd errors right after an update.

---

## Security before going live

1. In [`api/config.php`](api/config.php): change `jwt_secret` to a long random
   string and change `install_token`.
2. **Delete `api/install.php`** once the shop is set up.
3. Change the demo passwords (Settings → Change My Password) or start empty with
   `install.php?token=…&fresh=1&demo=0`.
4. Serve over HTTPS if the app is reachable from the internet.

The web server only ever serves `index.html`, `css/`, `js/`, and the two PHP
entry points (`api/index.php`, `api/install.php`). Everything else under `api/`
(config, database credentials, business logic) is routed through the front
controller and never served as raw files — see [`.htaccess`](.htaccess).

---

## Upgrading from the older single-line build

The products and sales tables changed shape (departments, barcodes, pack sizes,
discounts, cash tendering), so the database must be rebuilt. `install.php`
detects an old database and refuses to run until you pass `&fresh=1`, which
drops and recreates everything — back up first if it holds real trading data.

---

## Project layout

```
index.html            App shell (login + SPA)
css/ , js/            Frontend (vanilla JS, one file per page/module)
.htaccess             Routes /api/* to the PHP front controller; hides source files
api/
  config.php          DB credentials, JWT secret, install token
  index.php           Front controller — dispatches /api/<resource>
  install.php         One-click DB creator + seeder (delete after setup)
  schema.sql          MySQL schema
  seed.php            Demo-data generator (runs through the real costing engine)
  lib/                db, jwt, auth, validation, audit, respond, inventory engine
  routes/             One file per resource (auth, products, categories, sales, ...)
```

## API overview

All endpoints live under `/api` and return JSON. Authenticate by sending
`Authorization: Bearer <token>` from `POST /api/auth/login`.

- `auth` — login, me, change password
- `dashboard` — admin overview, cashier daily summary
- `products` — catalogue, till lookup by barcode/SKU/QR, create/update (admin)
- `categories` — shop departments (admin writes)
- `suppliers`, `stock` (receipts / adjustments / movements / balances)
- `sales` — ring up a sale (immutable), history (cashiers see only their own)
- `returns`, `expenses`
- `reports` — profit & loss, sales summary, sales by department, cashier
  performance, stock valuation
- `users`, `audit`, `settings` (plus public `settings/public` for the sign-in screen)
