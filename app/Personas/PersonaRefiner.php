<?php

declare(strict_types=1);

namespace App\Personas;

use App\Enums\DataClassification;
use App\Enums\EvidenceLevel;
use App\Enums\SignalKind;
use App\Llm\LlmRouter;
use App\Llm\StructuredOutput;
use App\Models\Persona;
use App\Models\Project;
use App\Models\Signal;
use Illuminate\Support\Str;

/**
 * Adds attributes from the confidential client briefing. Runs on the local model only:
 * the request is classified client_confidential, which the router never sends to the cloud.
 */
final class PersonaRefiner
{
    public function __construct(
        private readonly StructuredOutput $llm,
        private readonly LlmRouter $router,
    ) {}

    /**
     * True when real research runs on the cloud model but no local model is configured. The fake local
     * model would then invent "sourced" briefing attributes, so the briefing is left out and a warning
     * is shown instead. In full demo mode (both models fake) the fake refinement runs as usual.
     */
    public function skipsBriefing(Project $project): bool
    {
        return $project->hasConfidentialNotes()
            && $this->router->local()?->isFake() !== false
            && $this->router->cloud()?->isFake() === false;
    }

    public function refine(Project $project): int
    {
        // The briefing itself becomes a confidential signal so attributes derived from it are traceable.
        $project->signals()->whereNull('source_id')->where('classification', DataClassification::ClientConfidential)->delete();

        if (! $project->hasConfidentialNotes() || $this->skipsBriefing($project)) {
            return 0;
        }

        $briefing = new Signal([
            'kind' => SignalKind::Audience,
            'title' => 'Client briefing (confidential)',
            'content' => (string) $project->confidential_notes,
            'source_url' => 'felt://projects/'.$project->public_id.'/briefing',
            'retrieved_at' => now(),
            'classification' => DataClassification::ClientConfidential,
            'weight' => 0.9,
        ]);
        $project->signals()->save($briefing);

        /** @var list<Persona> $personas */
        $personas = $project->personas()->get()->all();

        $result = $this->llm->generate('persona_refinement', [
            'personas' => array_map(static fn (Persona $p, int $i): array => [
                'index' => $i,
                'type' => $p->type->value,
                'name' => $p->name,
                'summary' => $p->summary,
            ], $personas, array_keys($personas)),
            'briefing' => (string) $project->confidential_notes,
        ], DataClassification::ClientConfidential);

        $count = 0;
        foreach ((array) $result->data['attributes'] as $attribute) {
            $persona = $personas[(int) $attribute['persona_index']] ?? null;
            if ($persona === null) {
                continue;
            }
            $model = $persona->personaAttributes()->create([
                'category' => (string) $attribute['category'],
                'label' => Str::limit((string) $attribute['label'], 250, ''),
                'value' => (string) $attribute['value'],
                'evidence_level' => EvidenceLevel::Sourced,
                'rationale' => (string) ($attribute['rationale'] ?? 'From the client briefing.'),
                'classification' => DataClassification::ClientConfidential,
            ]);
            $model->signals()->sync([$briefing->id]);
            $count++;
        }

        return $count;
    }
}
