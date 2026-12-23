# felt – Plan

Status: started as the phase 0 (recon) plan for v0.1 and kept as the design reference since; current as of v0.5.
Keep it in sync when the design changes. Section 1 records the versions checked for v0.1.

## 1. Versions checked (2026-12-12)

| Component | Version | Notes |
|---|---|---|
| PHP | 8.3 (container: 8.3) | Laravel 13 requires `^8.3` |
| laravel/framework | 13.46 (skeleton `laravel/laravel` 13.11) | |
| livewire/livewire | 4.4 | class-based components (no Volt / single-file) for static analysis |
| Tailwind CSS | 4.3 via `@tailwindcss/vite` | |
| laravel/sanctum | 4.5 | API token auth for `GET /api/projects/{id}/spec` |
| larastan/larastan | 3.16 | static analysis |
| laravel/pint | 1.32 | formatting |
| Test runner | PHPUnit (ships with Laravel) | Pest 5 requires PHP 8.4, so it is not used |
| anthropic-ai/sdk | 1.20 | official PHP SDK, used by `CloudLlm` |
| opis/json-schema | 2.6 | JSON Schema (draft 2020-12) validation |
| barryvdh/laravel-dompdf | 3.1 | PDF export, pure PHP (no headless browser in the image) |
| facebook/php-business-sdk | 27.0 | checked, **not used** (see below) |
| googleads/google-ads-php | 35.5 | checked, **not used** (see below) |

**Why the Meta and Google SDKs are not used:** felt needs four read-only endpoints (Meta targeting search, delivery estimate, Ad Library search; Google Ads keyword ideas and historical metrics; Places text search and details). The official SDKs are large, pull in gRPC/protobuf (Google) or a global API singleton (Meta), and are hard to fake. Each connector instead uses Laravel's HTTP client against the documented REST endpoint, with the API version in config. This keeps the connectors small, typed and testable with `Http::fake()`. The Anthropic SDK *is* used because it is the officially supported client and its surface is small.

## 2. Data model

All tables use auto-increment ids; `projects` additionally has a `public_id` (ULID) used in URLs and the API.

```
users                 single agency operator account(s); no registration
projects              client_name, website, offer_description, language, regions(json),
                      competitors(json), campaign_goal, market_relationship, reach,
                      decision_mode, ticket_size, confidential_notes (client_confidential),
                      status, auto_continue, run_id (current background run), last_error
sources               project_id, type, target, status, progress(0-100), message, error,
                      uses_fake, signals_count, started_at, finished_at
signals               project_id, source_id, kind, title, content, data(json),
                      source_url, retrieved_at, classification, weight(0..1)
personas              project_id, type, name, headline, summary, position,
                      customer_segment? (segment it was built from), generated_by
persona_attributes    persona_id, category, label, value, evidence_level, rationale,
                      classification
persona_attribute_signal   pivot: persona_attribute_id, signal_id
targeting_specs       project_id, version (unique per project), schema_version, spec(jsonb),
                      status, created_at        – spec is validated against the schema on save
warnings              project_id, targeting_spec_id?, persona_id?, code, severity,
                      platform?, message, context(json)
customer_imports      project_id (one per project), status, filename, raw_path? (encrypted upload
                      until aggregated), columns (encrypted), mapping, row_count,
                      aggregates / segments / segment_model (encrypted), error, processed_at
personal_access_tokens     Sanctum
jobs / job_batches / failed_jobs / cache / sessions    Laravel defaults
```

### Enums (PHP backed enums, stored as strings)

- `MarketRelationship`: b2c, b2b, b2b2c, b2g, non_profit
- `Reach`: hyperlocal, regional, national, dach, international
- `DecisionMode`: impulse, considered, complex
- `CampaignGoal`: sales, leads, recruiting, awareness, members_donations, app_installs, event_attendance
- `TicketSize`: low, medium, high
- `SourceType`: website_crawl, google_reviews, meta_ad_library, keyword_planner, web_research
- `SourceStatus`: pending, running, completed, failed, skipped
- `SignalKind`: offer, audience, pain_point, motivation, objection, keyword, competitor_ad, review, demographic, channel, trend, customer_data
- `PersonaType`: buyer, decision_maker, user, influencer, gatekeeper, applicant, multiplier, existing_customer, negative
- `EvidenceLevel`: sourced, plausible, hypothesis
- `DataClassification`: public, client_confidential
- `WarningCode`, `WarningSeverity` (info, warning, critical), `Platform` (meta, google, linkedin)
- `CustomerImportStatus`: awaiting_mapping, processing, ready, failed; `CustomerField`: the meaning of a customer CSV column (identifiers are deliberately not in it)

