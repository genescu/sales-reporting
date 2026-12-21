# sales-reporting

Imports sales from JSON into MySQL or SQLite and serves a filterable sales report with a running total.
A framework-free PHP 8.3 example of a clean PDO layer, transactional import and a hardened JSON endpoint.

![Sales report filter page](docs/filter-page.png)

Row 7 is a seeded XSS payload from the browser test: database values are rendered as text, never as HTML.

## Features

- JSON import in one transaction: validated rows, all or nothing.
- Filters by customer, product and price range; text filters match the start of a name, `%` and `_` are literal.
- Read-only JSON endpoint (`handler.php`, GET only) behind a plain HTML page; the total is summed client-side.
- MySQL or SQLite through the same PDO layer, chosen by one setting.

## Stack

PHP 8.3+ (no PHP 8.4 deprecations) · PDO (MySQL 8 / MariaDB 10.6+ or SQLite) · Composer 2, PSR-4 ·
vanilla JavaScript · PHPUnit 11.5

## Quick start

With SQLite, no database server needed:

```bash
composer install
cp .env.example .env          # then set DB_DRIVER=sqlite and DB_SQLITE_PATH=var/sales.sqlite
mkdir -p var
composer migrate              # creates the tables and imports src/imports/sales.json
composer serve                # http://localhost:8099
```

For MySQL set `DB_DRIVER=mysql` and `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` in `.env` instead.
Variables already set in the environment win over `.env`. The import is all-or-nothing, so a second
`composer migrate` fails on the existing sales by design.

```bash
curl "http://localhost:8099/handler.php?customer=Erika&price_min=20&price_max=50"
```

## Tests and quality

```bash
composer test
```

39 PHPUnit tests (71 assertions), all passing on PHP 8.3 with fail-on-deprecation, notice, warning and risky
enabled. They run on SQLite — in memory, plus a temporary file for an end-to-end run of the page and the endpoint on
PHP's built-in server (`--exclude-group http` skips that one).

## Security

- No credentials in the code: settings come from the environment or the untracked `.env`.
- Prepared statements for every value; table names, column names and operators are checked against fixed lists.
- Results are written with `textContent` only; Content-Security-Policy without inline scripts.
- Errors are logged on the server; the browser gets a generic message (`APP_DEBUG=1` shows details locally).

## Project structure

```text
config.php, src/Env.php, src/DatabaseConfig.php   settings from the environment / .env
src/Database.php                                  PDO layer: prepared statements, checked identifiers
src/managers/                                     schema and JSON import
src/models/, src/http/, src/factories/            report query and request filters
src/migrations/                                   create tables, import sample data
public_html/                                      page, JSON endpoint, JS and CSS
tests/                                            PHPUnit tests (SQLite)
```

## License

MIT — see [LICENSE](LICENSE).
