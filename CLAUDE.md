# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

MoneyMate is a self-hosted personal finance manager (Symfony 8.2, PHP 8.4+). It connects to real bank accounts via FinTS/HBCI (`nemiah/php-fints`, `dev-master` pinned to a commit in `composer.json`: update it on purpose, on its own, never as a side effect of `composer update -W`) to fetch transactions and holdings, and stores bank credentials encrypted at rest. Treat it as a security-sensitive codebase.

## Stack

- Symfony 8.2, Doctrine ORM 3 / DBAL 4 (DoctrineBundle 3: native lazy objects, no proxy config), Doctrine Migrations, `beberlei/doctrineextensions`
- Frontend: Stimulus + Turbo + Symfony UX (Live Components, Twig Components), Tailwind via `symfonycasts/tailwind-bundle`, Highcharts. Assets are served by AssetMapper/importmap. There is **no Node/webpack build step**.
- PHPUnit 9.5 via `symfony/phpunit-bridge`, plus DoctrineFixturesBundle + FakerPHP for fake data
- DB: **SQLite only** (the MySQL data was moved over with a one-time import, see `doc/macos-app-plan.md`). One file per environment, e.g. `var/data_dev.db` / `var/data_test.db` via `DATABASE_URL`. `SqliteSetupMiddleware` (`src/Lib/Database`) turns on foreign keys, WAL and `busy_timeout` per connection. `TRANSACTION` is an SQLite keyword: the `Transaction` entity lives in the table `bank_transaction`. Raw SQL uses SQLite functions (`strftime`, `x IS NULL`); DQL `MONTH()`/`YEAR()` come from `DoctrineExtensions\Query\Sqlite`. German text (`SqliteText`, registered by the middleware): `LIKE` ignores case and accents and treats ß as ss (SQLite's own only knows ASCII); columns mapped with `options: ['collation' => 'NOCASE']` sort in German order because the middleware replaces `NOCASE`. New text columns that lists are sorted by get this collation too; never index such a column (its order would differ between the app and tools without the middleware). SQLite has no decimal type: `SqliteDecimalType` (replaces Doctrine's `decimal` in `doctrine.yaml`) hands decimals to PHP as plain strings (`0.000001`, never `1.0E-6`); precision is that of a float (about 15 significant digits). No database server: `compose.yaml` only runs Mailpit.
- Timezone: always `Europe/Berlin` (`Kernel::TIMEZONE`, set in `Kernel::boot()`), not PHP's default UTC. Datetimes stored before 2026-12-22 were written in UTC.
- Data directory: everything the app writes (cache and logs via `Kernel`, sessions, bank logos, in the Mac app also the database) goes to `MONEYMATE_DATA_DIR`, default `var/`. Services get it as `%app.data_dir%` (resolved at runtime, never compiled in). Never write into the code folder (`public/` included): it is read-only in the Mac app. The compiled container lives there too (its paths are compiled in, so it can't ship prewarmed); prod doesn't notice code changes, so the cache is cleared when the app is updated.

## Commands

The local workflow goes through the `Makefile`. Use these targets over ad hoc `bin/console` calls when one exists:

- `make install`: `composer install` + `importmap:install`
- `make prepare-db`: run migrations (this creates the SQLite file; `doctrine:database:create` is not supported for SQLite)
- `make load-test-data`: load `AppFixtures` (Faker data)
- `make reset-db`: delete the database file, migrate and load fixtures (destroys local data)
- `make run`: `symfony server:start -d` (needs the Symfony CLI)
- `make clean`: clear `var/cache`, `var/log`, `var/tailwind`
- `bin/moneymate-start` (in a build): starts the Mac app's server with FrankenPHP (`Caddyfile`, `config/php/moneymate.ini`): data dir, CA certificates, cache clear on a new build, backup before pending migrations (`backups/`, last 5), migrations, key check, then `frankenphp run` on `127.0.0.1:8180`. Run it through `bin/moneymate-keychain run`.
- `make app`: `build/MoneyMate.app` (`bin/build-macos-app`): a Dock app with one window, closing it quits and stops the server (`src/MacApp/*.swift`, Swift/AppKit/WKWebView, compiled with `swiftc`, not PHP; the window loads only the local server, other links open in the browser, downloads go through a save panel, no JS bridge), the official FrankenPHP binary (version and SHA-256 pinned in the script, cached in `var/frankenphp/`) and the production build; ad-hoc signed, own Mac only. The app runs `bin/moneymate-keychain run bin/moneymate-start`; for tests it takes `MONEYMATE_DATA_DIR`, `MONEYMATE_KEYCHAIN_SERVICE`, `MONEYMATE_PORT`, `MONEYMATE_NO_WINDOW=1` from the environment (start `Contents/MacOS/MoneyMate` directly), so tests never touch the real Keychain entry or data folder.
- `make build-app`: production build for the Mac app in `build/app` (`bin/build-app`): files git knows about without `.env*`/tests/docs, a generated `.env` without secrets, no dev packages, compiled assets. It runs read-only; the secrets (`APP_SECRET`, `APP_DB_ENCRYPTION_KEY`, `PRODUCT_NAME`) come from the environment. Prod logs to `<data dir>/log/prod-<date>.log` (14 days).

Tailwind: `.symfony.local.yaml` starts a `tailwind:build --watch` worker together with the Symfony server. Without the Symfony CLI, run `bin/console tailwind:build --watch` yourself.

Tests: `make test` (refuses to run unless the test `DATABASE_URL` is SQLite, then deletes the test database file, migrates, loads `AppFixtures`, runs `bin/phpunit`), or a single test with `bin/phpunit --filter testName tests/Path/To/FooTest.php`. PHPUnit 9.5.
- Functional tests extend `tests/Support/AppWebTestCase`: the client keeps its kernel, every test runs in a DB transaction that is rolled back, `TestData` builds entities, `withSession()` seeds FinTS results, `csrfToken()` / `reload()` help with forms and detached entities.
- Tests never contact a bank or the internet: in `test` the HttpClient answers every request with 503 (`NoNetworkResponseFactory`), and FinTS routes are only tested via results prepared in the session. Don't add tests that run `FinTsSymfonyAdapter` against a bank.
- Unit tests live next to the code they cover (`tests/Lib/...`, `tests/Service/...`).

Other commands: `bin/console app:stock-import` (stock champion import, `src/Command/StockImportCommand.php`), `bin/console app:prices:update` (daily closes of all depot assets and the benchmark; cron after the US close, server time Europe/Berlin: `0 23 * * 1-5 cd /path/to/MoneyMate && php bin/console app:prices:update --no-debug`; `--no-debug` does not notice code changes, so run `cache:clear --no-debug` after every update of the app).

Linting: **no PHP-CS-Fixer config, PHPStan or Rector is set up**, and the Makefile has no `cs-check`/`cs-fix`/`stan` target. Don't invent one. Write code in Symfony coding style (`@Symfony`). If you want to add tooling, ask first and wire it into the Makefile.

## Architecture

### FinTS / TAN flow (`src/Lib/FinTs`)

All bank communication goes through `FinTsSymfonyAdapter`. Callers never touch `Fhp\FinTs` directly.

- `FinTsFactory::create()` is a pure static constructor. The adapter's `buildFints()` decrypts the credentials from the `Account` and selects the TAN mode/medium.
- The public operations are `getSubaccounts(Account)`, `getStatementsOfAccount(SubAccount, from, to)` and `getStatementsOfHolding(SubAccount)`; statement operations remember the `subAccountId` in the pending operation args. Each one starts with `clearPendingState()`, then logs in and runs the action. If the bank wants a TAN at login **or** on the action, the adapter persists state to the **session** and throws `TanRequiredException`, which carries a `FinTsTanChallenge`.
  - `FinTsPendingOperation` (session key `fints_pending_op_{accountId}`) records which `FinTsOperation` enum case was in flight, plus its scalar args. It is written once.
  - `FinTsPendingDialog` (`fints_pending_dialog_{accountId}`) holds `FinTs::persist()` plus the serialized action. It is re-persisted after **every** poll.
- The browser polls `AccountController::tanPoll` (`/account/tan-poll/{id}`) through `assets/controllers/account_tan_poll_controller.js` (UI: `templates/account/_tanChallenge.html.twig`). The response is 202 while the TAN is still pending, 502 when the bank can't be reached. Once resolved, the controller reloads its `resumeUrl` into the surrounding turbo-frame (or the page). That route calls `checkPending()`, which resumes the dialog, finishes the original operation and stores the result under `fints_result_{op}_{accountId}`.
- The originating controller then calls `consumeResult($account, $op) ?? $adapter->getX(...)` (see `SettingsAccountWizardController::loadSubAccounts` and `AccountController::updateAccountStatements`, which renders the TAN box / import result into the `transaction-list` frame). This pattern repeats for every TAN-gated page.
- Only app confirmations (decoupled TAN modes) are supported; a TAN to type in is shown as "not supported yet".
- To add a new bank operation, add a `FinTsOperation` case, a public method plus a private `fetch*` method, and a branch in the `match` inside `checkPending()`.
- Bank code `50010517` has a hard-coded `NoPsd2TanMode` in `getTanModes()`.

### Transaction import (`src/Lib/Transaction`)

`ImportHandler::import()` takes `Fhp` transactions for a `SubAccount`. It does the following:

1. Skips unbooked transactions.
2. Dedupes on an md5 `checksum` over the transaction fields plus the sub-account number. Changing `generateChecksum()` breaks dedupe against existing rows.
3. Converts the amount to integer cents (rounded).
4. Assigns a category through `CategoryEvaluator`.

`CategoryEvaluator` loads the **active** rules ordered by priority (1 = highest), then id, and returns the category of the first match. Matching lives in `RuleMatcher`, shared with the rule preview: `TYPE_SIMPLE` = case-insensitive "contains"; `TYPE_REGEX` = pattern without delimiters plus `flags` (`i` case-insensitive, `m` multiline, `w` whole field); old patterns written as `/…/i` still work. A rule looks at payee, purpose, payee + purpose or IBAN (`TRANSACTION_FIELD_*`). `RuleManager` tests rules against the last 12 months (preview, match counts, "assign to uncategorized now").

### Credentials encryption

`Account` (a bank connection) stores the username, password, TAN mechanism and TAN medium encrypted. Their getters and setters take the `EncryptionService` as an argument, for example `getPassword(EncryptionService $crypto)` and `setPassword($plain, $crypto)`. You never read the raw property; `AccountManager` does the writing. The Börsenverlag password in the settings is encrypted too (`SettingsManager::getStockPublisherPassword()`). `EncryptionService` uses AES-256-CTR, and its key comes from `APP_DB_ENCRYPTION_KEY` (wired in `config/services.yaml`). AES-CTR has no integrity check, so `EncryptionKeyCheck` guards the key: the setting `encryptionKeyCheck` holds an HMAC fingerprint of it; the first time it is stored only if every stored credential decrypts to readable text. With another key, encrypt/decrypt throw `EncryptionKeyMismatchException` (page `error/encryption_key.html.twig`, 503), checked once per request (`ResetInterface`). `bin/console app:encryption-key:check` runs the check. Fixtures use the container's `EncryptionService`, never a key of their own.

Secrets of the Mac app (`APP_SECRET`, `APP_DB_ENCRYPTION_KEY`, `PRODUCT_NAME`) live in the macOS Keychain (service `MoneyMate`), managed by `bin/moneymate-keychain` (`status`, `init`, `import`, `set`, `run`, `show-key`); values never go on a command line or into a file.

### Turbo frame redirects

`assets/app.js` adds a `Turbo-Frame-Redirect` header to frame requests. `TurboFrameRedirectSubscriber` then turns any redirect response to such a request into `204` + `Turbo-Location`, and the JS performs a full Turbo visit. That lets controllers inside a frame just `redirectToRoute(...)`, like the settings forms and the account wizard (step1 → step2 → step3) do.

### Accounts

- An `Account` has `SubAccount`s (one per IBAN). `SubAccount::$usage` (`SubAccountUsage`: checking = Girokonto, savings, depot, unused; column `account_usage`) says what is fetched. Exactly one enabled Girokonto is the **main account** (setting `mainAccount`, via `SubAccountManager::setMain()`, read with `SettingsManager::getMainAccount()`). It alone feeds Transactions, Overview, Categories and the rule test: the household queries in `TransactionRepository`/`CategoryRepository` take the main account as parameter. Other Girokonten only serve as a depot's clearing account.
- Wizard (`SettingsAccountWizardController`): 1 connection + login, 2 TAN mode/medium (loaded from the bank, `account_tan_setup_controller.js`), 3 usage per account (all accounts the bank reports are added; the main account is only set on the accounts page, the wizard never changes it). The bank's account list is kept in the session (`wizard_subaccounts_{id}`).
- `BankLogoFetcher` (`src/Lib/Bank`) guesses the website from the FinTS host and stores the biggest icon in the data directory (`bank-logos/`); `Account::$logoPath` is the file name, `BankLogoController` (`/bank-logo/{file}`) serves it.
- A connection can only be removed while it has no imported transactions.

### Depot (`src/Lib/Depot`, `src/Lib/Market`)

Tables (diagram: artboard "Depot — Datenmodell" in the MoneyMate Redesign canvas):

- `asset`: one row per ISIN (WKN, name, `AssetType` guessed from the name and editable on the position page, Yahoo `ticker`, `price_currency`, `ticker_checked_at`). Everything else points here.
- `holding_snapshot`: the bank's depot listing (FinTS `getStatementsOfHolding`) per position and **day**; a second fetch on the same day replaces that day (`HoldingImporter`). Quantity/prices are `decimal` strings, `value` is cents.
- `asset_transaction`: buy/sell/dividend (`AssetTransactionType`) of a depot; `amount` cents, always positive; `transaction_id` links the bank booking it was recognized in (null = entered by hand); `ignored` keeps a wrong recognition linked so it is not picked up again.
- `asset_price`: daily closes (also of the benchmark), stored in chunks by `AssetPriceRepository::store()`.
- `SubAccount::$clearingAccount`: the depot's Verrechnungskonto; null = main account.

Flow:

- "Fetch holdings" (`DepotController::fetch`): step 1 holdings, step 2 (`fetchBookings`) statements of a separate clearing account (`CLEARING_DAYS`), each with its own TAN step; then `BookingMatcher::match()`.
- `BookingMatcher` links unlinked bookings of the clearing account that name a held asset's ISIN (also glued, e.g. `ISINIE00BYZK4552ISHS`) or WKN (whole word); unknown ISINs in depot bookings create the asset (`AssetResolver`, check digit validated). Type from direction + wording (`BUY_WORDS`, `SELL_WORDS`, `DIVIDEND_WORDS`, `SKIP_WORDS`); tuned to ING texts. Also runs after statement import and after saving depot settings.
- `HoldingValuator`: current value of a position = pieces of the last listing × latest close if that is newer than the listing, otherwise the bank's value. Closes not in EUR: bank value × latest close / close on the listing day (no FX feed; no close that day = bank's value). Every depot value on the pages goes through it; `holding_snapshot.value` stays the bank's.
- `DepotManager` builds the Depot page (positions sortable via `sort`/`dir`, whitelist `POSITION_SORTS`), the position page (`/depot/{id}/position/{isin}`), the Overview tile and the dividend forecast (last 12 months of held positions, +1 year). `ReturnCalculator`: XIRR from the bookings + today's value, shown only when the recorded buys cover 95 % of the bank's cost basis and span 90 days.
- Prices: `PriceProvider` interface, `YahooPriceProvider` (unofficial API: plain requests, 0.4 s apart, one retry, cookie+crumb only as last resort, 429 → `PriceProviderException` code 429 and the run stops), `PriceUpdater` (ticker lookup once by ISIN, history from a week before the first activity, then only missing days plus the last 7 again, because a close stored during trading hours is not final; benchmark `IE00B4L5Y983` as `EUNL.DE`, in EUR like the bookings, from the oldest booking). Tickers can be set by hand on the position page (Edit). Benchmark comparison = the same bookings bought/sold in the benchmark.
- Country and sector of stocks (`Asset::$country` ISO code, `$sector`): `PriceUpdater::updateProfiles()` asks `PriceProvider::profile()` (Yahoo `assetProfile`, needs the cookie+crumb session) for held stocks at the end of `updateAll()`, fills only empty fields and never fails the run; editable in the asset dialog. `StockComposition` groups the single stocks (no ETFs/funds) for the card "Stocks by"; the currency comes from the country (`Country::currency()`), not from the listing.
- `HouseholdAverage` (`src/Lib/Transaction`): average income, spending and saving per month of the main account (last 12 full months). Categories with `Category::$savings` (switch on the Categories page) are money put aside and left out of income and spending here; the Overview still counts them.
- `DividendCoverage`: expected dividends against that average spending and the biggest category group they pay for.
- Goal & planning `/depot/plan` (`PlanManager`, `PlanType`, `plan_chart_controller.js`): assumptions are settings (`SETTING_PLAN_*`, cents/percent as strings, empty saving = Ø buys − sells of 12 months); `PlanningCalculator` is pure arithmetic (goal = gap × 12 / withdrawal rate, projection to 2050 at 3/5/7 %). It also feeds the goal tile of the Depot page. `Asset::$ter` (percent per year) is entered by hand. Keep the note "calculator, not investment advice".
- Bookings page `/depot/{id}/bookings` (`DepotBookingController`, `DepotBookingManager`): add, edit, ignore/restore.


