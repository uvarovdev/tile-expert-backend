# Database review

Source: https://gitlab.com/tile-expert-test-tasks/backend/-/raw/main/dump.sql (schema only; no INSERT statements). `database/dump.sql` is a clean-install replacement, not an in-place migration; `seed.sql` contains synthetic data only.

| Finding | Implemented improvement |
|---|---|
| `DOUBLE` for prices, delivery and FX rates | Exact DECIMAL(19,4) for money and DECIMAL(20,10) for exchange rates. Review maximum values and rounding before migrating. |
| `DOUBLE` for quantities and weights | DECIMAL(19,6); tile area and packaging quantities may be fractional. |
| Nullable order reference and missing FK | NOT NULL and a foreign key from `orders_article.orders_id` to `orders.id`, with RESTRICT to protect order history. The nullable-to-required conversion assumes that a line must belong to an order; inspect legacy orphans first. |
| Narrow contact fields and locale | Expand email addresses to 254 characters, locale to 35, and selected names, phone and order-number fields without shortening existing values. |
| Unspecified engine/charset and opaque indexes | Explicit InnoDB, utf8mb4 and descriptive index names. Preserve both original date and date/status indexes; add a token lookup index. |
| Creation timestamp without default | Default `CURRENT_TIMESTAMP`; automatic update timestamp for new installations. Application DB sessions use UTC. Existing dates must be interpreted before conversion. |

## Changes requiring domain confirmation

- `hash` appears to identify an order, but the source only has a nonunique index. Keep it nonunique until duplicates and business semantics are checked. Do not assume `token` or `number` is unique. Treat token as sensitive; store a digest if it is a bearer credential.
- Keep signed INT identifiers and nullable `article_id`. The source comment calls `article_id` a collection ID; a catalog was not supplied. Do not invent a foreign key to a missing table or force a legacy reference to be present. The SOAP create contract validates positive article IDs for new items.
- Preserve the original discount type, flag nullability and status domains. Validate new API input, but defer restrictive schema checks until refund, discount, status and packaging semantics are confirmed.
- Keep the date/status index until actual queries and execution plans justify removing it. Reporting groups by a full calendar period; grouping without a date filter scans the available dates. Consider period indexes or summaries only after measuring workload.
- The wide orders table contains several sets of delivery dates and large infrequently accessed payloads. Consider splitting into 1:1 delivery/payment/customer snapshot tables if profiling justifies it. Historical addresses, order-item prices and exchange rates must not change when live catalog/customer data changes.
- Do not blindly convert `warehouse_data` or `bank_details` to JSON. Inspect actual formats first. Banking details require restricted access, encryption and retention controls. Consider actor/status-transition history for production.

The search implementation adds a small `search_outbox` table; it tracks order IDs pending indexing, not a second source of order data. No external user/country/address tables were supplied.

Before migrating existing data, back up the database, audit orphans, duplicates, rounding changes, ranges, collations, unknown enum values and time zones; reconcile row counts and monetary aggregates. No real-data migration is claimed.
