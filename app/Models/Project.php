<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\ProjectStatus;
use App\Enums\Reach;
use App\Enums\TicketSize;
use App\Support\Competitor;
use App\Support\Redact;
use App\Support\Region;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $public_id
 * @property string $client_name
 * @property string|null $website
 * @property string $offer_description
 * @property string $language
 * @property list<array<string, mixed>> $regions
 * @property list<array<string, mixed>>|null $competitors
 * @property CampaignGoal $campaign_goal
 * @property MarketRelationship $market_relationship
 * @property Reach $reach
 * @property DecisionMode $decision_mode
 * @property TicketSize $ticket_size
 * @property string|null $confidential_notes
 * @property ProjectStatus $status
 * @property bool $auto_continue
 * @property string|null $last_error
 * @property string|null $run_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read CustomerImport|null $customerImport
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'client_name',
        'website',
        'offer_description',
        'language',
        'regions',
        'competitors',
        'campaign_goal',
        'market_relationship',
        'reach',
        'decision_mode',
        'ticket_size',
        'confidential_notes',
        'status',
        'auto_continue',
        'last_error',
    ];

    protected $attributes = [
        'status' => 'draft',
        'language' => 'de',
    ];

    /**
     * @return array<string, string>
     */
    /**
     * Atomically moves an idle project into a busy step and starts a new run. Returns the run id, or null
     * when another step is already running (two clicks, two tabs, two operators).
     *
     * @param  array<string, scalar|null>  $attributes  extra columns to set in the same update
     */
    public function claimRun(ProjectStatus $status, array $attributes = []): ?string
    {
        $runId = (string) Str::uuid();
        $busy = array_values(array_map(
            static fn (ProjectStatus $s): string => $s->value,
            array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s): bool => $s->isBusy()),
        ));

        $claimed = self::query()
            ->whereKey($this->getKey())
            ->whereNotIn('status', $busy)
            ->update(['status' => $status->value, 'run_id' => $runId, 'last_error' => null, 'updated_at' => now()] + $attributes);

        if ($claimed === 0) {
            return null;
        }
        $this->refresh();

        return $runId;
    }

    /** Whether a queued job started for $runId still belongs to the current run in the given step. */
    public function isCurrentRun(string $runId, ProjectStatus $status): bool
    {
        return $this->run_id === $runId && $this->status === $status;
    }

    protected static function booted(): void
    {
        // The database cascade would skip the model event that removes an unprocessed raw customer file.
        static::deleting(static function (Project $project): void {
            $project->customerImport()->first()?->delete();
        });
    }

    /**
     * Error texts can contain request URLs; credentials are stripped before they are stored or shown.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function lastError(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : Redact::secrets($value));
    }

    protected function casts(): array
    {
        return [
            'regions' => 'array',
            'competitors' => 'array',
            'campaign_goal' => CampaignGoal::class,
            'market_relationship' => MarketRelationship::class,
            'reach' => Reach::class,
            'decision_mode' => DecisionMode::class,
            'ticket_size' => TicketSize::class,
            'status' => ProjectStatus::class,
            'auto_continue' => 'boolean',
            'confidential_notes' => 'encrypted',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return HasMany<Source, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    /**
     * @return HasMany<Signal, $this>
     */
    public function signals(): HasMany
    {
        return $this->hasMany(Signal::class);
    }

    /**
     * @return HasMany<Persona, $this>
     */
    public function personas(): HasMany
    {
        return $this->hasMany(Persona::class)->orderBy('position');
    }

    /**
     * @return HasMany<TargetingSpec, $this>
     */
    public function targetingSpecs(): HasMany
    {
        return $this->hasMany(TargetingSpec::class)->orderByDesc('version');
    }

    /**
     * @return HasOne<TargetingSpec, $this>
     */
    public function latestSpec(): HasOne
    {
        return $this->hasOne(TargetingSpec::class)->ofMany('version', 'max');
    }

    /**
     * @return HasOne<CustomerImport, $this>
     */
    public function customerImport(): HasOne
    {
        return $this->hasOne(CustomerImport::class);
    }

    /** Aggregated customer data, if an import has finished. */
    public function readyCustomerImport(): ?CustomerImport
    {
        $import = $this->customerImport;

        return $import !== null && $import->isReady() ? $import : null;
    }

    /**
     * @return HasMany<Warning, $this>
     */
    public function warnings(): HasMany
    {
        return $this->hasMany(Warning::class);
    }

    /**
     * @return list<Region>
     */
    public function regionList(): array
    {
        return array_values(array_map(
            static fn (array $region): Region => Region::fromArray($region),
            $this->regions,
        ));
    }

    /**
     * @return list<Competitor>
     */
    public function competitorList(): array
    {
        return array_values(array_filter(
            array_map(static fn (array $c): Competitor => Competitor::fromArray($c), $this->competitors ?? []),
            static fn (Competitor $c): bool => $c->name !== '',
        ));
    }

    /**
     * @return list<string> ISO country codes of all regions
     */
    public function countries(): array
    {
        return array_values(array_unique(array_map(
            static fn (Region $r): string => $r->country,
            $this->regionList(),
        )));
    }

    public function hasConfidentialNotes(): bool
    {
        return trim((string) $this->confidential_notes) !== '';
    }

    /**
     * @return array{market_relationship: string, reach: string, decision_mode: string, campaign_goal: string, ticket_size: string}
     */
    public function dimensions(): array
    {
        return [
            'market_relationship' => $this->market_relationship->value,
            'reach' => $this->reach->value,
            'decision_mode' => $this->decision_mode->value,
            'campaign_goal' => $this->campaign_goal->value,
            'ticket_size' => $this->ticket_size->value,
        ];
    }
}
