# MoneyMate as a macOS app: SQLite + FrankenPHP

Status 21.12.2026, branch `sqlite` (from `main` at `927cac1`).

Goal: an installable app for macOS that needs no database server. Decisions so far:

- **SQLite only.** MySQL support is dropped, not kept in parallel.
- **FrankenPHP** serves the app. Caddy is built into FrankenPHP, so it is not a separate package.

Each phase ends with a working state that can be merged on its own. Phase 1 is plain app work and keeps the
current way of running the app (`make run`); packaging starts in phase 3.

---

## Phase 1: SQLite in the app

### 1.1 Rename the table `transaction`

`TRANSACTION` is a keyword in SQLite: `SELECT * FROM transaction t` fails with a syntax error (checked with
SQLite 3.55). Doctrine does not quote table names unless the mapping asks for it, so DQL breaks as well.

- `src/Entity/Transaction.php`: `#[ORM\Table(name: 'bank_transaction')]`
- Raw SQL in `TransactionRepository` and `CategoryRepository`: `transaction` → `bank_transaction`
- Foreign keys of `split_transaction` and `asset_transaction` follow from the mapping.

### 1.2 Doctrine configuration

- `config/packages/doctrine.yaml`
  - DQL functions `month`/`year`: `DoctrineExtensions\Query\Mysql\…` → `DoctrineExtensions\Query\Sqlite\Month` / `Year`
    (both exist in `beberlei/doctrineextensions`)
  - Remove `identity_generation_preferences` (Postgres leftover)
  - `when@test`: `dbname_suffix` has no effect with SQLite; the test database gets its own file through the URL
- DBAL middleware for every connection:
  - `Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys`: SQLite ignores foreign keys
    unless `PRAGMA foreign_keys = ON` is set per connection
  - Own middleware `src/Lib/Database/SqliteSetup` (new): `PRAGMA journal_mode = WAL`, `busy_timeout = 5000`,
    so a running price update does not block the TAN poll
- Database URL: `sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db` for dev/test
  - The default goes into `.env`, your own value into `.env.local` / `.env.test.local`.
    **You change these files yourself**: Claude is not allowed to read or edit `.env`, `.env.local` and `.env.dev`.

### 1.3 Raw SQL and DQL

| File | Today (MySQL) | SQLite |
|---|---|---|
| `TransactionRepository::getMonthlyTotals` | `DATE_FORMAT(t.valuta_date, '%Y-%m')` | `strftime('%Y-%m', t.valuta_date)` |
| `CategoryRepository` (spending per month) | `DATE_FORMAT(x.valuta_date, '%Y-%m')` | `strftime('%Y-%m', x.valuta_date)` |
| `CategoryRepository::getCategoriesForDropdown` | `ORDER BY ISNULL(cg.name), …` | `ORDER BY cg.name IS NULL, …` |
| `TransactionRepository` month filter | DQL `MONTH()` / `YEAR()` (MySQL classes) | same DQL, SQLite classes (1.2) |
| `ChampionImporter` | `getTruncateTableSQL()` | DBAL produces `DELETE FROM`; cover with a test |
| `AssetPriceRepository::store` | multi-row `INSERT`, 500 rows × 3 parameters | fits the SQLite parameter limit (32766); keep |

### 1.4 Search and sorting with umlauts (done)

Checked: in SQLite, `LIKE` ignores case **only for ASCII**, and `ORDER BY` sorts bytewise.

Done differently than first planned (no `mm_lower()` in every query): `SqliteSetupMiddleware` replaces
SQLite's `like()` and the `NOCASE` collation on every connection (`src/Lib/Database/SqliteText`).

- `LIKE` ignores case and accents, ß = ss, like MySQL's `*_ai_ci` before. All searches work unchanged
  (about 20 ms for 20,000 rows).
- Seven name columns are mapped with `collation: NOCASE` and sort in German order everywhere
  (categories, groups, rules, champions, accounts). Migration `Version20261221150753` rebuilds the tables with
  foreign keys off: with them on, SQLite's `DROP TABLE` would delete the holdings and bookings of a sub-account.
