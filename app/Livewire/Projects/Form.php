<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\Reach;
use App\Enums\TicketSize;
use App\Models\Project;
use App\Support\Competitor;
use App\Support\Region;
use App\Targeting\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Create or edit a client project. The five dimensions decide which sources are researched,
 * which platforms are recommended and which persona types are generated.
 */
#[Layout('layouts.app')]
final class Form extends Component
{
    public ?Project $project = null;

    public string $client_name = '';

    public string $website = '';

    public string $offer_description = '';

    public string $language = 'de';

    /** @var list<array<string, mixed>> */
    public array $regions = [];

    /** @var list<array{name: string, website: string}> */
    public array $competitors = [];

    public string $market_relationship = 'b2c';

    public string $reach = 'regional';

    public string $decision_mode = 'considered';

    public string $campaign_goal = 'leads';

    public string $ticket_size = 'medium';

    public string $confidential_notes = '';

    public function mount(?Project $project = null): void
    {
        if ($project !== null && $project->exists) {
            $this->authorize('update', $project);
            $this->project = $project;
            $this->client_name = $project->client_name;
            $this->website = (string) $project->website;
            $this->offer_description = $project->offer_description;
            $this->language = $project->language;
            $this->regions = array_map(fn (Region $r): array => $this->regionRow($r->toArray()), $project->regionList());
            $this->competitors = array_map(
                static fn (Competitor $c): array => ['name' => $c->name, 'website' => (string) $c->website],
                $project->competitorList(),
            );
            $this->market_relationship = $project->market_relationship->value;
            $this->reach = $project->reach->value;
            $this->decision_mode = $project->decision_mode->value;
            $this->campaign_goal = $project->campaign_goal->value;
            $this->ticket_size = $project->ticket_size->value;
            $this->confidential_notes = (string) $project->confidential_notes;
        } else {
            $this->authorize('create', Project::class);
            $this->project = null;
        }

        if ($this->regions === []) {
            $this->addRegion();
        }
    }

    public function addRegion(): void
    {
        $this->regions = [...$this->regions, $this->regionRow(['type' => 'country', 'country' => 'DE'])];
    }

    public function removeRegion(int $index): void
    {
        $this->regions = array_values(array_filter($this->regions, static fn (int $key): bool => $key !== $index, ARRAY_FILTER_USE_KEY));
    }

    public function addCompetitor(): void
    {
        if (count($this->competitors) < 5) {
            $this->competitors = [...$this->competitors, ['name' => '', 'website' => '']];
        }
    }

    public function removeCompetitor(int $index): void
    {
        $this->competitors = array_values(array_filter($this->competitors, static fn (int $key): bool => $key !== $index, ARRAY_FILTER_USE_KEY));
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'client_name' => ['required', 'string', 'max:160'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'offer_description' => ['required', 'string', 'min:20', 'max:4000'],
            'language' => ['required', Rule::in(array_keys(Locale::LANGUAGE_NAMES))],
            'regions' => ['required', 'array', 'min:1', 'max:20'],
            'regions.*.type' => ['required', Rule::in(Region::TYPES)],
            'regions.*.country' => ['required', Rule::in(array_keys(Locale::COUNTRY_NAMES))],
            'regions.*.label' => ['nullable', 'required_unless:regions.*.type,country', 'string', 'max:120'],
            'regions.*.latitude' => ['nullable', 'required_if:regions.*.type,radius', 'numeric', 'between:-90,90'],
            'regions.*.longitude' => ['nullable', 'required_if:regions.*.type,radius', 'numeric', 'between:-180,180'],
            'regions.*.radius_km' => ['nullable', 'required_if:regions.*.type,radius', 'integer', 'between:1,500'],
            'regions.*.postal_codes' => ['nullable', 'required_if:regions.*.type,postal_codes', 'string', 'max:2000'],
            'competitors' => ['array', 'max:5'],
            'competitors.*.name' => ['required', 'string', 'max:160'],
            'competitors.*.website' => ['nullable', 'url:http,https', 'max:255'],
            'market_relationship' => ['required', Rule::enum(MarketRelationship::class)],
            'reach' => ['required', Rule::enum(Reach::class)],
            'decision_mode' => ['required', Rule::enum(DecisionMode::class)],
            'campaign_goal' => ['required', Rule::enum(CampaignGoal::class)],
            'ticket_size' => ['required', Rule::enum(TicketSize::class)],
            'confidential_notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'regions.*.label' => 'region name',
            'regions.*.country' => 'country',
            'regions.*.latitude' => 'latitude',
            'regions.*.longitude' => 'longitude',
            'regions.*.radius_km' => 'radius',
            'regions.*.postal_codes' => 'postal codes',
            'competitors.*.name' => 'competitor name',
            'competitors.*.website' => 'competitor website',
            'offer_description' => 'offer',
        ];
    }

