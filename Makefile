.PHONY: help build up down restart logs shell composer migrate fetch-rates worker test

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

init: up ## Initialize project (build, install, migrate)
	@echo "Waiting for services to start..."
	@sleep 15
	@$(MAKE) composer
	@$(MAKE) migrate
	@echo "Project initialized! API available at http://localhost:8080"

up: ## Start all containers
	docker-compose up -d

down: ## Stop all containers
	docker-compose down

restart: down up ## Restart all containers

logs: ## Show logs
	docker-compose logs -f

shell: ## Open shell in PHP container
	docker-compose exec php sh

composer: ## Run composer install
	docker-compose exec php composer install

migrate: ## Run database migrations
	docker-compose exec php php bin/console doctrine:migrations:migrate --no-interaction

DAYS ?= 180
fetch-rates: ## Fetch rates (usage: make fetch-rates DAYS=90)
	docker-compose exec php php bin/console app:fetch-rates --days=$(DAYS)

cache-clear: ## Clear Redis cache
	docker-compose exec redis redis-cli FLUSHALL

test: ## Run tests
	docker-compose exec php ./vendor/bin/phpunit