### Evidence rules

- `sourced`: at least one linked signal.
- `plausible`: at least two linked signals (several weak signals).
- `hypothesis`: no linked signal; must be verified with the client.
- The model may *claim* a level; `EvidenceLevelResolver` only ever **downgrades** a claim that is not backed by valid signal links.

### Classification propagation

Signals and persona attributes carry a `DataClassification`. Any LLM request whose inputs include a `client_confidential` item is itself `client_confidential` (`DataClassification::highest()`), so it can only reach the local model.

## 3. Pipeline (queued jobs, Redis in production, `sync` in tests)

```
[Run research] ──► ResearchPlanner (dimensions ► source list)
                     │ creates Source rows (pending)
                     ▼
                 Bus::batch( RunSourceJob × n )      progress per Source, polled by Livewire
                     │ finally
                     ▼
                 FinishResearchJob  ── auto_continue? ──► GeneratePersonasJob ──► BuildTargetingSpecJob
```

- A run starts only through `Project::claimRun()`, which sets a new `run_id`; every job carries it and does nothing once it is no longer current. The scheduled `felt:reap-stuck` releases stalled runs.
- `RunSourceJob` resolves the connector for its `SourceType`, writes `Signal`s, updates `progress`/`message`. A failed source does not fail the batch (`allowFailures`); its error is shown in the UI.
- `GeneratePersonasJob`: `PersonaTypePlanner` (dimensions ► 3–6 persona types incl. one negative) ► `PersonaGenerator` (public signals ► CloudLlm) ► optional `PersonaRefiner` (confidential briefing and customer aggregates ► LocalLlm only; matches customer segments to personas and builds personas for uncovered segments).
- `BuildTargetingSpecJob` (`TargetingSpecBuilder`): targeting draft per persona (LLM, `targeting_draft` prompt) ► `MetaSpecBuilder` / `GoogleSpecBuilder` / `LinkedInSpecBuilder` / `TikTokSpecBuilder` ► `MetaInterestValidator`, `LinkedInOptionValidator` and `TikTokOptionValidator` (targeting search or option lists, replace/drop) ► `SensitiveAttributeGuard` ► negative persona exclusions ► `SpecialAdCategoryPolicy` ► TikTok special ad category rules ► reach estimates, LinkedIn audience counts, TikTok audience sizes and keyword metrics ► `PersonaOverlapAnalyzer` ► `CustomerAudiencePlanner` (customer lists) ► `TargetingSpecWriter` (schema validation, new version, warnings).

### Customer data (optional)

```
[Upload CSV] ─► CustomerImporter::upload  (ColumnDetector suggests a mapping; identifier and sensitive
                │                          columns are locked; file stored encrypted)
[Confirm]   ─► AggregateCustomerImportJob ─► CustomerAggregator (groups ≥ 5) + CustomerSegmenter (k-means,
                                             SegmentModel) ─► encrypted aggregates; raw file deleted
[Build lists] ─► HashedAudienceExporter   (customer file posted again with a confirmed legal basis; read in
                                           memory, normalised, SHA-256 hashed, ZIP streamed and deleted)
```

The import never reads identifier columns. The hashed list export is the one place identifiers are read, and nothing from it is stored. Customer aggregates are `client_confidential`; without a local model they are used as statistics only.

### Which sources run (ResearchPlanner)

| Source | Runs when |
|---|---|
| website_crawl | project has a website |
| web_research | always |
| google_reviews | B2C/B2B2C or hyperlocal/regional reach (client + competitors with names) |
| meta_ad_library | competitors given and Meta is a recommended platform |
| keyword_planner | always (search demand), seeds from offer and website |

