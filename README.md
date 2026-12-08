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
- `GET /api/price?factory=marca-corona&collection=arteseta&article=k263-arteseta-camoscio-s000628660` — retail price in EUR.
- `GET /api/orders/statistics?group_by=month&page=1&per_page=20` — grouped order counts.
- `GET /api/orders/1` — order detail.
- `POST /soap` and `GET /soap?wsdl` — SOAP order creation.
- `GET /api/orders/search?q=arte%2A` — Manticore wildcard search.

See [database review](docs/database.md). Synthetic data only. The database initializes on a new volume. Local development service; not for production exposure.

The price endpoint uses an internal headed Chromium service (Playwright/Xvfb) and extracts the selected article from the page state. No external browser port, imported cookies or cached prices. Upstream failures return 502; one concurrent request is supported.
