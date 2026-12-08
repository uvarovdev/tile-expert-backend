.PHONY: up down test integration logs
up:
	docker compose up -d --build
down:
	docker compose down
test:
	docker compose run --rm --no-deps app php tests/unit.php
integration:
	docker compose exec -T app php tests/integration.php
logs:
	docker compose logs -f
