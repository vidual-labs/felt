<?php

declare(strict_types=1);

namespace App\Personas;

use App\Customers\CustomerAggregator;
use App\Customers\CustomerImporter;
use App\Enums\DataClassification;
use App\Enums\EvidenceLevel;
use App\Enums\PersonaType;
use App\Enums\SignalKind;
use App\Llm\LlmRouter;
use App\Llm\StructuredOutput;
use App\Models\CustomerImport;
use App\Models\Persona;
use App\Models\Project;
use App\Models\Signal;
use App\Personas\Drafts\RefinedAttributeDraft;
use App\Personas\Drafts\RefinementDraft;
use Illuminate\Support\Str;

/**
 * Adds what the client knows about its customers: the confidential briefing and aggregated customer data
 * (with its segments). Runs on the local model only: the request is classified client_confidential, which
 * the router never sends to the cloud. Segments are matched to personas; a segment no persona covers can
 * become a new persona while there is room for one.
 */
final class PersonaRefiner
{
    public const MAX_NEW_PERSONAS = 2;

    public function __construct(
        private readonly StructuredOutput $llm,
        private readonly LlmRouter $router,
    ) {}

    /**
     * True when real research runs on the cloud model but no local model is configured. The fake local
     * model would then invent "sourced" attributes from confidential input, so that input is left out of
     * the model step and a warning is shown instead. In full demo mode (both fake) the fake refinement runs.
     */
    public function localModelMissing(): bool
    {
        return $this->router->local()?->isFake() !== false
            && $this->router->cloud()?->isFake() === false;
    }

    public function skipsBriefing(Project $project): bool
    {
        return $project->hasConfidentialNotes() && $this->localModelMissing();
    }

    public function skipsCustomerData(Project $project): bool
    {
        return $project->readyCustomerImport() !== null && $this->localModelMissing();
    }

    public function refine(Project $project): int
    {
        // Confidential inputs become signals so attributes derived from them are traceable.
        $project->signals()->whereNull('source_id')->where('classification', DataClassification::ClientConfidential)->delete();

        $customers = $project->readyCustomerImport();
        $this->resetCoverage($customers);
        $hasBriefing = $project->hasConfidentialNotes();
        if ((! $hasBriefing && $customers === null) || $this->localModelMissing()) {
            return 0;
        }

        $signals = [];
        if ($hasBriefing) {
            $signals['briefing'] = new Signal([
                'kind' => SignalKind::Audience,
                'title' => 'Client briefing (confidential)',
                'content' => (string) $project->confidential_notes,
                'source_url' => 'felt://projects/'.$project->public_id.'/briefing',
                'retrieved_at' => now(),
                'classification' => DataClassification::ClientConfidential,
                'weight' => 0.9,
            ]);
            $project->signals()->save($signals['briefing']);
        }
        if ($customers !== null && $customers->aggregates !== null) {
            $signals['customer_data'] = new Signal([
                'kind' => SignalKind::CustomerData,
                'title' => sprintf('Customer data: %s customers (confidential, aggregated)', number_format((int) $customers->row_count)),
                'content' => CustomerAggregator::summary($customers->aggregates),
                'data' => ['customers' => $customers->row_count, 'segments' => count($customers->segmentList())],
                'source_url' => CustomerImporter::signalUrl($project),
                'retrieved_at' => $customers->processed_at ?? now(),
                'classification' => DataClassification::ClientConfidential,
                'weight' => 1.0,
            ]);
            $project->signals()->save($signals['customer_data']);
        }

        /** @var list<Persona> $personas */
        $personas = $project->personas()->get()->all();
        $segments = $customers?->segmentList() ?? [];
        $room = max(0, min(self::MAX_NEW_PERSONAS, PersonaTypePlanner::MAX - count($personas)));

        $result = $this->llm->generate('persona_refinement', [
            'personas' => array_map(static fn (Persona $p, int $i): array => [
                'index' => $i,
                'type' => $p->type->value,
                'name' => $p->name,
                'summary' => $p->summary,
            ], $personas, array_keys($personas)),
            'briefing' => $hasBriefing ? (string) $project->confidential_notes : '(none)',
            'customers' => isset($signals['customer_data']) ? $signals['customer_data']->content : '(none)',
            'segments' => array_map(static fn (array $s): array => [
                'index' => $s['index'],
                'name' => $s['name'],
                'share_of_customers' => sprintf('%d%%', (int) round($s['share'] * 100)),
                'traits' => $s['traits'],
            ], $segments),
            'new_persona_slots' => $segments === [] ? 0 : $room,
        ], DataClassification::ClientConfidential);

        $draft = RefinementDraft::fromArray($result->data);

        $count = 0;
        foreach ($draft->attributes as ['persona' => $index, 'attribute' => $attribute]) {
            $persona = $personas[$index] ?? null;
            $signal = $signals[$attribute->source] ?? null;
            if ($persona !== null && $signal !== null) {
                $this->addAttribute($persona, $attribute, $signal);
                $count++;
            }
        }

        if ($customers !== null && $segments !== [] && isset($signals['customer_data'])) {
            $count += $this->applySegments($project, $customers, $personas, $draft, $room, $signals['customer_data'], $result->response->driver);
        }

        return $count;
    }

