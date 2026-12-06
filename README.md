# stalwart-exporter

Prometheus exporter for per-domain usage of a Stalwart Mail Server cluster.
Stalwart's own metrics carry no domain labels, so this app collects them:

| Metric | Type | Source |
|---|---|---|
| `stalwart_sent_recipients_total{domain,address}` | counter | Stalwart webhook `queue.authenticated-message-queued`, one per recipient, by sender address |
| `stalwart_storage_bytes{domain,account}` | gauge | `usedDiskQuota` of every account, read over JMAP on each scrape |

Per-domain totals are a `sum by (domain)` away.

Run **one exporter per cluster** so every counter has a single series.

Metrics are served as OpenMetrics, with a `stalwart_sent_recipients_created`
timestamp per sender. Start Prometheus with
`--enable-feature=created-timestamp-zero-ingestion` so a sender's first
recipients are counted: without it, a series that first appears at `3`
loses those 3 in `increase()`.

## Endpoints

- `POST /webhook`: Stalwart webhook target. Requests must carry
  `X-Signature` (base64 HMAC-SHA256 of the body with
  `STALWART_WEBHOOK_SECRET`). Events are counted once by id.
- `GET /metrics`: Prometheus scrape target. With `METRICS_TOKEN` set it
  needs `Authorization: Bearer <METRICS_TOKEN>`; without it, it's open.
- `GET /up`: health check.

## Configuration

| Env | Meaning |
|---|---|
| `STALWART_URL` | Stalwart HTTP base URL, e.g. `http://stalwart:8080` |
| `STALWART_API_KEY` | API key of an account that can read all domains and accounts |
| `STALWART_WEBHOOK_SECRET` | Signature key of the Stalwart webhook |
| `METRICS_TOKEN` | Optional bearer token Prometheus must send |

State (counters, seen event ids) lives in SQLite at
`storage/database.sqlite`; mount `/app/storage` as a volume.

```sh
docker run -v exporter-storage:/app/storage -e STALWART_URL=... -e STALWART_API_KEY=... \
  -e STALWART_WEBHOOK_SECRET=... -e METRICS_TOKEN=... ghcr.io/yeganemehr/stalwart-exporter:master
```

Stalwart webhook: URL `http://<exporter>/webhook`, events
`queue.authenticated-message-queued`, signature key = `STALWART_WEBHOOK_SECRET`.

## Development

```sh
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate
composer test
vendor/bin/pint
```
