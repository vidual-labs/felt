# felt

**Outside-in audience research for agencies.** felt researches a client's market from public signals:
the client's website, web research, keyword data, Google reviews and competitor ads. From those signals
it derives 3–6 personas, and every persona attribute carries an evidence level. The result is a
**platform-ready targeting spec for Meta and Google**, with real interest IDs, keywords with volumes and
CPC, reach estimates, exclusions and policy warnings. It comes as a web report, a PDF, versioned JSON and
a token-protected API.

felt is part of the vidual labs suite, built for a single agency installation, and DACH-first by default.

<!-- Screenshot: demo client on fake connectors. Replace docs/screenshot.png when the UI changes. -->
![felt – personas with evidence levels](docs/screenshot.png)

## Features (v0.1)

- **Project setup with five dimensions.** Market relationship (B2C, B2B, recruiting), reach (hyperlocal …
  international), decision mode (impulse, considered, complex), campaign goal and ticket size. Together
  they decide which sources are researched, which persona types are built and which platform is recommended.
- **Queued research.** Website crawl, web research, Keyword Planner, Google reviews and Meta Ad Library
  run as queued jobs, and the UI shows live progress. Every signal stores its source URL and retrieval time.
  Web research keeps only findings from pages the search actually returned. Only one run per project can be
  active; a stalled run is released by the scheduled `felt:reap-stuck` command.
- **Persona engine.** 3–6 personas, always including exactly one negative persona. Each attribute is
  `sourced` (stated in at least one linked source), `plausible` (inferred from two or more signals) or
  `hypothesis` (needs verification). Model claims are only ever downgraded, never upgraded.
- **Customer data import (optional).** Upload the client's customer list as CSV (`;`, `,`, tab or `|`,
  UTF-8 or Windows-1252, up to 10 MB / 50,000 rows). felt suggests what each column means (German and
  English headers) and the operator confirms. It then aggregates locally and deletes the file:
  - Columns that identify people (names, e-mail, phone, address, customer number, IBAN) and sensitive columns
    are recognised by header and by value and are never read.
  - Only aggregates are kept, encrypted: distributions with groups of at least 5 customers, medians,
    repeat-order and recency shares. At least 20 rows are required.
  - Local k-means clustering (deterministic, 2–5 clusters chosen by silhouette, at least 50 rows) proposes
    customer segments, described only by what sets them apart.
  - With a local model the aggregates refine the personas, every segment is matched to a persona, and up to
    two uncovered segments become new personas (never more than 6 in total). Without a local model the data
    is used as statistics only: lookalike seed size, customer regions and the Customers tab, with a warning.
  - The raw file is stored encrypted only until aggregation and is deleted afterwards, on failure, with
    the project, and by `felt:reap-stuck` when a mapping is never confirmed (after 24 hours).
- **Targeting spec for Meta and Google:**
  - Meta: interests and behaviours validated against the Marketing API targeting search, geo, age, locales,
    exclusions, Advantage+ recommendation, custom audience seeds and a reach estimate.
  - Google: keywords with match types, monthly volume and CPC range, negatives, custom segments,
    locations and demographics.
  - **No unvalidated interest ever reaches the spec.** Unknown interests are replaced by the closest real
    option or dropped, and each case gets a warning.
- **Warnings:**
  - Special ad categories (employment, housing, credit/financial products, social issues/politics). felt
    applies the restrictions automatically: age, gender, postal codes, exclusions, lookalikes and a minimum
    radius.
  - Sensitive attributes (health, religion, politics, sexual orientation, ethnicity) are excluded and flagged.
  - Persona overlap, low reach and low search volume.
- **Outputs:** persona cards in the web UI, a report as web page and PDF, a versioned JSON download, and
  `GET /api/projects/{id}/spec` behind a Sanctum token.
- **Runs without any API key.** Every external API and both language models have deterministic fakes.
  `felt:demo` builds three complete demo clients.

## Requirements

- Docker with Docker Compose v2. That is all you need for the quick start.
- For local development without Docker: PHP 8.3+ (pdo_pgsql, redis, intl, gd, zip, bcmath), Composer 2,
  Node 22, PostgreSQL 16+, Redis 7+.

## Quick start (Docker)

