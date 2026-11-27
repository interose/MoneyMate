PHP ?= php
COMPOSER ?= composer
SYMFONY ?= symfony

.PHONY: install
install:
	$(COMPOSER) install
	$(PHP) bin/console importmap:install

.PHONY: prepare-db
prepare-db:
	$(PHP) bin/console doctrine:database:create --if-not-exists
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction

.PHONY: load-test-data
load-test-data:
	$(PHP) bin/console doctrine:fixtures:load

.PHONY: reset-db
reset-db:
	$(PHP) bin/console doctrine:database:drop --force
	$(PHP) bin/console doctrine:database:create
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



# Test database (<db>_test): created and migrated if needed, fixtures reloaded, then PHPUnit.
# Every functional test runs in a transaction that is rolled back, so the fixtures stay as loaded.
.PHONY: test
test:
	$(PHP) bin/console doctrine:database:create --env=test --if-not-exists
	$(PHP) bin/console doctrine:migrations:migrate --env=test --no-interaction
	$(PHP) bin/console doctrine:fixtures:load --env=test --no-interaction
	$(PHP) bin/phpunit
