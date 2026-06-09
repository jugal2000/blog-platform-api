# Convenience targets for local development and pre-submission verification.
# Primary entrypoint: `make test` runs every check in sequence (mirrors E3).

.DEFAULT_GOAL := help
.PHONY: help install lint style style-fix migrate phpunit test

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

install: ## Install Composer dependencies
	composer install --no-interaction --prefer-dist

lint: ## php -l on every PHP file in app/ and routes/
	@echo "==> PHP syntax check (php -l)"
	@find app routes -name '*.php' -print0 | xargs -0 -n1 -P4 php -l > /dev/null && echo "OK: no syntax errors"

style: ## Check code style with Pint (no changes written)
	@echo "==> Pint style check"
	php artisan pint --test

style-fix: ## Apply Pint code-style fixes
	php artisan pint

migrate: ## Database integrity: fresh migrate + seed on the testing connection
	@echo "==> Database integrity (migrate:fresh --seed)"
	php artisan migrate:fresh --seed --env=testing

phpunit: ## Run the full PHPUnit suite
	@echo "==> PHPUnit"
	php artisan test

# Run every check in sequence. Any failing step aborts the run (non-zero exit).
test: install lint style migrate phpunit ## Run ALL checks: install, lint, style, migrate, tests
	@echo "==> All checks passed."