- `BINARY` (SQLite's default) can't be replaced, hence `NOCASE`.

### 1.5 Decimal columns (done)

SQLite has no decimal type and keeps `NUMERIC` values as integer or float. Checked:

- Trailing zeros are lost (`1.500000` → `1.5`): harmless, the code casts to float or uses `|decimal`.
- Small values came back as `1.0E-6`: `|decimal` showed `0,0000`. `SqliteDecimalType` (replaces Doctrine's
  `decimal`) now hands out plain strings (`0.000001`). No schema change.
- Precision is that of a float (about 15 significant digits): enough for quantities, prices and TER.

### 1.6 New migration history

The 16 migrations in `migrations/` are MySQL SQL and do not run on SQLite.

- Remove them (git history keeps them), then generate one baseline with `bin/console make:migration` on an
  empty SQLite database and review it.
- This is a deliberate exception to "never edit a committed migration": the history starts over with the
  switch of database. Existing data comes over through 1.8, not through migrations.

### 1.7 Tests

- Test database: `var/data_test.db`. `make test`: delete the file, `doctrine:migrations:migrate`,
  `doctrine:fixtures:load`, `bin/phpunit`.
- `AppWebTestCase` (transaction per test, rollback) works with SQLite unchanged.
- New tests: monthly totals and spending per month on SQLite, umlaut search, champion import (truncate),
  fractional quantities, foreign keys are enforced.

### 1.8 Moving your data from MySQL (done)

Console command `app:import-mysql <mysql-url>` (new, `src/Command/ImportMysqlCommand.php`):

- Second DBAL connection to MySQL, read-only; copies every table in foreign-key order into the SQLite database,
  row by row and unchanged, including the encrypted bank credentials (`transaction` → `bank_transaction`).
- Afterwards compares the row counts per table and prints them.
- **`APP_DB_ENCRYPTION_KEY` must stay the same**, otherwise the bank logins and the Börsenverlag password can't
  be decrypted. The key moves into the Keychain later (2.3).
- Needs `pdo_mysql` once on the development Mac, not in the app. Deleted after the move (still in git history).

### 1.9 Cleanup (done)

- `compose.yaml`: Postgres service removed, only Mailpit left; `compose.override.yaml` deleted
- `Makefile`: `prepare-db`, `reset-db` and `test` for SQLite
- `CLAUDE.md`, `README.md`: SQLite only
- `app:import-mysql`, `MysqlImporter` and its test deleted

### 1.10 Done when

`doctrine:schema:validate`, `lint:container`, `lint:twig`, `make test` green; all pages load against an SQLite
copy of your real data (after 1.8); one real fetch with a TAN.

---

## Phase 2: App ready for packaging

Inside an app bundle the code is read-only. Everything the app writes has to move to a data directory.

### 2.1 Data directory (done)

Environment variable `MONEYMATE_DATA_DIR` (default `var/` for development), in the app
`~/Library/Application Support/MoneyMate/` (the launcher creates it with mode `0700`). Services get it as
`%app.data_dir%`, resolved at runtime, so a ready-made container works for every user.

- SQLite database: `DATABASE_URL`, set by the launcher to `<data dir>/moneymate.db`
- Cache and logs: `Kernel::getCacheDir()` / `getLogDir()`. The compiled container lives there too: Symfony compiles
  absolute paths into it, so it can't ship prewarmed (found in 2.2). First start compiles it (see 2.2);
  the launcher clears `<data dir>/cache` when the app version or location changes.
- Bank logos: `<data dir>/bank-logos`, served by `BankLogoController` (`/bank-logo/{file}`, plain file names only);
  `account.logo_path` holds the file name (migration `Version20261222084747`)
- Sessions: `<data dir>/sessions/<env>` (they hold the pending FinTS dialog during a TAN)

### 2.2 Production build (done)

`make build-app` (`bin/build-app`) builds into `build/app`:

- Files git knows about, without `.env*`, tests, docs and dev files; a generated `.env` without secrets
  (`DATABASE_URL` follows `MONEYMATE_DATA_DIR`). `APP_SECRET`, `APP_DB_ENCRYPTION_KEY` and `PRODUCT_NAME` come from
  the environment (2.3).
- `composer install --no-dev --classmap-authoritative`, `importmap:install`, `tailwind:build --minify`,
  `asset-map:compile`, `cache:warmup` as a check. Ships no cache: Symfony compiles absolute paths into the
  container, so the first start compiles it in the data directory (about 0.5 s, then 10 ms per page).
  The Tailwind bundle needs `var/tailwind/app.built.css` at runtime, the only file of `var/` that is shipped.
- Checked read-only (`chmod -R a-w`) with `APP_ENV=prod`: all pages 200, all assets load, cache, sessions and
  logs in the data directory.
- Prod logs to `<data dir>/log/prod-<date>.log`, 14 days, instead of stderr.
- Fonts self-hosted in `assets/fonts` (Inter 4.1 variable, JetBrains Mono 2.304 regular/medium, OFL): no
  requests to Google, works offline.

### 2.3 Secrets (done)

- `bin/moneymate-keychain`: `APP_SECRET`, `APP_DB_ENCRYPTION_KEY` and `PRODUCT_NAME` as generic passwords in the
  **macOS Keychain** (service `MoneyMate`). `init` creates the first two, `import` takes all three from the current
  configuration (the move), `set` asks for one, `run CMD` starts a command with them as environment variables
  (the launcher, 4.1), `show-key` prints the key to keep with backups. Values pass `security -i` hex-encoded
  through stdin, never a command line; a stored encryption key is never replaced.
- Key check: AES-CTR has no integrity check, a wrong key just gives garbage, and new credentials would be stored
  under a second key. `EncryptionKeyCheck` stores an HMAC fingerprint of the key (first time only if every stored
  credential decrypts to readable text) and refuses any other key: page with status 503, nothing read or written.
  `bin/console app:encryption-key:check` (also for the launcher).
- Backups: the database alone is not enough, the key belongs with it (`show-key`).
- No secret in the bundle (2.2), in `.env` files or in logs.

### 2.4 Prices (skipped)

Not part of the app for now: `app:prices:update` keeps running by hand or as before.

### 2.5 Security on localhost (done)

The app has no login, so any website open in the browser could send requests to it.

- `trusted_hosts`: only `127.0.0.1`, `localhost`, `[::1]` (other host names → 400, against DNS rebinding)
- `CrossSiteRequestSubscriber`: requests from other websites are refused (403) for every route, by
  `Sec-Fetch-Site` (`same-origin` / `none` pass; `same-site` too is refused: another server on localhost),
  older browsers by `Origin`. A link from another site only opens the start page. Prevents forged changes and
  a bank fetch (TAN request on the phone) started by an image tag.
- Security headers: `frame-ancestors 'none'`, `X-Frame-Options: DENY`, `Cross-Origin-Resource-Policy` and
  `-Opener-Policy: same-origin`, `Referrer-Policy: same-origin`, `nosniff`
- CSRF token added to `/transaction/set-category` (the only POST without one); session cookie `SameSite=Strict`
- Listening on `127.0.0.1` only: Caddy configuration, phase 3

---

## Phase 3: FrankenPHP build

### 3.1 FrankenPHP binary, app next to it (not embedded)

FrankenPHP can embed the app into the binary, but then unpacks it into a temp folder at runtime. The `.app`
bundle carries the code itself (read-only, 2.1/2.2), so: the official binary `frankenphp-mac-arm64` (v1.14.2,
PHP and Caddy in one file) plus `build/app` next to it. A custom static build (`build-static.sh` with
`PHP_EXTENSIONS=…`) only if the official binary lacks an extension.

PHP extensions (from the code and `composer check-platform-reqs`):
`ctype, curl, filter, iconv, intl, mbstring, openssl, pdo_sqlite, session, simplexml, sodium, tokenizer, xml`

Checked (2026-12-22): `frankenphp-mac-arm64` v1.14.2, SHA-256 matches the release digest, contains **PHP 8.6.1**
(development: 8.5) and Caddy 2.11.9, has all extensions above plus OPcache. Only ad-hoc signed (phase 4 signs).
No custom build needed. The full test suite passes under its PHP 8.6 (228 tests, no new deprecations).

- `intl` is required: `format_currency` and number input with the German locale don't work without it
  (the polyfill only supports `en`).
- php-fints uses `curl`, `openssl`, `mbstring`, `iconv`, `simplexml`.
- The static PHP has **no CA certificates**: without them HTTPS to the banks and Yahoo fails. macOS'
  `/etc/ssl/cert.pem` is not enough (123 roots, lacks newer ones such as SSL.com 2022: `example.com` failed).
  `config/php/moneymate.ini` and `SSL_CERT_FILE` use Mozilla's list from `composer/ca-bundle` (production
  dependency, updated with `composer update`). Checked with the static PHP: Yahoo, ING, DKB, comdirect, Sparkasse.