    /**
     * Plain-language messages for the conditional region rules (the defaults name internal fields).
     *
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'regions.*.label.required_unless' => 'Give this region a name, e.g. the city or area.',
            'regions.*.latitude.required_if' => 'A radius needs a centre: enter the latitude.',
            'regions.*.longitude.required_if' => 'A radius needs a centre: enter the longitude.',
            'regions.*.radius_km.required_if' => 'Enter the radius in kilometres.',
            'regions.*.postal_codes.required_if' => 'Enter at least one postal code.',
            'offer_description.min' => 'Describe the offer in at least :min characters: it drives the research.',
        ];
    }

    public function save(): void
    {
        if ($this->project !== null) {
            $this->authorize('update', $this->project);
        } else {
            $this->authorize('create', Project::class);
        }

        $data = $this->validate();

        $attributes = [
            'client_name' => trim($data['client_name']),
            'website' => $data['website'] !== '' && $data['website'] !== null ? $data['website'] : null,
            'offer_description' => trim($data['offer_description']),
            'language' => $data['language'],
            'regions' => array_map(static function (array $row): array {
                if (($row['type'] ?? '') === 'country' && trim((string) ($row['label'] ?? '')) === '') {
                    $row['label'] = Locale::countryName((string) $row['country']);
                }

                return Region::fromArray($row)->toArray();
            }, $data['regions']),
            'competitors' => array_values(array_map(
                static fn (array $row): array => Competitor::fromArray($row)->toArray(),
                $data['competitors'] ?? [],
            )),
            'market_relationship' => $data['market_relationship'],
            'reach' => $data['reach'],
            'decision_mode' => $data['decision_mode'],
            'campaign_goal' => $data['campaign_goal'],
            'ticket_size' => $data['ticket_size'],
            'confidential_notes' => trim((string) $data['confidential_notes']) !== '' ? trim((string) $data['confidential_notes']) : null,
        ];

        if ($this->project !== null) {
            $this->project->update($attributes);
            $project = $this->project;
            session()->flash('status', 'Project saved. Re-run the research to apply the changes.');
        } else {
            $project = Project::query()->create($attributes);
            session()->flash('status', 'Project created. Start the research when you are ready.');
        }

        $this->redirectRoute('projects.show', ['project' => $project], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.projects.form', [
            'languages' => Locale::LANGUAGE_NAMES,
            'countries' => Locale::COUNTRY_NAMES,
            'regionTypes' => [
                'country' => 'Whole country',
                'region' => 'Region / state',
                'city' => 'City',
                'radius' => 'Radius around a point',
                'postal_codes' => 'Postal codes',
            ],
            'dimensions' => [
                'market_relationship' => ['Market relationship', MarketRelationship::cases()],
                'reach' => ['Reach', Reach::cases()],
                'decision_mode' => ['Decision mode', DecisionMode::cases()],
                'campaign_goal' => ['Campaign goal', CampaignGoal::cases()],
                'ticket_size' => ['Ticket size', TicketSize::cases()],
            ],
        ])->title($this->project !== null ? 'Edit '.$this->project->client_name : 'New client project');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function regionRow(array $data): array
    {
        $postal = $data['postal_codes'] ?? [];

        return [
            'type' => (string) ($data['type'] ?? 'country'),
            'label' => (string) ($data['label'] ?? ''),
            'country' => (string) ($data['country'] ?? 'DE'),
            'latitude' => isset($data['latitude']) ? (string) $data['latitude'] : '',
            'longitude' => isset($data['longitude']) ? (string) $data['longitude'] : '',
            'radius_km' => isset($data['radius_km']) ? (string) $data['radius_km'] : '',
            'postal_codes' => is_array($postal) ? implode(', ', $postal) : (string) $postal,
        ];
    }
}
