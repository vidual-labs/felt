<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/logo-dark.svg">
    <img src=".github/logo.svg" alt="felt" width="260">
  </picture>
</p>

<p align="center">
  <strong>Outside-in audience research for agencies.</strong><br>
  Public signals in. Personas with evidence and a validated Meta, Google, LinkedIn and TikTok targeting spec out.
</p>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-PolyForm%20Noncommercial-2f5d50" alt="License: PolyForm Noncommercial 1.0.0"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white" alt="Livewire 4">
  <img src="https://img.shields.io/badge/version-0.5.0-3a7062" alt="Version 0.5.0">
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/media/pipeline.dark.svg">
    <img src=".github/media/pipeline.svg" alt="Animated: five public sources produce signals, felt derives personas with evidence levels, and builds a targeting spec where Meta interests are validated, replaced or dropped." width="900">
  </picture>
</p>

# felt

felt researches a client's market from public signals: the client's website, web research, keyword data,
Google reviews and competitor ads. From those signals it derives 3–6 personas, and every persona attribute
carries an evidence level. The result is a **platform-ready targeting spec for Meta, Google, LinkedIn and TikTok**, with
real interest IDs, keywords with volumes and CPC, LinkedIn job titles and skills, TikTok interest and behaviour categories, reach estimates, exclusions and
policy warnings. It comes as a web
report, a PDF, versioned JSON and a token-protected API.

felt is part of the vidual labs suite, built for a single agency installation, and DACH-first by default.