Open points: TTWROR (needs quantities per day).

### Settings and other features

- Backups (`src/Lib/Backup/DatabaseBackup`): `VACUUM INTO` on a connection of its own, in `<data dir>/backups`. Daily `moneymate-<Y-m-d>.db` after the first request of a day (`DailyBackupSubscriber`, `kernel.terminate`, parameter `app.daily_backup`, off in tests), the last 14 kept; "Export backup" in Settings (POST + CSRF, temporary copy deleted after sending); `bin/moneymate-start` adds one before pending migrations (last 5). Restore: quit the app, replace `moneymate.db` with the copy, delete `moneymate.db-wal` and `moneymate.db-shm`. The key (`bin/moneymate-keychain show-key`) belongs with every backup.
- `SettingsManager` is a key/value store over the `Setting` entity, exposed to Twig through `SettingsExtension` (explicitly wired in `services.yaml`). Services that cache per request (`SettingsManager`, `CategoryEvaluator`, `RuleManager`) implement `ResetInterface`.
- `OverviewManager` builds the Overview (`/`): KPIs, 12-month trend (Highcharts, `dashboard_chart_controller.js`), groups with `showOnOverview`, fixed-cost groups. `CategoryManager` does the Categories page (budgets in cents on `CategoryGroup::$budget`, `PALETTE`).
- `src/Lib/Stock` (`ChampionImporter`, `ChampionUpdater`) backs `StockController` and the import command.
- `TransactionRepository::getMonthlyTotals` is the reference example of raw SQL. Use raw SQL only when DQL can't express the query.

