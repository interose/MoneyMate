# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

MoneyMate is a self-hosted personal finance manager (Symfony 7.4, PHP 8.2+). It connects to real bank accounts via FinTS/HBCI (`nemiah/php-fints`, `dev-master`) to fetch transactions and holdings, and stores bank credentials encrypted at rest. Treat it as a security-sensitive codebase.

## Stack

- Symfony 7.4, Doctrine ORM 3 / DBAL 3, Doctrine Migrations, `beberlei/doctrineextensions`
- Frontend: Stimulus + Turbo + Symfony UX (Live Components, Twig Components), Tailwind via `symfonycasts/tailwind-bundle`, Flowbite, Highcharts. Assets are served by AssetMapper/importmap. There is **no Node/webpack build step**.
- PHPUnit 9.5 via `symfony/phpunit-bridge`, plus DoctrineFixturesBundle + FakerPHP for fake data
- DB: `compose.yaml` provides Postgres 16. The README also lists MySQL/MariaDB as supported.

## Commands

The local workflow goes through the `Makefile`. Use these targets over ad hoc `bin/console` calls when one exists:

- `make install`: `composer install` + `importmap:install`
- `make prepare-db`: create the DB and run migrations
- `make load-test-data`: load `AppFixtures` (Faker data)
- `make reset-db`: drop, recreate, migrate and load fixtures (destroys local data)
- `make run`: `symfony server:start -d` (needs the Symfony CLI)
- `make clean`: clear `var/cache`, `var/log`, `var/tailwind`

Tailwind: `.symfony.local.yaml` starts a `tailwind:build --watch` worker together with the Symfony server. Without the Symfony CLI, run `bin/console tailwind:build --watch` yourself.

Tests: `bin/phpunit`, or run a single test with `bin/phpunit --filter testName tests/Path/To/FooTest.php`. `tests/` holds only `bootstrap.php` so far, so there is **no test suite yet**. Don't assume coverage for a change. New tests use PHPUnit 9.5 with Symfony's `WebTestCase`/`KernelTestCase`.

Other commands: `bin/console app:stock-import` (stock champion import, `src/Command/StockImportCommand.php`).

Linting: **no PHP-CS-Fixer config, PHPStan or Rector is set up**, and the Makefile has no `cs-check`/`cs-fix`/`stan` target. Don't invent one. Write code in Symfony coding style (`@Symfony`). If you want to add tooling, ask first and wire it into the Makefile.

## Architecture

### FinTS / TAN flow (`src/Lib/FinTs`)

All bank communication goes through `FinTsSymfonyAdapter`. Callers never touch `Fhp\FinTs` directly.

- `FinTsFactory::create()` is a pure static constructor. The adapter's `buildFints()` decrypts the credentials from the `Account` and selects the TAN mode/medium.
- The public operations are `getSubaccounts`, `getStatementsOfAccount` and `getStatementsOfHolding`. Each one starts with `clearPendingState()`, then logs in and runs the action. If the bank wants a TAN at login **or** on the action, the adapter persists state to the **session** and throws `TanRequiredException`, which carries a `FinTsTanChallenge`.
  - `FinTsPendingOperation` (session key `fints_pending_op_{accountId}`) records which `FinTsOperation` enum case was in flight, plus its scalar args. It is written once.
  - `FinTsPendingDialog` (`fints_pending_dialog_{accountId}`) holds `FinTs::persist()` plus the serialized action. It is re-persisted after **every** poll.
- The browser polls `AccountController::tanPoll` (`/account/tan-poll/{id}`) through `assets/controllers/account_tan_poll_controller.js`. The response is 202 while the TAN is still pending. That route calls `checkPending()`, which resumes the dialog, finishes the original operation and stores the result under `fints_result_{op}_{accountId}`.
- The originating controller then calls `consumeResult($account, $op) ?? $adapter->getX($account)` (see `SettingsAccountWizardController::loadSepaAccounts`). This pattern repeats for every TAN-gated page.
- To add a new bank operation, add a `FinTsOperation` case, a public method plus a private `fetch*` method, and a branch in the `match` inside `checkPending()`.
- Bank code `50010517` has a hard-coded `NoPsd2TanMode` in `getTanModes()`.

### Transaction import (`src/Lib/Transaction`)

`ImportHandler::import()` takes `Fhp` transactions for a `SubAccount`. It does the following:

1. Skips unbooked transactions.
2. Dedupes on an md5 `checksum` over the transaction fields plus the sub-account number. Changing `generateChecksum()` breaks dedupe against existing rows.
3. Converts the amount to integer cents.
4. Assigns a category through `CategoryEvaluator`.

`CategoryEvaluator` loads every `CategoryAssignmentRule` once and returns the first rule that matches on name or description. A rule is either an exact match (`TYPE_SIMPLE`) or a `preg_match` (`TYPE_REGEX`). The statement-update flow (`AccountController::updateAccountStatements`) is still a skeleton.

### Credentials encryption

`Account` stores the username, password, IBAN, account number, TAN mechanism and TAN medium encrypted. Their getters and setters take the `EncryptionService` as an argument, for example `getPassword(EncryptionService $crypto)` and `setPassword($plain, $crypto)`. You never read the raw property. `EncryptionService` uses AES-256-CTR, and its key comes from `APP_DB_ENCRYPTION_KEY` (wired in `config/services.yaml`).

### Turbo frame redirects

`assets/app.js` adds a `Turbo-Frame-Redirect` header to frame requests. `TurboFrameRedirectSubscriber` then turns any redirect response to such a request into `204` + `Turbo-Location`, and the JS performs a full Turbo visit. That lets controllers inside a frame just `redirectToRoute(...)`, like the settings forms and the account wizard (step1 → step2 → step3) do.

