# Contributing to Unified DB Admin

Thank you for your interest in contributing to **Unified DB Admin**!

## Development Setup

1. Ensure **PHP 8.3+** is installed with `pdo`, `pdo_mysql`, `pdo_pgsql`, `mbstring`, `openssl`, `json`, `session`, and `zlib`.
2. Clone the repository and run the environment check:
   ```bash
   php bin/unified-db-admin check
   ```
3. Start the standalone local server (no XAMPP required):
   ```bash
   php bin/unified-db-admin serve --host=127.0.0.1 --port=8080
   ```
4. Open `http://127.0.0.1:8080/`.

## Coding Standards

- PHP 8.3+ with `declare(strict_types=1);` in all PHP source files.
- Keep MariaDB/MySQL and PostgreSQL behavior parity through `App\Database\DatabaseDriverInterface` — never leak engine-specific SQL assumptions into the opposite driver.
- Use prepared statements for values and driver `quoteIdent()` helpers for identifiers.
- All state-changing POST routes must verify CSRF tokens.
- Never commit credentials, `.vault.key`, `saved_connections.json`, or logs.

## Running Tests & Lint

Lint all PHP files:
```bash
find app config public resources tests bin -name "*.php" -exec php -l {} +
```

Run all test suites:
```bash
for t in tests/*.php; do php "$t"; done
```

## Pull Request Checklist

- [ ] Code passes `php -l` with zero syntax errors.
- [ ] Relevant test suites in `tests/` pass (and new tests are added for bug fixes or features).
- [ ] Tested on both MariaDB and PostgreSQL when touching shared drivers, views, or controllers.
- [ ] Documentation (`README.md`, `CHANGELOG.md`) updated if user-facing behavior changed.