## Directory conventions (follow the existing structure, don't add new top-level dirs)

- `src/Entity`: attribute mapping, nullable typed properties, classic getters, and fluent setters that return `static`. No constructor promotion.
- `src/Repository`: one `ServiceEntityRepository` per entity. Query methods return arrays or scalars.
- `src/Controller`: thin controllers with `#[Route]` attributes only. Delegate logic to `Lib/Manager` or `Lib/<Domain>`.
- `src/Lib/Manager`: orchestration services. New ones should be `final class` with constructor-promoted `private readonly` deps (match `AccountManager`).
- `src/Lib/<Domain>` (`Bank`, `Depot`, `FinTs`, `Market`, `Stock`, `Transaction`): domain logic grouped by feature. New domain logic goes here, not into `Service/`.
- `src/Service`: narrow infrastructure services only (currently `EncryptionService`).
- `src/Form`: one `AbstractType` per form. Use `LiveCollectionType` where existing forms already do (`TransactionType`, rendered by the `SplitTransactionForm` live component).
- `assets/controllers/*_controller.js`: Stimulus controllers with snake_case names, auto-registered by StimulusBundle (`controllers.json` only configures UX package controllers). Keep them small.
- `migrations/`: generated only, never hand-edit a committed migration. The history starts at the SQLite baseline `Version20261221142131`; the MySQL migrations before it were removed with the switch (still in git history).

