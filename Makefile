css-install:
	@bin/css.sh install

css:
	@bin/css.sh build

css-watch:
	@bin/css.sh watch

up:
	@docker-compose -f docker-compose.dev.yml up -d || :
	@docker-compose -f docker-compose.dev.yml exec platform composer install || :
	@chmod -R 0777 plugin || :
	@chmod -R 0777 public/resource || :
	@chmod -R 0777 theme || :
	@chmod -R 0777 var || :
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phinx migrate
	@bin/css.sh build || :

down:
	@docker-compose -f docker-compose.dev.yml down

demo:
	@docker-compose -f docker-compose.dev.yml exec platform php scheme/demo.php

run-test:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phpunit --color=always --configuration phpunit.xml

run-coverage:
	@docker-compose -f docker-compose.dev.yml exec platform ./bin/coverage.sh $(ARGS)

run-stan:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress

run-lint:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php

migrate-up:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phinx migrate

migrate-down:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phinx rollback

migrate-create:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phinx create

migrate-status:
	@docker-compose -f docker-compose.dev.yml exec platform ./vendor/bin/phinx status

run-e2e:
	cd tests/e2e && npm install --no-audit --no-fund && npx playwright install chromium && npx playwright test
