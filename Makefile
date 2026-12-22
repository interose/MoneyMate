PHP ?= php
COMPOSER ?= composer
SYMFONY ?= symfony

.PHONY: install
install:
	$(COMPOSER) install
	$(PHP) bin/console importmap:install

# SQLite: migrate creates the database file (doctrine:database:create is not supported).
.PHONY: prepare-db
prepare-db:
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction

.PHONY: load-test-data
load-test-data:
	$(PHP) bin/console doctrine:fixtures:load

.PHONY: reset-db
reset-db:
	$(PHP) bin/console doctrine:database:drop --force
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction
	$(PHP) bin/console doctrine:fixtures:load --no-interaction

.PHONY: run
run:
	$(SYMFONY) server:start -d

.PHONY: clean
clean:
	rm -rf var/cache/*
	rm -rf var/log/*
	rm -rf var/tailwind/*

# Production build for the Mac app in build/app (bin/build-app): no dev packages, no secrets, read-only
.PHONY: build-app
build-app:
	bin/build-app

# The Mac app in build/MoneyMate.app (bin/build-macos-app): menu bar app, FrankenPHP, the build; ad-hoc signed
.PHONY: app
app:
	bin/build-macos-app



# Test database (its own SQLite file): deleted, migrated and filled with the fixtures, then PHPUnit.
# Every functional test runs in a transaction that is rolled back, so the fixtures stay as loaded.
.PHONY: test
test:
	@$(PHP) bin/console dbal:run-sql --env=test "SELECT sqlite_version()" >/dev/null 2>&1 \
		|| { echo "The test database is not SQLite: set DATABASE_URL in .env.test.local (see doc/macos-app-plan.md)."; exit 1; }
	$(PHP) bin/console doctrine:database:drop --env=test --force
	$(PHP) bin/console doctrine:migrations:migrate --env=test --no-interaction
	$(PHP) bin/console doctrine:fixtures:load --env=test --no-interaction
	$(PHP) bin/phpunit