## UI / Graphite redesign

All pages use the "Graphite" design. The frame is `base.html.twig` (fonts, `data-theme` from the `mm_theme` cookie: dark | light | system, set via `theme_controller.js` in Settings) and `_navigation.html.twig` (`main_nav` array, logo per theme, main-account card). There is no Flowbite and no Font Awesome; icons are inline SVG paths. `/styleguide` (dev only, `StyleguideController`, `templates/styleguide/index.html.twig`) shows every token and base component and is the reference; extend it when adding a component.

- Colours: CSS variables in `assets/styles/app.css`, exposed as Tailwind colours `mm-*` (`bg-mm-surface`, `text-mm-muted`, `bg-mm-accent/15`). Dark is the default; `data-theme="light"` on a wrapper switches. Don't use Tailwind's gray/slate/white or `dark:` variants; everything goes through `mm-*` so both themes work.
- Category groups and charts use the 12-bit rainbow (`bg-rainbow-1` … `12`); the group's hex is stored on `CategoryGroup::$color`. Over budget is `rainbow-2`.
- Fonts: Inter (`font-ui`, also `font-sans`) for the interface, JetBrains Mono (`font-num`, also `font-mono`) for dates, amounts, IBANs and patterns; both are self-hosted in `assets/fonts` (`@font-face` in `app.css`, OFL licences next to them); never load anything from a CDN, the app must work offline.
- Amounts: integer cents through the `|money` filter (`MoneyExtension`; `|money(true)` adds `+`) or `<twig:Ui:Amount cents="…">`.
- Components (anonymous, `templates/components/Ui/`): `Ui:PageHeader`, `Ui:Button` (variant primary|secondary|ghost|danger, size md|sm, `href` renders a link), `Ui:Badge` (`tone`), `Ui:CategoryChip`, `Ui:Amount`, `Ui:Card`, `Ui:StatCard`, `Ui:Notice`, `Ui:EmptyState`, `Ui:ModalPanel` (content of the global `mdl` modal), `Ui:FetchProgress` (box shown in a frame while a bank or price fetch runs, with `fetch_progress_controller.js`).
- The Mac app's window is WebKit (like Safari), not Chrome: check new UI there too. WebKit ignores `position: relative` on `<tr>`; a row-covering link (`after:absolute after:inset-0`) needs `[transform:translateX(0)]` on the row (rules list).
- Tables: `.mm-grid-wrap`/`.mm-grid` (dense 26 px ExtJS-style grid, `.date`, `.num`, `aria-selected` row) is **only** for the transaction table. Every other table (rules, categories, accounts, champions, overview lists) uses `.mm-table-wrap`/`.mm-table` (46 px rows, padding, horizontal rules only, `.num`, `.actions`, `aria-disabled` row; `.mm-table-compact` = 38 px inside cards).
- List pages with search and filters (Stock, Rules) put the controls in a GET form outside a `data-turbo-action="advance"` turbo-frame; controls inside the frame join it via `form="…"` (`search_filter_controller.js`). Settings-like pages save on change (`autosubmit_controller.js`).
- Modals: link with `data-turbo-frame="mdl"`; the response wraps its content in `<turbo-frame id="mdl">`, usually with `Ui:ModalPanel`. A wide modal marks its root with `.mm-modal-wide` (rule editor). Inside `<twig:…>` content blocks, macros must be imported again.
- Confirmations: never `window.confirm()`. Put `data-turbo-confirm="Question?"` on the form or its submit button, optionally with `data-confirm-text` and `data-confirm-label`; `assets/confirm_dialog.js` asks in `_confirmDialog.html.twig`.
- Forms: `form/layout.html.twig` gives unstyled fields the `mm-*` classes; most templates render fields by hand.
- Other CSS classes: `.mm-segmented` (filter pills, `aria-pressed`/`aria-current`), `.mm-label`/`.mm-input`/`.mm-help`/`.mm-error`, `.mm-dropdown*` (searchable category dropdown), `.mm-switch`, `.mm-kbd`.