```bash
cp .env.example .env
# 1. In .env set DB_PASSWORD (any long random value) and FELT_ADMIN_EMAIL / FELT_ADMIN_PASSWORD (min. 12 chars).
# 2. Generate the application key and paste the printed value into APP_KEY:
docker compose run --rm --no-deps app php artisan key:generate --show
# 3. Start app, worker, scheduler, PostgreSQL and Redis:
docker compose up --build -d
```

Open <http://localhost:8000> (or the port in `FELT_PORT`) and sign in with the admin account from `.env`.
On first start the database is migrated and that account is created.

To see felt with data and no API keys, load the demo clients:

```bash
docker compose exec app php artisan felt:demo
```

It creates three clients, each on fake connectors and fake models: a wine bar in Munich (hyperlocal B2C), an
intralogistics manufacturer (DACH B2B) and a home care service hiring nurses (recruiting, with a confidential
briefing). Each one is fully researched, with personas and a targeting spec.

Useful commands:

```bash
docker compose exec app php artisan felt:user              # create another operator (no self-registration)
docker compose exec app php artisan felt:token you@agency.de  # create an API token (shown once)
docker compose logs -f worker                              # follow research jobs
```

### Local development

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate   # set DB_HOST/REDIS_HOST to 127.0.0.1
php artisan migrate && php artisan felt:user
php artisan serve                                  # and in a second terminal:
php artisan queue:work
```

Quality gates, the same ones CI runs:

```bash
vendor/bin/pint --test          # code style
vendor/bin/phpstan analyse      # Larastan, level 8
vendor/bin/phpunit              # needs a PostgreSQL database "felt_test"
```

## Configuration

All configuration lives in `.env`. Only `APP_KEY`, `DB_PASSWORD` and the admin login are required; everything
else is optional or has a sensible default.

### Application

| Key | Meaning |
|---|---|
| `APP_NAME` | Display name (default `felt`). |
| `APP_ENV`, `APP_DEBUG` | Keep `production` / `false` on a server. |
| `APP_KEY` | Encryption key; required. Also encrypts the confidential briefing at rest. |
| `APP_URL` | Public URL; used for links in the API (`spec_url`). |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | Laravel locale settings (UI is English). |
| `FELT_PORT` | Host port Docker Compose publishes the app on (default `8000`). |
| `PHP_CLI_SERVER_WORKERS` | Parallel PHP workers for the web server in the container. |
| `BCRYPT_ROUNDS`, `LOG_*`, `MAIL_MAILER`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK` | Standard Laravel settings. |

### Database, queue, cache, sessions

| Key | Meaning |
|---|---|
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` | PostgreSQL connection. Compose overrides the host with `db`. |
| `DB_PASSWORD` | Required. Compose uses it to initialise the `db` service and refuses to start without it. |
| `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` | Redis connection. Compose overrides the host with `redis`. |
| `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` | `redis` in Docker. `sync` / `database` also work for local tinkering. |
| `SESSION_LIFETIME`, `SESSION_ENCRYPT` | Session lifetime in minutes; sessions are encrypted. |

### Operator account

| Key | Meaning |
|---|---|
| `FELT_ADMIN_NAME`, `FELT_ADMIN_EMAIL`, `FELT_ADMIN_PASSWORD` | Created on first start if the email does not exist yet. The password needs at least 12 characters, and placeholders are rejected. An existing user is never changed. Leave the password empty to create operators only with `felt:user`. |

### Language models

| Key | Meaning |
|---|---|
| `FELT_LLM_PUBLIC_DRIVER` | `cloud` (default) or `local`: which model handles **public** data. Confidential data always goes to the local model. |
| `FELT_LLM_FAKE` | `true` uses the deterministic fake model for everything. |
| `FELT_LLM_STRUCTURED_RETRIES` | Retries when model output does not match its JSON schema. |
| `ANTHROPIC_API_KEY` | Cloud model (Claude, with web search). Without it a fake cloud model is used. |
| `ANTHROPIC_MODEL`, `ANTHROPIC_EFFORT`, `ANTHROPIC_MAX_TOKENS`, `ANTHROPIC_WEB_SEARCH_MAX_USES`, `ANTHROPIC_TIMEOUT` | Model id, reasoning effort, output limit, web searches per request, timeout in seconds. |
| `LOCAL_LLM_BASE_URL` | OpenAI-compatible endpoint of your local model, e.g. a llama.cpp server at `http://host.docker.internal:8080/v1`. Without it, a confidential briefing is left out (with a warning) whenever the cloud model is live; in full demo mode a fake local model is used. |
| `LOCAL_LLM_API_KEY`, `LOCAL_LLM_MODEL`, `LOCAL_LLM_MAX_TOKENS`, `LOCAL_LLM_TIMEOUT` | Optional key, model name, output limit and timeout for the local endpoint. |

