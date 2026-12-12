<?php

declare(strict_types=1);

namespace App\Personas;

use App\Enums\DataClassification;
use App\Enums\EvidenceLevel;
use App\Enums\PersonaType;
use App\Llm\StructuredOutput;
use App\Models\Persona;
use App\Models\Project;
use App\Models\Signal;
use App\Support\Region;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates personas from public signals with the cloud model.
 */
final class PersonaGenerator
{
    private const MAX_SIGNALS = 80;

    public function __construct(
        private readonly StructuredOutput $llm,
        private readonly PersonaTypePlanner $planner,
        private readonly EvidenceLevelResolver $evidence,
    ) {}

    /**
     * @return list<Persona>
     */
    public function generate(Project $project): array
    {
        // Only public signals may go to the cloud model.
        $signals = $project->signals()
            ->where('classification', DataClassification::Public)
            ->orderByDesc('weight')
            ->orderBy('id')
            ->limit(self::MAX_SIGNALS)
            ->get();

        $plan = $this->planner->plan($project);

        $result = $this->llm->generate('persona_generation', [
            'project' => [
                'client_name' => $project->client_name,
                'website' => $project->website,
                'offer_description' => $project->offer_description,
                'language' => $project->language,
                'regions' => array_map(static fn (Region $r): string => $r->describe(), $project->regionList()),
                'dimensions' => $project->dimensions(),
            ],
            'persona_types' => array_map(static fn (array $p): array => ['type' => $p['type']->value, 'focus' => $p['focus']], $plan),
            'signals' => $signals->map(static fn (Signal $s): array => [
                'id' => $s->id,
                'kind' => $s->kind->value,
                'title' => $s->title,
                'content' => Str::limit($s->content, 400),
            ])->values()->all(),
        ], DataClassification::Public);

        /** @var array<int, true> $allowed */
        $allowed = $signals->mapWithKeys(static fn (Signal $s): array => [$s->id => true])->all();

        return DB::transaction(function () use ($project, $result, $allowed, $plan): array {
            $project->personas()->delete();

            $personas = [];
            foreach (array_slice((array) $result->data['personas'], 0, PersonaTypePlanner::MAX) as $position => $data) {
                $type = PersonaType::tryFrom((string) $data['type']) ?? ($plan[$position]['type'] ?? PersonaType::Buyer);

                $persona = new Persona([
                    'type' => $type,
                    'name' => Str::limit((string) $data['name'], 250, ''),
                    'headline' => Str::limit((string) $data['headline'], 250, ''),
                    'summary' => (string) $data['summary'],
                    'position' => $position,
                    'generated_by' => $result->response->driver,
                ]);
                $project->personas()->save($persona);

                foreach ((array) $data['attributes'] as $attribute) {
                    $resolved = $this->evidence->resolve(
                        EvidenceLevel::from((string) $attribute['evidence_level']),
                        array_values(array_map('intval', (array) $attribute['signal_ids'])),
                        $allowed,
                    );

                    $model = $persona->personaAttributes()->create([
                        'category' => (string) $attribute['category'],
                        'label' => Str::limit((string) $attribute['label'], 250, ''),
                        'value' => (string) $attribute['value'],
                        'evidence_level' => $resolved['level'],
                        'rationale' => trim(((string) ($attribute['rationale'] ?? '')).($resolved['downgraded'] ? ' (Downgraded: claimed evidence was not backed by enough linked signals.)' : '')),
                        'classification' => DataClassification::Public,
                    ]);
                    $model->signals()->sync($resolved['signal_ids']);
                }

                $personas[] = $persona;
            }

            return $personas;
        });
    }
}