## Conventions

- Money is stored as integer cents (`Transaction::$amount`, `getAmountAsCurrency()`). Never use floats for monetary fields.
- Autowiring is on. Add explicit config in `services.yaml` only for env vars or ambiguous interfaces.
- Schema changes: edit the entity, run `bin/console make:migration`, review the SQL, then run `bin/console doctrine:migrations:migrate`. Never use `doctrine:schema:update --force`.
- Delete dead code outright instead of commenting it out.
- Validate everything from the query string that ends up in DQL (sort columns, directions, filter fields) against a whitelist.

## Security rules

- Never read, print or edit `.env`, `.env.local` or `.env.dev`. They hold real secrets (DB credentials, the encryption key).
- Never log, dump or commit decrypted credentials, and never put them in fixtures.
- No login: the app relies on running only on this Mac. `trusted_hosts` (framework.yaml) accepts only `127.0.0.1` / `localhost` / `[::1]` (DNS rebinding); `CrossSiteRequestSubscriber` refuses requests from other websites for every route (`Sec-Fetch-Site`, fallback `Origin`; a link from another site only opens `/`) and sets the security headers (no framing, `Cross-Origin-Resource-Policy`); the session cookie is `SameSite=Strict`. Keep CSRF tokens on every POST anyway, including ones sent from JS (`set-category`).
- `Lib/FinTs` talks to real banks and can trigger real TAN challenges. Don't run these flows against live credentials to "test something". Use mocks or `AppFixtures` data instead.

## Sanity checks before finishing

- Entity/mapping changes: `bin/console doctrine:schema:validate`
- Routing/DI changes: `bin/console lint:container`, `bin/console debug:router`
- Twig changes: `bin/console lint:twig templates/`
- Tests: `make test`