### Ad platforms and data sources

| Key | Meaning |
|---|---|
| `FELT_FAKE_CONNECTORS` | `true` forces fakes for all connectors even when keys are set (demo, staging). |
| `META_ACCESS_TOKEN`, `META_AD_ACCOUNT_ID` | Meta Marketing API: a system user token with `ads_read`, and the ad account id without `act_`. Used for interest validation and reach estimates, and for the Ad Library. |
| `META_GRAPH_VERSION`, `META_AD_LIBRARY_COUNTRIES` | Graph API version; countries searched in the Ad Library. |
| `GOOGLE_ADS_DEVELOPER_TOKEN`, `GOOGLE_ADS_CLIENT_ID`, `GOOGLE_ADS_CLIENT_SECRET`, `GOOGLE_ADS_REFRESH_TOKEN`, `GOOGLE_ADS_CUSTOMER_ID` | Google Ads API (Keyword Planner) OAuth credentials and customer id. All five are needed for live keyword data. |
| `GOOGLE_ADS_LOGIN_CUSTOMER_ID` | Manager account id when you access the customer through an MCC. |
| `GOOGLE_ADS_API_VERSION`, `GOOGLE_ADS_CURRENCY` | API version; currency for CPC values. |
| `GOOGLE_PLACES_API_KEY` | Google Places API (reviews of the client and its competitors). |
| `FELT_CRAWLER_MAX_PAGES`, `FELT_CRAWLER_TIMEOUT`, `FELT_CRAWLER_USER_AGENT` | Website crawler limits and user agent. The crawler needs no key and is live unless `FELT_FAKE_CONNECTORS=true`. It only fetches public hosts on ports 80/443 (no private or internal addresses), follows at most three redirects and reads at most 2 MB per page. |
| `FELT_MIN_MONTHLY_SEARCH_VOLUME` | A persona whose keywords add up to fewer monthly searches gets a low-volume warning. |

Reach thresholds per reach dimension are in `config/felt.php`.

## Optional APIs and fakes

Every external API sits behind an interface with a live and a fake implementation. When a key is missing,
felt binds the fake automatically, and the UI shows a **"Demo data: fake connectors active"** badge. Specs built
on fakes record this under `provenance`.

| Connector | Live implementation | Without credentials |
|---|---|---|
| Meta targeting search + reach | Meta Marketing API | Fake catalogue (ids start with `990`) |
| Meta Ad Library | Ad Library API | Fake competitor ads |
| Google Keyword Planner | Google Ads API | Deterministic volumes and CPC |
| Google reviews | Places API | Fake reviews |
| Website | HTTP crawler (no key) | Fake pages when `FELT_FAKE_CONNECTORS=true` |
| Cloud model | Anthropic API with web search | Fake cloud model |
| Local model | OpenAI-compatible endpoint | Fake local model |

Fake data is deterministic (derived from the input), uses `*.invalid` URLs, and each source records whether it ran on a fake.
Tests never call live APIs.

## Client data protection: LLM routing

Each piece of data that goes into a model call is classified as `public` or `client_confidential`:

- **Public** research (crawled pages, web search, reviews, keyword data) can go to the cloud model.
- **Confidential** input, the optional briefing in the project form and the aggregated customer data, goes
  **only** to the local model. Anything derived from it inherits the classification: the refined persona
  attributes, personas built from customer segments and that persona's targeting draft.
- One `LlmRouter` makes every model call. The rule is enforced three times: the router picks the client, it
  re-checks before sending, and the cloud client itself refuses confidential requests. There is **no
  fallback** from local to cloud. If no local model is configured but the cloud model is live, the briefing
  is not used at all and the spec carries a "briefing not used" warning; customer data is then used as
  statistics only. Only in full demo mode (both models
  fake) does the fake local model stand in.
- Exclusions taken from a briefing-enriched negative persona mark every persona that uses them as
  confidential-derived as well.
- The briefing is encrypted at rest. Tests assert that confidential text never appears in a cloud request.

