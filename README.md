# Tile Expert — backend test assignment

A small PHP 8.4 application, MySQL 8.4, Manticore Search and Swagger UI. A small internal Playwright browser service loads public product pages. No PHP framework or Composer dependencies: HTTP transport, validation, persistence, external price fetching and indexing are separated into small classes.

## Start

Requirements: Docker Engine (Linux containers) and Docker Compose v2 or newer. Docker Desktop on Windows 11 is supported.

```sh
cp .env.example .env
docker compose up -d --build
```

On Windows PowerShell use `Copy-Item .env.example .env` instead of `cp` if preferred. Or `make up`. API: http://localhost:8080; Swagger UI: http://localhost:8081; WSDL: http://localhost:8080/soap?wsdl. Set `APP_PORT`, `SWAGGER_PORT`, `DB_PORT` and `SEARCH_PORT` in `.env` to change published ports. In Swagger UI, set the server `port` variable to the chosen `APP_PORT`. `SOAP_PUBLIC_URL` can override the generated WSDL address for remote deployments. Services are published to loopback for a local demonstration. Database schema and synthetic seed data are initialized on a fresh volume only.

## API

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/price?factory=...&collection=...&article=...` | Current retail price in EUR |
| GET | `/api/orders/statistics?group_by=month&page=1&per_page=20` | Counts by UTC day, month or year |
| POST | `/soap` | SOAP 1.1 CreateOrder |
| GET | `/soap?wsdl` | SOAP contract |
| GET | `/api/orders/{id}` | One order and its items |
| GET | `/api/orders/search?q=ceramic&page=1&per_page=20` | Manticore search |
| GET | `/health` | MySQL readiness |

### Price

```sh
curl 'http://localhost:8080/api/price?factory=marca-corona&collection=arteseta&article=k263-arteseta-camoscio-s000628660'
```

Illustrative response, reflecting the price visible on the supplied product page during review:

```json
{"price":59.99,"factory":"marca-corona","collection":"arteseta","article":"k263-arteseta-camoscio-s000628660"}
```

The price is fetched on demand, not hardcoded. The target is the Italian VAT-inclusive retail price before quantity discounts, in the site's displayed sales unit. Slugs are validated by PHP and the browser service. The browser navigates only to the fixed Tile.Expert article URL and verifies the final origin and path. Requests have timeouts and response size limits. The parser reads the selected article from the embedded appStore JSON, verifies its path and EUR currency, and uses priceEuroIt (not the package offer in JSON-LD or the quantity-discount price).

Direct cURL and headless Chromium requests received a Cloudflare managed challenge. A separate diagnostic using standard headed Chromium under Xvfb returned HTTP 200 and the correct price on Windows Docker Desktop. The internal browser service uses that normal browser mode with a fresh context per request, no session imports, no proxies and no challenge-solving logic. Its HTTP port is not published on the host. The service handles one request at a time; a concurrent request returns 503. Missing upstream articles return 404 when the upstream returns 404; blocked pages, unexpected markup or transport failures return 502. External availability is not guaranteed. The integrated browser service has been verified locally on multiple real article URLs; deterministic CI does not depend on upstream access.

### Statistics

```sh
curl 'http://localhost:8080/api/orders/statistics?group_by=month&page=1&per_page=2'
```

```json
{"group_by":"month","page":1,"per_page":2,"total":5,"total_pages":3,"data":[{"period":"2026-02","count":1},{"period":"2026-01","count":2}]}
```

Example assumes the initial seed only. Counts include all orders regardless of status. `total` counts distinct nonempty periods, not orders. Grouping is by full calendar period (not month number alone); periods are sorted newest first. Missing periods are omitted. Out-of-range pages return an empty `data` array. Maximum page size is 100. Invalid parameters return 400.

### SOAP order creation

```sh
curl 'http://localhost:8080/soap' -H 'Content-Type: text/xml; charset=utf-8' -H 'SOAPAction: urn:tile-expert:orders#CreateOrder' --data-binary @docs/create-order.xml
```

Returns a SOAP envelope with `CreateOrderResponse/id`. Required fields: `name`, `locale`, `pay_type`. Optional: `currency` (EUR default), `description`, `items` (zero to 100). For each item supply `article_id`, `amount`, `price`, `weight`, `packaging_count`, `pallet`, `packaging`. Decimal values are strings to avoid floating point conversion. Header, items and search outbox are persisted in one transaction. Validation errors return a SOAP Client fault; persistence failures return a Server fault. No payment operation is performed. The task does not define a full create payload, so this is an explicitly chosen minimal contract. Orders without items are treated as drafts for this demo; no checkout or payment workflow is implied. The task hints at REST resource reuse, but SOAP is a separate protocol with its own operation contract, so creation uses `/soap` and the REST routes remain read-only. Repeated SOAP requests create distinct orders; production integrations should define idempotency keys.

### Order detail and search

```sh
curl 'http://localhost:8080/api/orders/1'
curl 'http://localhost:8080/api/orders/search?q=ceramic'
curl 'http://localhost:8080/api/orders/search?q=arte%2A'
curl 'http://localhost:8080/api/orders/search?q=%2Aseta'
curl 'http://localhost:8080/api/orders/search?q=%2Atese%2A'
```

Order detail returns public metadata and items; token/hash and dedicated personal/banking fields are omitted. Do not use actual customer descriptions in this unauthenticated demo. Search uses name, number and description, with eventual consistency. The asterisk in the assignment is ambiguous (optional task or wildcard requirement), so both exact-token and prefix/suffix/infix wildcard queries are implemented. Wildcard terms need at least three letters/digits; `q=*` lists all indexed orders. Multiple terms use AND semantics, and hyphens separate terms. Arbitrary full-text operators are rejected. The indexer reads a durable transactional outbox, replaces documents by ID and acknowledges only after success. Restart after a failure retries pending rows. To requeue all current orders after a lost index: `docker compose exec app php bin/reindex.php`. External DB edits/deletions are not supported by the demo index synchronization; rebuild from an empty search volume if needed. Search result windows are limited to 10000; `total_relation=gte` means the count is a lower bound. No fallback to SQL LIKE.

## Tests

```sh
php tests/unit.php
docker compose run --rm --no-deps app php tests/unit.php
docker compose exec -T app php tests/integration.php
```

The integration test uses the seeded DB and adds a new synthetic order. Run it on a disposable local/test database, not production. It exercises HTTP, cross-year and leap-day statistics, pagination, empty statistics, errors, WSDL/SOAP, persistence, transaction rollback and eventual wildcard search. GitHub Actions runs lint, unit and integration tests. Live external price requests are deliberately excluded from deterministic CI; use the price curl above for a live smoke test.

## Database improvements

See [database review](docs/database.md) and [improved schema dump](database/dump.sql). The original source was a schema-only dump, so seed rows are explicitly synthetic. The new schema retains all original fields, signed identifiers, nullable article IDs and original date/status indexes, and adds the search outbox.

## Limitations / production considerations

This is a local test-task implementation, not a production service. Add authentication/authorization, restrictive CORS, TLS, rate limiting, monitoring, secret management, retention policies and idempotency before exposing it publicly. Real article/user catalogs were not provided. No real data migration is claimed. The browser service is limited to one in-flight request; it is not designed for high throughput. The fixed URL and final URL checks constrain the requested product identity, not every browser subresource or intermediate navigation. Chromium sandboxing is not explicitly enabled. Use additional isolation and egress controls before deploying an untrusted web-fetching service. Wildcard CORS is for the local demonstration only: even loopback APIs can be reached by browser pages in some circumstances. Keep the service local, use synthetic data only, and stop it when not in use. See the verification notes below.

## Verification

On 2026-12-07, Windows 11 Docker Desktop: all six services started; 51 unit assertions and HTTP/SOAP/MySQL/Manticore integration tests passed. Order data persisted across a restart. Swagger UI returned HTTP 200 for the live price request. A second isolated Compose project with new volumes and ports 18080, 18081, 13307 and 19308 passed the same tests and returned the requested price of EUR 59.99. The following live prices were observed (not fixed expectations for future requests):

| Factory / collection / article | Observed EUR price |
|---|---:|
| marca-corona / arteseta / k263-arteseta-camoscio-s000628660 | 59.99 |
| equipe / art-nouveau / 24420-art-nouveau-alameda-grey-2020-eq-5 | 44.50 |
| marazzi / actually / mc1e-actuallywhitert20x120-s000584780 | 30.99 |
| marca-corona / arteseta / k280-arteseta-camoscio-spigolo-s000628675 | 12.50 |

The live API also returned 404 for a missing article and 400 for an invalid slug. These are local observations, not a guarantee of future upstream availability. Hosted CI has not yet run. The final packaging changes only documentation and ignore rules, not the accepted runtime or tests.