Platform recommendation: Meta for B2C, B2B2C, non-profit, recruiting, awareness, app installs, events; Google Search for considered/complex decisions, leads and sales. Since v0.3, B2B/B2G projects with the goal leads, awareness, events or recruiting lead with LinkedIn, and LinkedIn is built for every B2B/B2G and recruiting project. Since v0.5, TikTok is built for B2C, B2B2C, non-profit and recruiting projects, always as a secondary platform (never the lead platform). Meta and Google are produced in the spec unless a persona is negative; the spec flags the primary platform per persona.

### Which persona types (PersonaTypePlanner)

- B2C: buyer (×2 for considered/high ticket), existing_customer
- B2B / B2G with complex decision mode: decision_maker, user, influencer, gatekeeper; otherwise decision_maker + user
- B2B2C: buyer (end customer) + decision_maker (channel partner)
- Non-profit or members/donations: buyer (supporter/donor) + multiplier
- Recruiting: applicant (×2) + multiplier
- Always one `negative` persona; total clamped to 3–6.

## 4. LLM layer

```
LlmRouter::complete(LlmRequest) ─ classification? ─ public ──────────► CloudLlm (Anthropic, web search)
                                                 └ client_confidential ► LocalLlm (OpenAI-compatible)
```

- `LlmRequest` carries `DataClassification`, prompt, optional JSON schema, `webSearch` flag.
- `client_confidential` never reaches `CloudLlm`: the router refuses it, and `CloudLlm` itself throws `ClassificationViolation` (defence in depth). If no local model is configured, confidential requests fail; they never fall back to the cloud.
- Web search on a confidential request is rejected.
- `StructuredOutput` renders a prompt template from `resources/prompts/*.md`, validates the JSON answer against `resources/schemas/llm/*.json`, and retries with the validation errors (configurable, default 2 retries).
- `FakeLlm` (deterministic, derived from the request context) is used in tests and when no model is configured, so the full pipeline runs offline.

## 5. Connectors

Each connector is an interface in `app/Connectors/Contracts` with a live implementation and a fake. `ConnectorServiceProvider` binds the fake when the API keys are missing or `FELT_FAKE_CONNECTORS=true`. Tests always use fakes and `Http::preventStrayRequests()`.

| Interface | Live | API |
|---|---|---|
| `WebsiteCrawler` | `HttpWebsiteCrawler` | plain HTTP, same host, page limit |
| `ReviewsProvider` | `GooglePlacesReviewsProvider` | Places API (New) `places:searchText`, place details |
| `AdLibrary` | `MetaAdLibrary` | Graph API `ads_archive` |
| `KeywordPlanner` | `GoogleAdsKeywordPlanner` | Google Ads REST `generateKeywordIdeas`, `generateKeywordHistoricalMetrics` |
| `MetaTargeting` | `MetaMarketingTargeting` | Graph API `act_{id}/targetingsearch`, `search?type=adlocale`, `act_{id}/delivery_estimate` |
| `LinkedInTargeting` (v0.3) | `LinkedInMarketingTargeting` | LinkedIn Marketing API (versioned REST) `adTargetingEntities` (typeahead and facet lists), `audienceCounts` |
| `TikTokTargeting` (v0.5) | `TikTokMarketingTargeting` | TikTok API for Business v1.3 `tool/interest_category`, `tool/action_category`, `tool/region`, `tool/language`, `ad/audience_size/estimate` (`Access-Token` header) |

The LinkedIn and TikTok bindings are the exceptions to the automatic fallback: without keys the fake is bound, but it is only *used* on demo installs (`RuntimeMode::linkedInUsable()`, `RuntimeMode::tikTokUsable()`). A live install skips the platform with a `linkedin_not_configured` or `tiktok_not_configured` warning. The TikTok endpoint paths come from TikTok's official SDK; the response fields inside `data` are not confirmed against a live account yet and are read leniently (an unreadable audience size is reported as unavailable).

## 6. Targeting spec JSON (schema v1.0.0 → v4.0.0)

New specs use schema 4.0.0 (`resources/schemas/targeting-spec.v4.json`). The v1.0.0 layout below is the base; the
versions after it only add fields (see the end of this section). Schema files use JSON Schema 2020-12. v1.0.0 top level:

```json
{
  "schema_version": "1.0.0",
  "spec_version": 1,
  "generated_at": "2026-12-12T10:00:00+00:00",
  "generator": { "name": "felt", "version": "0.1.0" },
  "project": { "id": "01J…", "client_name": "…", "website": "…", "language": "de",
               "regions": [ … ], "dimensions": { "market_relationship": "b2c", "reach": "hyperlocal",
               "decision_mode": "impulse", "campaign_goal": "sales", "ticket_size": "low" } },
  "special_ad_categories": [],
  "personas": [ {
      "id": "…", "type": "buyer", "name": "…", "is_negative": false, "primary_platform": "meta",
      "summary": "…", "evidence": { "sourced": 4, "plausible": 3, "hypothesis": 2 },
      "meta":   { "age_min": 25, "age_max": 44, "genders": [], "geo_locations": {…}, "locales": [ {"key": 5, "name": "German"} ],
                  "interests": [ {"id": "6003…", "name": "Wine", "validated": true, "source_term": "wine lovers", "match": "exact"} ],
                  "behaviors": [], "exclusions": { "interests": [], "behaviors": [], "custom_audiences": [] },
                  "placements": {…}, "audience_strategy": {…}, "custom_audience_seeds": [ … ], "lookalikes": [ … ],
                  "reach_estimate": { "lower": 120000, "upper": 140000, "status": "ok" } },
      "google": { "keywords": [ {"text": "…", "match_type": "PHRASE", "avg_monthly_searches": 880, "cpc_low": 0.4, "cpc_high": 1.2, "currency": "EUR"} ],
                  "negative_keywords": [ … ], "custom_segments": [ … ], "in_market_segments": [ … ], "affinity_segments": [ … ],
                  "demographics": {…}, "locations": [ … ], "languages": [ … ], "ad_schedule": [ … ], "volume_summary": {…} }
  } ],
  "warnings": [ { "code": "persona_overlap", "severity": "warning", "platform": "meta", "persona_id": "…", "message": "…" } ]
}
```

Hard rules enforced in code and by the schema: every Meta interest/behavior/exclusion item has an `id` and `"validated": true`; negative personas have `meta`/`google` set to `null` and feed exclusions of the others; specs are immutable once written (new build = new version).

**Schema v2.0.0 (v0.3):** `resources/schemas/targeting-spec.v2.json` adds `personas[].linkedin` (null when LinkedIn is not built) with `locations`, `unresolved_locations`, `interface_locales`, `job_titles`, `skills`, `job_functions`, `seniorities`, `industries`, `company_sizes`, `exclusions` (every entity: `urn`, `name`, `facet`, `"validated": true`), `audience_expansion`, `audience_count` and `restrictions_applied`, plus `exclusion_contributions.linkedin` on the negative persona and `linkedin` as a platform value. `SpecSchemaValidator` validates each spec against the schema of its own `schema_version`, so v1 specs stay readable.

**Schema v3.0.0 (v0.4):** `resources/schemas/targeting-spec.v3.json` adds a top-level `custom_audiences` block (null without customer data): `source`, `classification` (`client_confidential`), `identifiers`, `hashing` (`sha256`) and `lists`. Each list has `id`, `name`, `segment`, `persona_id`, `customers`, `uses` (`exclusion`, `lookalike_seed` or `persona_seed`, each with `persona_ids`) and `files` per platform (`file`, `min_size`, `below_minimum`, `notes`). The spec describes the lists only; the hashed files are built on demand and never stored. v1 and v2 specs stay readable, and `SpecDiffer` compares across versions (missing keys read as empty).

**Schema v4.0.0 (v0.5):** `resources/schemas/targeting-spec.v4.json` adds `personas[].tiktok` (null when TikTok is not built, always null for the negative persona) with `locations`, `unresolved_locations`, `languages`, `interests` (every option: `id`, `name`, `type`, `"validated": true`), `age_groups` (`AGE_18_24` … `AGE_55_100`), `gender` (`GENDER_UNLIMITED`, `GENDER_MALE`, `GENDER_FEMALE`), `video_interactions` and `creator_interactions` (each `categories`, `user_actions`, `period_days`), `excluded_custom_audiences`, `targeting_expansion`, `rationale`, `audience_size` (`lower`, `upper`, `status`) and `restrictions_applied`. `tiktok` is allowed as a warning platform and as a customer list file platform, but not as `primary_platform`.

## 7. Warnings

