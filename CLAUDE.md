# CLAUDE.md — felt

## Purpose

felt is the vidual labs tool for **outside-in audience research**. For one client of an agency it
collects public signals (website, web research, keyword data, reviews, competitor ads), derives
3–6 personas whose attributes carry evidence levels, and produces a **platform-ready targeting spec
for Meta and Google, plus LinkedIn for B2B/B2G and recruiting and TikTok (secondary) for B2C/B2B2C,
non-profit and recruiting** (versioned JSON, web report, PDF,
token-protected API). Single agency
installation, DACH by default. Standalone: no code shared with other vidual labs tools.

## Stack and commands

Laravel 13, Livewire 4 (class-based components), PHP 8.3, PostgreSQL, Redis (queue, cache, sessions),
Tailwind 4 via Vite, Sanctum (API tokens), dompdf (PDF), opis/json-schema (draft 2020-12), Anthropic PHP SDK.

```bash
# Docker (app, worker, scheduler, db, redis)
cp .env.example .env               # set APP_KEY, DB_PASSWORD, FELT_ADMIN_EMAIL/PASSWORD
docker compose run --rm --no-deps app php artisan key:generate --show   # paste into APP_KEY
docker compose up --build
docker compose exec app php artisan felt:demo      # three demo clients, all on fakes

# Local (needs PHP 8.3, PostgreSQL, Redis, Node 22)
composer install && npm ci && npm run build
php artisan migrate
php artisan felt:user                  # create an operator (no self-registration)
php artisan serve & php artisan queue:work

# Quality gates (CI runs all three)
vendor/bin/pint --test                 # code style (Laravel preset); `vendor/bin/pint` to fix
vendor/bin/phpstan analyse             # Larastan, level 9 with a shrinking baseline
vendor/bin/phpunit                     # needs a PostgreSQL database `felt_test`
```

Other commands: `php artisan felt:token {email}` (API token), `felt:reap-stuck` (scheduled),
`felt:demo`, `felt:user --from-env` (used by the container entrypoint).

## Directory map

```
app/
  Audiences/       CustomerAudiencePlanner (customer lists for the spec), HashedAudienceExporter, IdentifierNormalizer
  Customers/       CsvReader, ColumnDetector, CustomerAggregator (k-anonymous), CustomerSegmenter (k-means) + SegmentModel,
                   CustomerImporter
  Connectors/      Contracts (interfaces), Live (HTTP implementations), Fake (deterministic), Data (DTOs)
  Enums/           Domain enums incl. the five project dimensions, EvidenceLevel, DataClassification
  Fakes/           FakeCatalog: topics, Meta options (ids start with 990), populations for fakes;
                   FakeLinkedInCatalog: LinkedIn entities (URNs with 990 ids), members per location, topics;
                   FakeTikTokCatalog: TikTok interest/action categories, locations (ids start with 990), users, topics
  Http/Controllers Report/PDF, JSON download, hashed customer list ZIP, Api/*
  Jobs/            RunSourceJob (batched), FinishResearchJob, GeneratePersonasJob, BuildTargetingSpecJob
  Livewire/        Auth/Login, Projects/{Index,Form,Show}, Settings/ApiTokens
  Llm/             LlmRouter, LlmClient, Clients/{CloudLlm,LocalLlm,FakeLlm}, StructuredOutput, PromptRenderer
  Models/          Project, Source, Signal, Persona, PersonaAttribute, TargetingSpec, Warning, User
  Personas/        PersonaTypePlanner, PersonaGenerator, PersonaRefiner, EvidenceLevelResolver, PersonaEngine,
                   Drafts/* (typed model drafts)
  Projects/        ProjectRunner (operator actions, ordering rules)
  Research/        ResearchPlanner, ResearchPipeline, Handlers/* (one per source type), SignalWriter
  Targeting/       TargetingSpecBuilder, Meta/Google/LinkedIn/TikTokSpecBuilder, MetaInterestValidator,
                   LinkedInOptionValidator, TikTokOptionValidator, PlatformRecommender, SensitiveAttributeGuard,
                   SpecialAdCategory{Detector,Policy}, ReachChecker, PersonaOverlapAnalyzer, SpecSchemaValidator,
                   Drafts/* (typed model draft per platform), Blocks/* (typed spec block per platform),
                   SpecDiffer (version comparison for the targeting tab and the diff API)
  Support/         ArrayReader (strict typed reads from model output), ResponseReader (lenient reads from API responses),
                   Region, Competitor, JsonSchemaValidator, RuntimeMode, SpecFormat
resources/prompts/ Prompt templates (system / `=== user ===` / user, `{{ var }}`)
resources/schemas/ targeting-spec.v1/v2/v3.json, targeting-spec.v4.json (current), llm/*.json (structured output schemas)
resources/views/   layouts, livewire/*, components/*, partials/head (favicons + theme bootstrap),
                   landing/ (public page at "/"), reports/project.blade.php (web + PDF)
.github/           logo(-dark).svg; media/build.mjs generates the animated README diagrams (light + dark)
docs/PLAN.md       Architecture plan and decisions from phase 0
```