### 3.2 Caddyfile and start script

- `Caddyfile`: `php_server` on `public/`, `bind 127.0.0.1`, port `MONEYMATE_PORT` (default 8180), plain HTTP,
  only the host names `127.0.0.1` / `localhost` (400 otherwise), admin API off, Caddy storage in the data dir.
- `bin/moneymate-start` (the launcher of phase 4 runs it): data dir `0700` with umask `077`, CA certificates (Mozilla),
  cache cleared when the build stamp (`BUILD`, written by `bin/build-app`) or the app location changes,
  migrations, key check (refuses to start with a wrong key), then `frankenphp run`. Secrets via
  `bin/moneymate-keychain run`. Checked with a stand-in for the binary: all steps work.
- Worker mode later: the services that cache per request already implement `ResetInterface`, but test it
  separately.

### 3.3 Done when

The binary starts on a **second user account without PHP/Homebrew**, runs the migrations, serves every page,
fetches prices and handles a TAN.

---

## Phase 4: macOS packaging

### 4.1 App bundle (done, runs on your Mac with your data since 2026-12-22)

`make app` (`bin/build-macos-app`) builds `build/MoneyMate.app` (269 MB):

- `Contents/MacOS/MoneyMate`: the app (`src/MacApp/*.swift`, Swift/AppKit, `swiftc`, no Xcode project), a normal
  Dock app with one window (4.5). Menus: MoneyMate (About, Open at Login via `SMAppService`, Quit), Edit, View,
  Server (Open in Browser, Restart Server, Show Logs, Show Data Folder, Enter FinTS Registration only while
  missing), Window. One instance: a second start brings the first one's window to the front.