| Code | Severity | When |
|---|---|---|
| special_ad_category | critical | employment, housing, financial products, social issues/politics detected; restrictions applied |
| sensitive_attribute_excluded | critical | segment only reachable via health, religion, politics, sexual orientation, ethnicity |
| interest_replaced / interest_dropped | info / warning | interest did not exist in the Marketing API |
| audience_too_small / audience_too_broad | warning | reach estimate outside thresholds for the project's reach |
| lookalike_seed_too_small | warning | seed estimated below 1,000 people |
| persona_overlap | warning | two personas share most of their targeting |
| low_search_volume | warning | keyword set below the volume threshold |
| hypothesis_heavy | info | most attributes of a persona are hypotheses |
| source_failed | warning | a research source failed |
| linkedin_option_replaced / linkedin_option_dropped | info / warning | LinkedIn title, skill or attribute did not exist in the Marketing API |
| linkedin_location_unresolved | warning | region (or postal codes) not found as a LinkedIn location; the country is used |
| linkedin_not_configured | warning | LinkedIn would apply but the install has no LinkedIn access |
| tiktok_option_replaced / tiktok_option_dropped | info / warning | TikTok interest or behaviour category did not exist in the API's lists |
| tiktok_location_unresolved | warning | region (or postal codes) not found as a TikTok location; the country is used |
| tiktok_not_configured | warning | TikTok would apply but the install has no TikTok access |
| tiktok_not_allowed | critical | social issues/politics project: TikTok does not allow political ads, no TikTok block |
| briefing_not_used | warning | a confidential briefing exists, but there is no local model to use it |
| customer_data_statistics_only | warning | customer data exists, but without a local model it is used as statistics only |
| customer_regions | info | where the imported customers are, to check against the target regions |
| customer_segment_not_covered | info | a customer segment is described by no persona |
| customer_list_too_small | warning | a customer list that a persona uses is below a platform's minimum (Meta 100, Google 100, LinkedIn 300, TikTok 1,000) |
| customer_list_segments_unavailable | info | customer data imported before v0.4 has no segment model; per-segment lists need a new import |

## 8. Outputs

- Persona cards: `/projects/{id}` (Personas tab).
- Report: `/projects/{id}/report` (web) and `/projects/{id}/report.pdf` (dompdf).
- Spec: `/projects/{id}/spec.json` (download, session auth) and `GET /api/projects/{id}/spec[?version=N]` (Sanctum token with `spec:read` ability). `GET /api/projects` lists projects.
- Hashed customer lists: `POST /projects/{id}/customer-lists` (form on the Customers tab, session auth, legal-basis confirmation) returns a ZIP with `meta/`, `google/` and `linkedin/` CSVs and a README; nothing is stored.
- Version comparison: "Compare with" on the targeting tab and `GET /api/projects/{id}/spec/diff[?from=N&to=M]` (same token; defaults to the latest version against the one before). Personas are matched by id, then by name, because regenerated personas get new ids.

## 9. Roadmap

Out of scope for v0.1, and where those items stand now:

| Item | Status |
|------|--------|
| Customer data upload and local clustering | Done, first released as 0.2.0 (CSV import, k-anonymous aggregates, k-means segments) |
| Comparison of two spec versions | Done in v0.3 (targeting tab and `GET /api/projects/{id}/spec/diff`) |
| LinkedIn | Done in v0.3 for B2B/B2G and recruiting (spec schema 2.0.0) |
| Hashed custom audience upload | Done in v0.4 as hashed files to download for Meta, Google and LinkedIn (spec schema 3.0.0, `custom_audiences`); TikTok files since v0.5 |
| TikTok targeting | Done in v0.5 for B2C, B2B2C, non-profit and recruiting, as a secondary platform (spec schema 4.0.0); live connector not yet verified against a live account |
| PHPStan level 9 (needs typed DTOs instead of spec arrays) | **In progress**: enforced for new code, older errors in `phpstan-baseline.neon`; model drafts (targeting and personas), all platform blocks and connector responses are typed; customer data, `FakeLlm` and the tests are left |
| Creating audiences in ad accounts (including uploading the hashed lists through the platform APIs) | Open, not yet prioritised |
| Nextcloud export | Open, not yet prioritised |
| Feedback loop from vigilo / Lodgely performance data | Open, not yet prioritised |

Priority: PHPStan level 9 first. The other open items have no order yet.