    /**
     * @param  list<Persona>  $personas
     */
    private function applySegments(Project $project, CustomerImport $customers, array $personas, RefinementDraft $draft, int $room, Signal $signal, string $driver): int
    {
        $segments = $customers->segmentList();
        $byIndex = [];
        foreach ($segments as $position => $segment) {
            $byIndex[$segment['index']] = $position;
        }

        foreach ($draft->segmentMatches as $match) {
            $position = $byIndex[$match['segment']] ?? null;
            $persona = $match['persona'] !== null ? ($personas[$match['persona']] ?? null) : null;
            if ($position === null || $persona === null || $persona->type === PersonaType::Negative) {
                continue;
            }
            $segments[$position]['persona_id'] = $persona->public_id;
            $segments[$position]['coverage'] = 'matched';
        }

        $added = 0;
        $negative = collect($personas)->first(static fn (Persona $p): bool => $p->type === PersonaType::Negative);
        $nextPosition = $negative !== null ? $negative->position : count($personas);
        foreach ($draft->newPersonas as $new) {
            $position = $byIndex[$new->segmentIndex] ?? null;
            if ($position === null || $added >= $room || $segments[$position]['coverage'] !== null) {
                continue;
            }

            $persona = new Persona([
                // There is exactly one negative persona, and it never comes from a segment.
                'type' => $new->type === PersonaType::Negative ? PersonaType::Buyer : $new->type,
                'name' => Str::limit($new->name, 250, ''),
                'headline' => Str::limit($new->headline, 250, ''),
                'summary' => $new->summary,
                'position' => $nextPosition + $added,
                'customer_segment' => $segments[$position]['index'],
                'generated_by' => $driver,
            ]);
            $project->personas()->save($persona);
            foreach ($new->attributes as $attribute) {
                $this->addAttribute($persona, $attribute, $signal);
            }

            $segments[$position]['persona_id'] = $persona->public_id;
            $segments[$position]['coverage'] = 'new_persona';
            $added++;
        }
        // The negative persona stays last.
        if ($negative !== null && $added > 0) {
            $negative->update(['position' => $nextPosition + $added]);
        }

        foreach ($segments as $position => $segment) {
            $segments[$position]['coverage'] ??= 'not_covered';
        }
        $customers->update(['segments' => $segments]);

        return $added;
    }

    private function addAttribute(Persona $persona, RefinedAttributeDraft $attribute, Signal $signal): void
    {
        $model = $persona->personaAttributes()->create([
            'category' => $attribute->category,
            'label' => Str::limit($attribute->label, 250, ''),
            'value' => $attribute->value,
            'evidence_level' => EvidenceLevel::Sourced,
            'rationale' => $attribute->rationale,
            'classification' => DataClassification::ClientConfidential,
        ]);
        $model->signals()->sync([$signal->id]);
    }

    /** Coverage is recomputed on every refinement; without a model step it stays unknown. */
    private function resetCoverage(?CustomerImport $customers): void
    {
        if ($customers === null || $customers->segmentList() === []) {
            return;
        }
        $customers->update(['segments' => array_map(static fn (array $s): array => ['persona_id' => null, 'coverage' => null] + $s, $customers->segmentList())]);
    }
}
