# Tile Expert — backend test assignment

PHP 8.4 and MySQL 8.4 in Docker Compose.

## Start

```sh
cp .env.example .env
docker compose up -d --build
```

API: http://localhost:8080. Ports are configurable in `.env`.

## Implemented endpoints

- `GET /health` — database readiness.

See [database review](docs/database.md). Synthetic data only. The database initializes on a new volume. Local development service; not for production exposure.