### Settings and other features

- `SettingsManager` is a key/value store over the `Setting` entity, exposed to Twig through `SettingsExtension` (explicitly wired in `services.yaml`).
- `src/Lib/Stock` (`ChampionImporter`, `ChampionUpdater`) backs `StockController` and the import command.
- `TransactionRepository::getTurnoverByMonth` is the reference example of raw SQL. Use raw SQL only when DQL can't express the query.

## Directory conventions (follow the existing structure, don't add new top-level dirs)

- `src/Entity`: attribute mapping, nullable typed properties, classic getters, and fluent setters that return `static`. No constructor promotion.
- `src/Repository`: one `ServiceEntityRepository` per entity. Query methods return arrays or scalars.
- `src/Controller`: thin controllers with `#[Route]` attributes only. Delegate logic to `Lib/Manager` or `Lib/<Domain>`.
- `src/Lib/Manager`: orchestration services. New ones should be `final class` with constructor-promoted `private readonly` deps (match `AccountManager`).
- `src/Lib/<Domain>` (`FinTs`, `Stock`, `Transaction`): domain logic grouped by feature. New domain logic goes here, not into `Service/`.
- `src/Service`: narrow infrastructure services only (currently `EncryptionService`).
- `src/Form`: one `AbstractType` per form. Use `LiveCollectionType` where existing forms already do (`TransactionType`, rendered by the `SplitTransactionForm` live component).
- `assets/controllers/*_controller.js`: Stimulus controllers with snake_case names, auto-registered by StimulusBundle (`controllers.json` only configures UX package controllers). Keep them small.
- `migrations/`: generated only, never hand-edit a committed migration.

## UI / Graphite redesign

The redesign ("Graphite") is the app frame: `base.html.twig` (fonts, `data-theme` from the `mm_theme` cookie: dark | light | system, set via `theme_controller.js`) and `_navigation.html.twig` (`main_nav` array, logo per theme, main-account card). Pages are migrated one by one; the old Tailwind names (`bg`, `elevated`, `card`, `accent`, `pink`, `green`) are temporarily mapped onto the Graphite variables and get removed once every page uses `mm-*`. Unmigrated pages still use `text-white` and only look right in the dark theme. `/styleguide` (dev only, `StyleguideController`, `templates/styleguide/index.html.twig`) shows every token and base component and is the reference; extend it when adding a component.

- Colours: CSS variables in `assets/styles/app.css`, exposed as Tailwind colours `mm-*` (`bg-mm-surface`, `text-mm-muted`, `bg-mm-accent/15`). Dark is the default; `data-theme="light"` on a wrapper switches. Don't use the old `bg`/`elevated`/`card`/`pink` tokens or Tailwind's gray/slate in migrated pages.
- Category groups and charts use the 12-bit rainbow (`bg-rainbow-1` … `12`); the group's hex is stored on `CategoryGroup::$color`. Over budget is `rainbow-2`.
- Fonts: Inter (`font-ui`, also `font-sans`) for the interface, JetBrains Mono (`font-num`, also `font-mono`) for dates, amounts, IBANs and patterns; both are loaded in `base.html.twig`.
- Amounts: integer cents through the `|money` filter (`MoneyExtension`; `|money(true)` adds `+`) or `<twig:Ui:Amount cents="…">`.
- Components (anonymous, `templates/components/Ui/`): `Ui:PageHeader`, `Ui:Button` (variant primary|secondary|ghost|danger, size md|sm, `href` renders a link), `Ui:Badge` (`tone`), `Ui:CategoryChip`, `Ui:Amount`, `Ui:Card`, `Ui:StatCard`, `Ui:Notice`, `Ui:EmptyState`, `Ui:ModalPanel` (content of the global `mdl` modal).
- Tables: `.mm-grid-wrap`/`.mm-grid` (dense 26 px ExtJS-style grid, `.date`, `.num`, `aria-selected` row) is **only** for the transaction table. Every other table (rules, categories, accounts, champions, overview lists) uses `.mm-table-wrap`/`.mm-table` (46 px rows, padding, horizontal rules only, `.num`, `.actions`, `aria-disabled` row; `.mm-table-compact` = 38 px inside cards).
- Other CSS classes: `.mm-segmented` (filter pills, `aria-pressed`), `.mm-label`/`.mm-input`/`.mm-help`/`.mm-error`, `.mm-dropdown*` (searchable category dropdown), `.mm-switch`, `.mm-kbd`.

## Conventions

- Money is stored as integer cents (`Transaction::$amount`, `getAmountAsCurrency()`). Never use floats for monetary fields.
- Autowiring is on. Add explicit config in `services.yaml` only for env vars or ambiguous interfaces.
- Schema changes: edit the entity, run `bin/console make:migration`, review the SQL, then run `bin/console doctrine:migrations:migrate`. Never use `doctrine:schema:update --force`.
- Delete dead code outright instead of commenting it out. The commented block in `AccountController` is leftover WIP, not a pattern to copy.

## Security rules

- Never read, print or edit `.env`, `.env.local` or `.env.dev`. They hold real secrets (DB credentials, the encryption key).
- Never log, dump or commit decrypted credentials, and never put them in fixtures.
- `Lib/FinTs` talks to real banks and can trigger real TAN challenges. Don't run these flows against live credentials to "test something". Use mocks or `AppFixtures` data instead.

## Sanity checks before finishing

- Entity/mapping changes: `bin/console doctrine:schema:validate`
- Routing/DI changes: `bin/console lint:container`, `bin/console debug:router`
- Twig changes: `bin/console lint:twig templates/`
- Tests (once they exist): `bin/phpunit`