**Contents:** [How felt models an audience](#how-felt-models-an-audience) ·
[Features](#features-v02) · [Quick start](#quick-start-docker) · [Configuration](#configuration) ·
[Optional APIs and fakes](#optional-apis-and-fakes) · [Client data protection](#client-data-protection-llm-routing) ·
[Targeting spec](#targeting-spec-json) · [Roadmap](#roadmap) · [License](#license)

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshot-dark.png">
    <img src="docs/screenshot.png" alt="felt: personas with evidence levels for a demo client on fake connectors" width="900">
  </picture>
  <br>
  <sub>Personas for the <code>felt:demo</code> wine bar, in light and dark mode (follows your system, or the toggle in the header).</sub>
</p>

## How felt models an audience

**1 · Plan.** Five dimensions describe the client: market relationship (B2C, B2B, recruiting …), reach
(hyperlocal … international), decision mode, campaign goal and ticket size. They decide which sources are
researched, which persona types are built and which platform leads.

**2 · Research.** Website crawl, web research, Keyword Planner, Google reviews and the Meta Ad Library run as
queued jobs. Each finding is stored as a *signal* with its source URL and retrieval time.

**3 · Personas.** The model drafts 3–6 personas from the signals, always exactly one of them negative. Each
attribute links to the signals behind it, and felt derives the evidence level from those links instead of
trusting the model's own label:

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/media/evidence.dark.svg">
    <img src=".github/media/evidence.svg" alt="Animated: a model claim of 'sourced' backed by one website signal stays sourced; a 'sourced' claim inferred from two signals is downgraded to plausible; a 'plausible' claim with no linked signal is downgraded to hypothesis." width="900">
  </picture>
</p>

**4 · Spec.** Interests, behaviours and keywords become a Meta and a Google spec; for B2B, B2G and recruiting
projects, job titles, skills and company attributes become a LinkedIn spec as well; consumer, non-profit and
recruiting projects get a TikTok spec. Nothing reaches it unchecked: every Meta interest, every LinkedIn option
and every TikTok category is looked up in the platform's targeting options first,
the negative persona's interests, keywords and job titles become exclusions and negatives, sensitive segments
are removed, and special ad categories strip the options Meta does not allow.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/media/validation.dark.svg">
    <img src=".github/media/validation.svg" alt="Animated: 'Wine' is kept with its real Meta ID, 'Gourmet' is replaced by the closest real option 'Gourmet (food & drink)', and 'Natural wines' does not exist and is dropped, each with a warning." width="900">
  </picture>
</p>

The diagrams are generated by [`.github/media/build.mjs`](.github/media/build.mjs) from the same demo client
(`node .github/media/build.mjs` rebuilds them). They respect `prefers-reduced-motion` and then show the final
state.

## Features (v0.5)

- **Project setup with five dimensions.** Market relationship (B2C, B2B, recruiting), reach (hyperlocal …
  international), decision mode (impulse, considered, complex), campaign goal and ticket size. Together
  they decide which sources are researched, which persona types are built, whether LinkedIn is included and
  which platform is recommended.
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
- **Hashed customer lists (optional).** Once the customer data is imported, the Customers tab builds customer
  lists to upload to Meta, Google Customer Match, (for B2B/B2G and recruiting) LinkedIn Matched Audiences and
  (for consumer, non-profit and recruiting projects) TikTok customer files.
  The lists are all customers (to exclude from acquisition and as a lookalike seed) and one list per customer
  segment, the seed for the persona that segment stands for:
  - The operator chooses the customer file again and confirms that the client may use these contact details
    for advertising. felt reads it in memory, finds the e-mail, name, postal code and country columns,
    normalises them as each platform requires, hashes them with SHA-256 and returns one ZIP:
    `meta/*.csv` (every column hashed), `google/*.csv` (country and postal code unhashed, as Google requires)
    and `linkedin/*.csv` and `tiktok/*.csv` (hashed e-mail only), plus a README with row counts and platform
    minimums.
  - Nothing is stored, neither the file nor the hashes. The file never goes through Livewire's temporary
    upload, and the ZIP is deleted once it has been sent.
  - Customers are put into segments with the segment model stored with the aggregates: the feature scaling
    and one centroid per segment, each the mean of at least 10 customers. The file needs the columns the
    import used. Customer data imported before v0.4 has no segment model and gets the all-customers list
    only, until it is imported again.
  - The spec's `custom_audiences` block lists the lists, their sizes, which personas use them and how, and
    the files per platform. A list below a platform's minimum (Meta 100, Google 100, LinkedIn 300, TikTok 1,000
    matched people) gets a warning.
- **Targeting spec for Meta, Google, LinkedIn and TikTok:**
  - Meta: interests and behaviours validated against the Marketing API targeting search, geo, age, locales,
    exclusions, Advantage+ recommendation, custom audience seeds and a reach estimate.
  - Google: keywords with match types, monthly volume and CPC range, negatives, custom segments,
    locations and demographics.
  - LinkedIn (B2B and B2G projects, and every recruiting project): job titles, skills, job functions,
    seniorities, industries and company sizes, each with its real URN from the LinkedIn Marketing API, plus
    locations, profile language, title exclusions from the negative persona, an audience expansion
    recommendation and an audience count. LinkedIn has no radius or postal code targeting: radius regions use
    the city, postal codes fall back to the country, each with a note. For B2B and B2G projects with the goal
    leads, awareness, events or recruiting, LinkedIn becomes the lead platform. Age and gender are never
    targeted on LinkedIn.
  - TikTok (B2C, B2B2C and non-profit projects, and every recruiting project): interest categories and
    behaviours (categories of videos people watched, liked, commented on or shared, and of creators they
    follow, in the last 15 days), each with its id from the TikTok API for Business, plus locations, language,
    the persona's age groups and gender (taken from its Meta block), the customer-list exclusion, a targeting
    expansion recommendation and an audience size estimate. TikTok is always a secondary platform, never the
    lead platform. It has no interest exclusions and no radius targeting: radius regions use the city,
    postal codes fall back to the country. Housing, employment and credit ads get all adult age groups and
    all genders; TikTok does not allow political ads, so such projects get no TikTok block and a critical
    warning.
  - **No unvalidated option ever reaches the spec.** Unknown Meta interests, LinkedIn options and TikTok
    categories are replaced
    by the closest real option or dropped, and each case gets a warning.
- **Warnings:**
  - Special ad categories (employment, housing, credit/financial products, social issues/politics). felt
    applies the restrictions automatically: age, gender, postal codes, exclusions, lookalikes and a minimum
    radius.
  - Sensitive attributes (health, religion, politics, sexual orientation, ethnicity, trade union membership) are excluded and flagged.
  - Persona overlap, low reach, low search volume, LinkedIn audiences below 300 members (LinkedIn's
    minimum) and LinkedIn or TikTok audiences outside the range for the project's reach.
- **Outputs:** persona cards in the web UI, a report as web page and PDF, a versioned JSON download, and
  `GET /api/projects/{id}/spec` behind a Sanctum token.
- **Version comparison:** on the Targeting tab, "Compare with" shows what changed between two spec versions:
  project dimensions and regions, personas added or removed, Meta interests, behaviours, exclusions, age,
  locations and reach, Google keywords, segments and volume, LinkedIn titles, skills, company attributes and
  audience count, TikTok categories, age groups, gender and audience size, and new or resolved warnings. Regenerated
  personas get new ids, so they are matched by name. The same comparison is available as JSON from the API.
- **Public landing page and dark mode.** Guests see a short product page at `/` with a "Sign in" link
  (`FELT_LANDING_ENABLED=false` sends `/` straight to the login form). The app has a light and a dark theme:
  it follows the operating system until you pick one with the toggle in the header. The client report and PDF
  stay light, because they are meant for printing and sending.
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

### On a server behind HTTPS (Cloudflare Tunnel, Caddy, nginx)

When TLS ends at a proxy in front of felt, tell felt to trust that proxy, or it builds `http://` links inside
an `https://` page and the browser blocks the UI's requests. In `.env`:

```dotenv
APP_URL=https://felt.example.agency
FELT_PORT=127.0.0.1:8000        # only the proxy on this host can reach felt
FELT_TRUSTED_PROXIES=*
SESSION_SECURE_COOKIE=true
```

Point the proxy at `http://localhost:8000` (for a Cloudflare Tunnel: a public hostname with service type
HTTP and URL `localhost:8000`). Keep `FELT_PORT` on `127.0.0.1` whenever `FELT_TRUSTED_PROXIES=*`: anyone
who can reach the port directly could otherwise set the forwarded headers themselves.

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
vendor/bin/phpstan analyse      # Larastan, level 9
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
| `FELT_PORT` | Host port Docker Compose publishes the app on (default `8000`). `127.0.0.1:8000` keeps it local to the host, for a proxy on the same machine. |
| `FELT_TRUSTED_PROXIES` | Reverse proxies whose `X-Forwarded-*` headers are trusted: empty (default) = none, `*` = any, or comma-separated addresses / CIDR ranges. Set it when HTTPS ends at a proxy; see [On a server behind HTTPS](#on-a-server-behind-https-cloudflare-tunnel-caddy-nginx). |
| `FELT_API_TOKEN_DAYS` | Days until a new API token expires (default `180`; `0` = never). Tokens created before this setting existed do not expire; revoke and recreate them. |
| `FELT_LANDING_ENABLED` | `true` (default) shows the public landing page at `/` to guests; `false` sends `/` to the login form. Signed-in operators always go to their clients. |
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
| `SESSION_SECURE_COOKIE` | `true` sends the session cookie over HTTPS only. Set it whenever felt is served over HTTPS. |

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
| `LINKEDIN_ACCESS_TOKEN` | LinkedIn Marketing API token with `r_ads` (Advertising API access). Used to validate targeting options and for audience counts. |
| `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET`, `LINKEDIN_REFRESH_TOKEN` | Instead of a fixed token: felt fetches and caches access tokens with the refresh token. |
| `LINKEDIN_API_VERSION` | LinkedIn API version (`YYYYMM`) sent as the `LinkedIn-Version` header. |
| `TIKTOK_ACCESS_TOKEN`, `TIKTOK_ADVERTISER_ID` | TikTok API for Business: a long-lived access token of an app authorised for the advertiser, and the advertiser id. Used to validate interest and action categories, locations and languages, and for audience size estimates. |
| `GOOGLE_ADS_LOGIN_CUSTOMER_ID` | Manager account id when you access the customer through an MCC. |
| `GOOGLE_ADS_API_VERSION`, `GOOGLE_ADS_CURRENCY` | API version; currency for CPC values. |
| `GOOGLE_PLACES_API_KEY` | Google Places API (reviews of the client and its competitors). |
| `FELT_CRAWLER_MAX_PAGES`, `FELT_CRAWLER_TIMEOUT`, `FELT_CRAWLER_USER_AGENT` | Website crawler limits and user agent. The crawler needs no key and is live unless `FELT_FAKE_CONNECTORS=true`. It only fetches public hosts on ports 80/443 (no private or internal addresses), follows at most three redirects and reads at most 2 MB per page. |
| `FELT_MIN_MONTHLY_SEARCH_VOLUME` | A persona whose keywords add up to fewer monthly searches gets a low-volume warning. |

Reach thresholds per reach dimension, for Meta, LinkedIn and TikTok, are in `config/felt.php`.

## Optional APIs and fakes

Every external API sits behind an interface with a live and a fake implementation. When a key is missing,
felt binds the fake automatically, and the UI shows a **"Demo data: fake connectors active"** badge. Specs built
on fakes record this under `provenance`.

| Connector | Live implementation | Without credentials |
|---|---|---|
| Meta targeting search + reach | Meta Marketing API | Fake catalogue (ids start with `990`) |
| Meta Ad Library | Ad Library API | Fake competitor ads |
| LinkedIn targeting + audience counts | LinkedIn Marketing API | Fake catalogue (URNs end in `990…`), only in demo mode |
| TikTok targeting + audience size | TikTok API for Business | Fake catalogue (ids start with `990`), only in demo mode |
| Google Keyword Planner | Google Ads API | Deterministic volumes and CPC |
| Google reviews | Places API | Fake reviews |
| Website | HTTP crawler (no key) | Fake pages when `FELT_FAKE_CONNECTORS=true` |
| Cloud model | Anthropic API with web search | Fake cloud model |
| Local model | OpenAI-compatible endpoint | Fake local model |

Fake data is deterministic (derived from the input), uses `*.invalid` URLs, and each source records whether it ran on a fake.
LinkedIn and TikTok are the exceptions to the automatic fallback: on an install where Meta is live but LinkedIn
or TikTok has no keys, their fake catalogue is never used. That platform is then left out of the spec with a
"LinkedIn not configured" or "TikTok not configured" warning, so no invented id reaches a client.
The live TikTok connector uses the v1.3 endpoint paths of TikTok's official SDK. It has only been tested with
simulated responses (`Http::fake`), not yet against a live advertiser account, so it reads the field names
inside `data` leniently and reports an audience size as unavailable rather than guess one.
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
[`resources/schemas/targeting-spec.v4.json`](resources/schemas/targeting-spec.v4.json) (JSON Schema 2020-12)
before it is saved. Schema 2.0.0 added the `linkedin` block per persona and LinkedIn exclusions; schema 3.0.0
added `custom_audiences`, the hashed customer lists (`null` without customer data); schema 4.0.0 adds the
`tiktok` block per persona (`null` when TikTok is not built). Specs stored with schema 1.0.0, 2.0.0 or 3.0.0
stay readable and comparable. Shortened example, generated from the demo data
(`custom_audiences` as it looks once customer data has been imported):

```json
{
  "schema_version": "4.0.0",
  "spec_version": 1,
  "generated_at": "2026-12-12T13:02:08+00:00",
  "generator": { "name": "felt", "version": "0.5.0" },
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
      },
      "linkedin": {
        "locations": [{ "urn": "urn:li:geo:990311", "name": "Leipzig, Saxony, Germany", "validated": true }],
        "interface_locales": [{ "urn": "urn:li:locale:de_DE", "name": "German", "validated": true }],
        "job_titles": [{ "urn": "urn:li:title:990111", "name": "Registered Nurse", "validated": true, "match": "exact" },
                       { "urn": "urn:li:title:990113", "name": "Geriatric Nurse", "validated": true, "match": "exact" }],
        "skills": [{ "urn": "urn:li:skill:990208", "name": "Geriatric Care", "validated": true, "match": "exact" }],
        "seniorities": [{ "urn": "urn:li:seniority:3", "name": "Entry", "validated": true, "match": "exact" }],
        "exclusions": [{ "urn": "urn:li:title:990129", "name": "Recruiter", "validated": true }],
        "audience_expansion": { "enabled": true },
        "audience_count": { "total": 22819, "status": "ok" },
        "restrictions_applied": ["LinkedIn has no radius targeting: \"Leipzig\" uses the area of Leipzig, Saxony, Germany."]
      },
      "tiktok": {
        "locations": [{ "id": "990628", "name": "Leipzig", "type": "city", "validated": true }],
        "languages": [{ "id": "de", "name": "German", "type": "language", "validated": true }],
        "age_groups": ["AGE_18_24", "AGE_25_34", "AGE_35_44", "AGE_45_54", "AGE_55_100"], "gender": "GENDER_UNLIMITED",
        "interests": [{ "id": "990437", "name": "Nursing", "type": "interest", "validated": true, "match": "exact" },
                      { "id": "990419", "name": "Careers", "type": "interest", "validated": true, "match": "replaced",
                        "source_term": "Career" }],
        "video_interactions": { "categories": [{ "id": "9905201", "name": "Healthcare Workers", "validated": true }],
                                "user_actions": ["WATCHED_TO_END", "LIKED", "COMMENTED", "SHARED"], "period_days": 15 },
        "creator_interactions": { "categories": [{ "id": "9905202", "name": "Healthcare Workers", "validated": true }],
                                  "user_actions": ["FOLLOWING", "VIEW_HOMEPAGE"], "period_days": 15 },
        "targeting_expansion": { "enabled": true },
        "audience_size": { "lower": 60588, "upper": 81972, "status": "ok" },
        "restrictions_applied": ["TikTok has no radius targeting: \"Leipzig\" uses the area of Leipzig.",
                                 "Age groups widened to all adults (18+).", "Declare the special ad category (Employment) on the TikTok campaign …"]
      }
    }
  ],
  "custom_audiences": {
    "source": "imported customer data", "classification": "client_confidential", "hashing": "sha256",
    "lists": [{
      "id": "all-customers", "name": "All customers", "segment": null, "customers": 1240,
      "uses": [{ "use": "exclusion", "persona_ids": ["p_8Kq2…"] }],
      "files": [{ "platform": "meta", "file": "meta/all-customers.csv", "min_size": 100, "below_minimum": false,
                  "notes": ["Special ad category: no lookalike audiences. Use the list to include or exclude customers only."] }]
    }]
  },
  "warnings": [
    { "code": "special_ad_category", "severity": "critical", "platform": "meta",
      "message": "Meta special ad category \"Employment\": declare it on the campaign. …" },
    { "code": "sensitive_attribute_excluded", "severity": "critical", "platform": "meta",
      "message": "\"Alzheimer's disease\" would target people by health. Sensitive segments are not allowed and were excluded." },
    { "code": "linkedin_option_dropped", "severity": "warning", "platform": "linkedin",
      "message": "\"Nursing Specialist\" does not exist as a LinkedIn job title and was dropped." },
    { "code": "tiktok_option_dropped", "severity": "warning", "platform": "tiktok",
      "message": "\"Pflege-Talente\" does not exist as a TikTok interest category and was dropped." }
  ]
}
```

### API

Create a token under **API tokens** in the UI or with `php artisan felt:token {email}`. Tokens carry the
ability `spec:read` and expire after `FELT_API_TOKEN_DAYS` days (default 180; `0` means never).

```bash
curl -H "Authorization: Bearer $FELT_TOKEN" https://felt.example.agency/api/projects
curl -H "Authorization: Bearer $FELT_TOKEN" https://felt.example.agency/api/projects/{id}/spec            # latest
curl -H "Authorization: Bearer $FELT_TOKEN" "https://felt.example.agency/api/projects/{id}/spec?version=2"
curl -H "Authorization: Bearer $FELT_TOKEN" https://felt.example.agency/api/projects/{id}/spec/diff       # latest vs. previous
curl -H "Authorization: Bearer $FELT_TOKEN" "https://felt.example.agency/api/projects/{id}/spec/diff?from=1&to=3"
```

The spec endpoint returns the spec JSON with the headers `X-Felt-Spec-Version` and `X-Felt-Schema-Version`.
The diff endpoint returns `from` and `to` (version, schema version, generation time), a `summary` with counts,
`project_changes`, one entry per persona (`status`: `added`, `removed`, `changed` or `unchanged`, with its
`changes`) and `warnings.added` / `warnings.resolved`. Every change is either a set change
(`"type": "set"` with `added` and `removed` items of `key` and `label`) or a value change (`"type": "value"`
with `from` and `to`). Requests are rate-limited to 60 per minute.

## Roadmap

Not in v0.5:

- Creating audiences directly in ad accounts (and uploading the hashed lists through the platform APIs)
- Nextcloud export
- Feedback loop from vigilo / Lodgely performance data

## License

felt is **source-available, not open source**. It is licensed under the
[PolyForm Noncommercial License 1.0.0](LICENSE).

- **Noncommercial use is free**, including personal use, research, and use by charities, educational and
  public institutions, as the license defines it.
- **Commercial use requires a separate commercial license** from vidual labs. That includes running felt
  for a business, agency or client work. Get in touch at [vidual.org](https://vidual.org).

Required Notice: Copyright (c) 2026 vidual labs, R. Kaufmann