## Architecture rules

- **Every model call goes through `LlmRouter`** (usually via `StructuredOutput`). Never call a client directly.
- **`client_confidential` never reaches a cloud client.** Enforced three times: router (`clientFor`), router
  re-check in `complete()`, and inside `CloudLlm` / fake cloud. No fallback from local to cloud. Web search is
  public-only. Classification propagates with `DataClassification::highest()`: anything derived from the
  confidential briefing is confidential (briefing signal → refined attributes → that persona's targeting draft
  → exclusions it contributes to other personas). With a live cloud model but no local model, the briefing is
  skipped (`PersonaRefiner::skipsBriefing`) and a `briefing_not_used` warning is stored, never faked.
- **Every external API sits behind an interface with a fake.** `ConnectorServiceProvider` binds the fake when
  keys are missing or `FELT_FAKE_CONNECTORS=true`. Tests never call live APIs (`Http::preventStrayRequests()`).
- Model output is structured JSON validated against `resources/schemas/llm/*.json` with retries.
- All long work is queued; the UI polls (`wire:poll`) while `ProjectStatus::isBusy()`. A run starts only through
  `Project::claimRun()` (atomic conditional update that sets a new `run_id`); every job carries the run id and
  does nothing when it is no longer current. Jobs have `failed()` handlers that release the project.
- The crawler fetches only public addresses (`Support/PublicUrl`); stored errors pass through `Support/Redact`.
- **Customer data** (`app/Customers`): identifier and sensitive columns are never read; only aggregates with
  groups ≥ `CustomerAggregator::MIN_GROUP` (5) are stored (encrypted); the raw upload is stored encrypted and
  deleted after aggregation, on failure, with the project and by the reaper. Aggregates are
  `client_confidential` (local model only); without a local model they are used as statistics only.
- **Hashed customer lists** (`app/Audiences`) are the one place identifiers are read: from a file the operator
  posts with a confirmed legal basis (plain form post to `ProjectAudienceExportController`, never a Livewire
  upload), in memory, normalised per platform, SHA-256 hashed and returned as a ZIP that is deleted after
  sending. Neither the file nor the hashes are stored. The customer import itself still never reads identifier
  columns. Segment assignment uses the stored `SegmentModel` (centroids are segment means, never single rows).
- Specs are immutable once stored; a rebuild creates the next version. Every spec is validated against
  the schema of its `schema_version` (`SpecSchemaValidator::SCHEMAS`; new specs use `targeting-spec.v4.json`)
  before it is written.
- `SpecDiffer` works on the stored spec arrays only and treats missing keys as empty, so versions of different
  schema versions can be compared. When a spec field is added, add it to the differ and its tests.

## Domain rules

- Five dimensions (market relationship, reach, decision mode, campaign goal, ticket size) drive the research
  plan (`ResearchPlanner`), persona types (`PersonaTypePlanner`) and platform recommendation.
- 3–6 personas, always exactly one negative persona (schema plus `PersonaGenerator::checkPersonaSet`, fed back
  to the model on retry); its interests and keywords become exclusions/negatives
  of the positive personas.
- Evidence: `sourced` needs ≥1 real linked signal, `plausible` ≥2, otherwise `hypothesis`. Model claims are
  only ever downgraded, never upgraded. Every signal keeps source URL and retrieval time.
- **Never output an unvalidated Meta interest, LinkedIn entity or TikTok option.** Every interest/behaviour is checked via
  targeting search, replaced by the closest real option (`MetaInterestValidator::MIN_SIMILARITY`) or dropped,
  with a warning. LinkedIn titles/skills go through typeahead, listed facets (functions, seniorities,
  industries, company sizes, locales) through the full list (`LinkedInOptionValidator`); every entity keeps
  its URN and `validated: true`.
- LinkedIn is built only for B2B/B2G and recruiting (`PlatformRecommender::includesLinkedIn`) and only when
  `RuntimeMode::linkedInUsable()`: live LinkedIn keys, or a demo install (Meta fake too or fakes forced). A live
  install without LinkedIn keys skips the block with a `linkedin_not_configured` warning; the fake catalogue
  never reaches a client spec. LinkedIn has no radius/postal code targeting and felt never sets age or gender.