- `Contents/MacOS/frankenphp`: official binary, version and SHA-256 pinned in the script, cached in `var/frankenphp/`
- `Contents/Resources/app`: the production build (2.2)
- Ad-hoc signed; the signature stays valid while it runs (nothing is written into the bundle)

On start the app runs `bin/moneymate-keychain init` (creates the app secret and the key if missing), asks for the
FinTS registration if missing, then `bin/moneymate-keychain run bin/moneymate-start`:

1. data directory `0700`, umask `077`
2. backup before pending migrations (`VACUUM INTO backups/moneymate-<time>-before-migration.db`, last 5 kept;
   if the backup fails, nothing is migrated and the server doesn't start)
3. `doctrine:migrations:migrate`, key check
4. FrankenPHP; the app opens `http://127.0.0.1:8180` when it answers
5. Quit (closing the window, ⌘Q, SIGTERM, logout): SIGTERM to FrankenPHP, SIGKILL after 5 s

Checked with test overrides (own data folder and Keychain entry): ready after about 3 s, pages 200, quit stops
the server and frees the port, backups with a quote in the path. Your real data was moved (4.4) and the app
starts with it. Still to try: a TAN fetch, a price update, the FinTS dialog, Open at Login.

### 4.2 Signing and distribution

- Without signing and notarization, Gatekeeper blocks the app on other Macs (on your own Mac you can allow it once).
- Signing needs an **Apple Developer account** (paid, per year): `codesign` with hardened runtime,
  `xcrun notarytool`, `stapler`.
- Distribution as `.dmg`. Update = replace the app; the data directory stays, migrations and backup run on start.

### 4.3 Backups

Done (2026-12-22), all with `VACUUM INTO` in `<data dir>/backups`:

- before pending migrations (4.1), last 5
- daily `moneymate-<date>.db` after the first request of a day (no cron or timer: data only changes
  through requests), last 14; a failure is logged and never breaks a page
- "Export backup" in Settings downloads a fresh copy; the section shows the folder, the last daily backup and
  the reminder that the key (`bin/moneymate-keychain show-key`) belongs with every backup

Restore: quit the app, replace `moneymate.db` with the copy, delete `moneymate.db-wal` and `moneymate.db-shm`,
start the app.

### 4.4 Moving your data into the app

Once: your secrets into the Keychain (`bin/moneymate-keychain import`), then `var/data_dev.db` (with the app
stopped) to `~/Library/Application Support/MoneyMate/moneymate.db`, and `var/bank-logos/` to the same folder.

### 4.5 App window (done 2026-12-22)

The app opens its own window (`src/MacApp/MainWindow.swift`, WKWebView) instead of the browser. It opens at
launch with "Starting MoneyMate…" and loads the app when the server answers; errors show there and as a dialog.

- only `http://127.0.0.1:<port>` loads in it; other links open in the default browser; no JS bridge
- downloads (Export backup) through a save panel, JS alert/confirm as sheets
- normal Dock app (no menu bar icon); closing the window (⌘W) quits the app and stops the server
- View: reload ⌘R, back/forward ⌘[ ⌘], zoom; Server: Open in Browser ⇧⌘B
- size and position are remembered; a second start or a click in Finder brings it to the front
- app icon drawn by the app itself (`--render-icon`), turned into `AppIcon.icns` by the build

---

## Decisions (2026-12-22)

1. Own Mac only: ad-hoc signing, no Apple Developer account, no notarization.
2. Apple Silicon only (the official FrankenPHP binary).
3. Native app (Swift, built with the Command Line Tools' `swiftc`, no Xcode project). First a menu bar app,
   changed the same day: a normal Dock app with its own window, quits when the window closes.
4. Classic mode, no worker mode for the first version.
5. Later, optional: an own app window (`WKWebView` in the same Swift app) instead of the default browser.
   Not Electron: it would ship a second browser engine (~150 MB) next to FrankenPHP.