## Targeting spec (JSON)

Every build stores a new, immutable spec version. The spec is validated against
[`resources/schemas/targeting-spec.v1.json`](resources/schemas/targeting-spec.v1.json) (JSON Schema 2020-12)
before it is saved. Shortened example, generated from the demo data:

```json
{
  "schema_version": "1.0.0",
  "spec_version": 1,
  "generated_at": "2026-12-12T13:02:08+00:00",
  "generator": { "name": "felt", "version": "0.1.0" },
  "provenance": { "uses_fakes": true, "llm": { "cloud": "fake-cloud", "local": "fake-local" } },
  "project": {
    "client_name": "Pflegedienst Sonnenhof",
    "language": "de",
    "dimensions": { "market_relationship": "b2c", "reach": "regional", "decision_mode": "considered",
                    "campaign_goal": "recruiting", "ticket_size": "medium" },
    "regions": [{ "type": "radius", "label": "Leipzig", "country": "DE", "radius_km": 15 }]
  },
  "special_ad_categories": ["EMPLOYMENT"],
  "personas": [
    {
      "name": "Experienced Professional Anna",
      "type": "applicant",
      "is_negative": false,
      "classification": "client_confidential",
      "primary_platform": "meta",
      "evidence": { "sourced": 9, "plausible": 1, "hypothesis": 2 },
      "meta": {
        "age_min": 18, "age_max": 65, "genders": [],
        "geo_locations": { "custom_locations": [{ "name": "Leipzig", "radius": 25, "distance_unit": "kilometer" }] },
        "interests": [{ "id": "990100000016", "name": "Nursing", "validated": true, "match": "exact",
                        "audience_size_lower_bound": 61000000, "audience_size_upper_bound": 71980000 }],
        "restrictions_applied": ["Age range widened from 24–45 to 18–65+.",
                                 "Radius around Leipzig raised to 25 km (15 miles)."],
        "reach_estimate": { "lower": 151409, "upper": 178128, "status": "ok" },
        "audience_strategy": { "recommendation": "advantage_plus_audience" }
      },
      "google": {
        "keywords": [{ "text": "care jobs", "match_type": "EXACT", "avg_monthly_searches": 4913,
                       "cpc_low": 0.35, "cpc_high": 0.91, "currency": "EUR", "competition": "LOW" }],
        "negative_keywords": [{ "text": "kostenlos", "match_type": "BROAD" }],
        "locations": [{ "name": "Leipzig", "type": "proximity", "radius_km": 15 }],
        "volume_summary": { "total_monthly_searches": 12578, "status": "ok" }
      }
    }
  ],
  "warnings": [
    { "code": "special_ad_category", "severity": "critical", "platform": "meta",
      "message": "Meta special ad category \"Employment\": declare it on the campaign. …" },
    { "code": "sensitive_attribute_excluded", "severity": "critical", "platform": "meta",
      "message": "\"Alzheimer's disease\" would target people by health. Sensitive segments are not allowed and were excluded." }
  ]
}
```

### API

Create a token under **API tokens** in the UI or with `php artisan felt:token {email}`. Tokens carry the
ability `spec:read`.

```bash
curl -H "Authorization: Bearer $FELT_TOKEN" https://felt.example.agency/api/projects
curl -H "Authorization: Bearer $FELT_TOKEN" https://felt.example.agency/api/projects/{id}/spec            # latest
curl -H "Authorization: Bearer $FELT_TOKEN" "https://felt.example.agency/api/projects/{id}/spec?version=2"
```

The spec endpoint returns the spec JSON with the headers `X-Felt-Spec-Version` and `X-Felt-Schema-Version`.
Requests are rate-limited to 60 per minute.

## Roadmap

Not in v0.1:

- LinkedIn and TikTok targeting
- Hashed custom audience upload
- Creating audiences directly in ad accounts
- Nextcloud export
- Feedback loop from vigilo / Lodgely performance data

## License

felt is **source-available, not open source**. It is licensed under the
[PolyForm Noncommercial License 1.0.0](LICENSE).

- **Noncommercial use is free**, including personal use, research, and use by charities, educational and
  public institutions, as the license defines it.
- **Commercial use requires a separate commercial license** from vidual labs. Get in touch.

Required Notice: Copyright (c) 2026 vidual labs, R. Kaufmann