- TikTok is built only for B2C, B2B2C, non-profit and recruiting (`PlatformRecommender::includesTikTok`), never
  as lead platform, and only when `RuntimeMode::tikTokUsable()` (same rule as LinkedIn; otherwise a
  `tiktok_not_configured` warning). Interest and action categories are matched against TikTok's full lists
  (`TikTokOptionValidator`); age groups and gender come from the persona's Meta block. TikTok does not allow
  political ads: such projects get no TikTok block and a critical `tiktok_not_allowed` warning. Housing,
  employment and credit open age and gender (`TikTokSpecBuilder::applyCategories`). The live connector is only
  tested with `Http::fake`; its response field names are read leniently.
- Sensitive segments (health, religion, politics, sexual orientation, ethnicity, trade union membership) are never targeted:
  `SensitiveAttributeGuard` excludes them and a critical warning is stored.
- Special ad categories (employment, housing, financial products, social issues/politics) are detected and
  `SpecialAdCategoryPolicy` removes restricted options (age, gender, postal codes, exclusions, lookalikes).
- Reach thresholds per reach dimension live in `config/felt.php` (`reach_thresholds`, `linkedin_audience_thresholds`,
  `tiktok_audience_thresholds`).

## Conventions

- English everywhere (code, comments, UI, docs). `declare(strict_types=1)` in app code. Final classes by default.
- New external API: interface in `Connectors/Contracts`, live + fake implementation, binding in
  `ConnectorServiceProvider`, test with `Http::fake()`.
- New model call: prompt in `resources/prompts`, schema in `resources/schemas/llm`, responder in `FakeLlm`,
  call through `StructuredOutput` with the correct `DataClassification`.
- Decoded JSON is read into a readonly DTO, not cast field by field: model output through the strict
  `Support/ArrayReader`, responses of external APIs through the lenient `Support/ResponseReader`.
- Changing the spec format: bump `schema_version`, add a new schema file, keep old versions readable.
- UI: Tailwind tokens in `resources/css/app.css` (paper/ink/felt-green, evidence colours). No external fonts.
  Dark mode re-points the same tokens under `html.dark`, so views use tokens, never raw colours (`text-white`
  etc.); text on a solid felt-700 surface uses `text-on-felt`. A new token needs a value in both palettes.
  The theme is set before first paint in `partials/head.blade.php` (stored choice in `localStorage`
  `felt-theme`, else the OS setting); the toggle is plain JS in `resources/js/app.js`, not Livewire.
  The client report/PDF stays light on purpose.
- Landing page (`resources/views/landing`): inline CSS/JS on purpose, independent of the Vite bundle and with
  no third-party assets. `LandingController` redirects signed-in users to `/projects` and guests to `/login`
  when `FELT_LANDING_ENABLED=false`. Do not show the version number there.
- The mark (`components/felt-mark`) is three felt layers read as the modelling process: dots (signals) →
  two pills (personas) → one sheet (spec). Keep `.github/logo*.svg`, `public/favicon.*` and the landing copy in sync.

## Status (v0.5) and roadmap

Done: project setup with five dimensions, queued research with progress, persona engine with evidence,
Meta + Google targeting spec with validation, reach and volume checks, warnings, web/PDF/JSON/API outputs,
fakes for every connector and model, demo data,
CSV customer import with local aggregation and segmentation, public landing page, dark mode,
comparison of two spec versions (targeting tab and `GET /api/projects/{id}/spec/diff`),
LinkedIn targeting for B2B/B2G and recruiting (spec schema 2.0.0),
hashed customer lists for Meta, Google, LinkedIn and TikTok with a `custom_audiences` spec block (spec schema 3.0.0),
TikTok targeting as a secondary platform for B2C/B2B2C, non-profit and recruiting (spec schema 4.0.0;
schema 1.0.0 to 3.0.0 specs stay readable).

Out of scope for v0.5 (roadmap):
- Creating audiences directly in ad accounts (including uploading the hashed lists through platform APIs)
- Nextcloud export
- Feedback loop from vigilo / Lodgely performance data
- PHPStan level 9: in progress. New code must pass it; older errors sit in `phpstan-baseline.neon`, which only
  shrinks (after fixing some: `vendor/bin/phpstan analyse --generate-baseline`). Model drafts
  (`Targeting/Drafts`, `Personas/Drafts`) and platform blocks (`Targeting/Blocks`) and connector responses
  are typed; customer data, `FakeLlm` and the tests are left
