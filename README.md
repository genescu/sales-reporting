# Sales System

A small PHP application for sales data: it imports sales from a JSON file into a database
and shows them on one page where you filter by customer, product and price range. The page
loads the results from a JSON endpoint and adds up the total price.

![Filter page](localhost.png)

## Security notice

Earlier versions of this repository (commits up to `caa3d1d`, January 2024) contained a real
database password in `config.php`. That password is still in the Git history and **must be
considered exposed**: change it on every server where it was used. The history was not
rewritten; current versions read all credentials from environment variables / an untracked
`.env` file.

## How it works

| Part | File |
| --- | --- |
| Settings from environment / `.env` | `config.php`, `src/Env.php`, `src/DatabaseConfig.php` |
| PDO database layer (MySQL or SQLite, prepared statements, checked identifiers) | `src/Database.php` |
| Schema: tables `product`, `customer`, `sale` | `src/managers/DatabaseManager.php` |
| JSON import (validated, one transaction) | `src/managers/SalesManager.php`, data in `src/imports/sales.json` |
| Filtering | `src/models/SalesTable.php`, `src/http/SalesFilterRequest.php` |
| Web page and JSON endpoint | `public_html/index.php`, `public_html/handler.php`, `public_html/assets/js/filter.js` |
| Migration scripts | `src/migrations/*.php` |

## Requirements

- PHP 8.3 or newer. The code is written for PHP 8.3 and 8.4 and avoids everything deprecated in 8.4; the tests run on 8.3. Needed extensions: `pdo`, `json`, `mbstring` and `pdo_mysql` (MySQL) or `pdo_sqlite` (SQLite)
- [Composer](https://getcomposer.org/) 2
- MySQL 8 / MariaDB 10.6+ — or nothing extra when you use SQLite

## Setup

```bash
composer install
cp .env.example .env
```

Edit `.env`:

- **MySQL:** `DB_DRIVER=mysql` and `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
  The user needs the right to create the database (or create it yourself first).
- **SQLite (no database server):** `DB_DRIVER=sqlite` and `DB_SQLITE_PATH=var/sales.sqlite`
  (relative to the project root; create the folder with `mkdir -p var`).

Variables that are already set in the environment win over `.env`, so a server can provide
them without the file. Never commit `.env`.

Create the tables and import the sample sales:

```bash
composer migrate
```

The import runs in one transaction: if any sale is invalid or already exists, nothing is
imported and the command exits with an error. Running it twice therefore fails on the second
run (the sales already exist), which is expected.

## Run

```bash
bash serve.sh            # or: composer serve
```

Open <http://localhost:8099>, fill in any filters and press **Apply Filters**
(empty fields show all sales).

The JSON endpoint can be called directly, for example
`http://localhost:8099/handler.php?customer=Erika&price_min=20&price_max=50`.
Text filters match the start of the name; `%` and `_` are treated as normal characters.

## Test

```bash
composer test            # or: vendor/bin/phpunit
```

The tests need no MySQL server: they use SQLite through the same PDO layer (in memory, and a
temporary file for the HTTP test). They cover the settings reader, the database layer
(prepared values, rejected identifiers and operators, rollback), the JSON import, the
filters, and an end-to-end run of `index.php` and `handler.php` on PHP's built-in server
(`--exclude-group http` skips that one).

## Security measures

- No credentials in the code; settings come from the environment or `.env` (ignored by Git).
- All values go through prepared statements; table and column names and filter operators
  are checked against fixed lists / a strict pattern.
- The page writes database values with `textContent` only, never `innerHTML`, and sends a
  Content-Security-Policy without inline scripts.
- `handler.php` is read-only and accepts GET only (no state change, so no CSRF token is
  needed); errors are logged on the server and the browser receives a generic message.
- PHP errors are shown in the browser only when `APP_DEBUG=1`.
