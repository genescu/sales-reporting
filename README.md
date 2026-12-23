# sales-reporting

![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8%20%7C%20MariaDB%2010.6%2B-4479A1?logo=mysql&logoColor=white)
![SQLite](https://img.shields.io/badge/SQLite-3-003B57?logo=sqlite&logoColor=white)
![Composer](https://img.shields.io/badge/Composer-2-885630?logo=composer&logoColor=white)
![PHPUnit](https://img.shields.io/badge/PHPUnit-11.5-3C9CD7)
![License](https://img.shields.io/badge/License-MIT-green)

---

## Overview

Imports sales from JSON into MySQL or SQLite and serves a filterable sales report with a running total.
A framework-free PHP 8.3 example of a clean PDO layer, transactional import and a hardened JSON endpoint.

| Entry point | Local URL |
|-------------|-----------|
| Report page | <http://localhost:8099/> |
| JSON endpoint | <http://localhost:8099/handler.php> |

![Sales report filter page](docs/filter-page.png)

The report page with the 6 sample sales; every database value is written as text (`textContent`), never as HTML.

---

## What it does

- **JSON import in one transaction** — validated rows, all or nothing.
- **Filters** — by customer, product and price range; text filters match the start of a name, `%` and `_` are
  literal.
- **Read-only JSON endpoint** — `handler.php`, GET only, behind a plain HTML page; the total is summed client-side.
- **Two databases, one layer** — MySQL or SQLite through the same PDO layer, chosen by one setting.
- **Safe by default** — prepared statements for every value; table names, column names and operators checked against
  fixed lists; results written with `textContent` only; Content-Security-Policy without inline scripts; errors logged
  on the server, a generic message in the browser (`composer serve` shows PHP errors locally).

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Language | PHP `>=8.3` with `ctype`, `json`, `mbstring`, `pdo` |
| Database | PDO: MySQL 8 / MariaDB 10.6+ (`pdo_mysql`) or SQLite (`pdo_sqlite`) |
| Autoloading | Composer 2, PSR-4 (`genescu\components\`) |
| Frontend | Plain HTML, vanilla JavaScript, CSS |
| Test tooling | PHPUnit `^11.5` (locked at 11.5.58) |

No framework and no runtime dependencies besides PHP extensions.

---

## Architecture

```
sales-reporting/
├── app.php                     # Bootstrap for pages and migrations: autoloader and config
├── config.php                  # Settings from the environment / .env
├── .env.example                # Template for the local .env (never committed)
├── serve.sh                    # Development server on localhost:8099
├── docs/                       # Screenshot
├── public_html/                # Web root
│   ├── index.php               # Report page
│   ├── handler.php             # JSON endpoint (GET only)
│   └── assets/                 # filter.js, style.css
├── src/
│   ├── Database.php            # PDO layer: prepared statements, checked identifiers
│   ├── DatabaseConfig.php      # MySQL / SQLite settings
│   ├── Env.php                 # .env reader
│   ├── exceptions/             # Typed exceptions
│   ├── factories/              # Report table factory
│   ├── http/                   # Request filter parsing
│   ├── imports/                # Sample data (sales.json)
│   ├── interfaces/             # Database and table contracts
│   ├── managers/               # Schema and JSON import
│   ├── migrations/             # Create tables, import sample data
│   └── models/                 # Report query
└── tests/                      # PHPUnit tests (SQLite; optional MySQL group)
```

---

## Requirements

- PHP 8.3 or newer with `ctype`, `json`, `mbstring`, `pdo`, and `pdo_sqlite` (tests, SQLite) or `pdo_mysql` (MySQL)
- Composer 2
- MySQL 8 / MariaDB 10.6+ only if you use `DB_DRIVER=mysql`

---

## Installation

### 1. Install dependencies

```bash
git clone https://github.com/genescu/sales-reporting.git
cd sales-reporting
composer install
```

### 2. Configure the database

```bash
cp .env.example .env
```

For SQLite (no database server needed), set in `.env`:

```dotenv
DB_DRIVER=sqlite
DB_SQLITE_PATH=var/sales.sqlite
```

For MySQL keep `DB_DRIVER=mysql` and replace the example values from `.env.example` with your own server's settings:

```dotenv
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=demo_sales
DB_USER=demo_user
DB_PASS=demo_password
```

The code reads these settings from `.env`; `demo_user` and `demo_password` are placeholders, not a working login.
Variables already set in the environment win over `.env`.

### 3. Create the tables and import the sample data

```bash
mkdir -p var
composer migrate              # "Data imported successfully (6 sales)."
```

The import is all-or-nothing, so a second `composer migrate` fails on the existing sales by design.

### 4. Start the server

```bash
composer serve                # http://localhost:8099
```

```bash
curl "http://localhost:8099/handler.php?customer=Erika&price_min=20&price_max=50"
```

---

## Development Commands

| Command | Purpose |
|---------|---------|
| `composer install` | Install the development dependencies |
| `composer migrate` | Create the tables and import `src/imports/sales.json` |
| `composer serve` (or `bash serve.sh`) | PHP built-in server on `localhost:8099`, errors shown in the browser |
| `composer test` | Run the PHPUnit suite |

---

## Testing

```bash
composer test                                   # 60 tests, 185 assertions (4 MySQL tests skipped)
vendor/bin/phpunit --exclude-group http --exclude-group mysql   # 51 tests, SQLite in memory only
TEST_MYSQL_HOST=127.0.0.1 TEST_MYSQL_USER=demo_user TEST_MYSQL_PASS=demo_password \
  vendor/bin/phpunit --group mysql              # 4 tests against a real MySQL / MariaDB
```

All tests pass on PHP 8.3 with fail-on-deprecation, notice, warning and risky enabled. They run on SQLite — in
memory, plus a temporary file for an end-to-end run of the page and the endpoint on PHP's built-in server (group
`http`). The `mysql` group runs schema, import, rollback and filters against a real server (tested on MariaDB
10.11); it creates `TEST_MYSQL_DATABASE` (default `sales_system_test`, the name must end in `_test`) for every test,
drops it afterwards and is skipped when `TEST_MYSQL_HOST` is not set. `DB_*` settings exported in your shell do
not reach the tests: `phpunit.xml.dist` clears them for the test run. No static-analysis or style tool is
configured in the repository yet.

---

## License

MIT — see [LICENSE](LICENSE).
