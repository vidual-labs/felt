<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Enums\SignalKind;
use App\Enums\SourceStatus;
use App\Models\Persona;
use App\Models\Project;
use App\Models\Signal;
use App\Models\Source;
use App\Models\TargetingSpec;
use App\Models\Warning;
use App\Projects\ProjectActionNotAllowed;
use App\Projects\ProjectRunner;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A client project: pipeline controls, research progress, signals, personas, targeting and warnings.
 *
 * @property-read Collection<int, Source> $sources
 * @property-read Collection<int, Persona> $personas
 * @property-read array<string, int> $signalCounts
 * @property-read Collection<int, Signal> $signals
 * @property-read Collection<int, TargetingSpec> $specs
 * @property-read TargetingSpec|null $spec
 * @property-read Collection<int, Warning> $warnings
 * @property-read bool $canGeneratePersonas
 * @property-read bool $canBuildSpec
 * @property-read int $failedSources
 */
#[Layout('layouts.app')]
final class Show extends Component
{
    public const TABS = ['overview', 'research', 'personas', 'targeting', 'warnings'];

    public Project $project;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(as: 'v', except: 0)]
    public int $version = 0;

    #[Url(as: 'kind', except: '')]
    public string $signalKind = '';

    public ?string $error = null;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'overview';
        }
    }

    public function selectTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'overview';
    }

    public function runAll(ProjectRunner $runner): void
    {
        $this->act(fn () => $runner->runAll($this->project));
    }

    public function runResearch(ProjectRunner $runner): void
    {
        $this->act(fn () => $runner->research($this->project));
    }

    public function generatePersonas(ProjectRunner $runner): void
    {
        $this->act(fn () => $runner->generatePersonasAndSpec($this->project));
    }

    public function buildSpec(ProjectRunner $runner): void
    {
        $this->act(fn () => $runner->buildSpec($this->project));
        $this->version = 0;
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->project);
        $name = $this->project->client_name;
        $this->project->delete();
        session()->flash('status', "Project “{$name}” deleted.");
        $this->redirectRoute('projects.index', navigate: true);
    }

    /** Called by wire:poll while a step is running. */
    public function refreshStatus(): void
    {
        $this->project->refresh();
        unset($this->sources, $this->personas, $this->specs, $this->spec, $this->warnings, $this->signals, $this->signalCounts);
    }

    /**
     * @return Collection<int, Source>
     */
    #[Computed]
    public function sources(): Collection
    {
        return $this->project->sources()->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Persona>
     */
    #[Computed]
    public function personas(): Collection
    {
        return $this->project->personas()->with('personaAttributes.signals')->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function signalCounts(): array
    {
        /** @var array<string, int> $counts */
        $counts = $this->project->signals()
            ->selectRaw('kind, count(*) as aggregate')
            ->groupBy('kind')
            ->pluck('aggregate', 'kind')
            ->map(static fn ($n): int => (int) $n)
            ->all();

        return $counts;
    }

    /**
     * @return Collection<int, Signal>
     */
    #[Computed]
    public function signals(): Collection
    {
        return $this->project->signals()
            ->with('source:id,type,target')
            ->when(SignalKind::tryFrom($this->signalKind) !== null, fn ($q) => $q->where('kind', $this->signalKind))
            ->orderByDesc('weight')
            ->orderBy('id')
            ->limit(300)
            ->get();
    }

    /**
     * @return Collection<int, TargetingSpec>
     */
    #[Computed]
    public function specs(): Collection
    {
        return $this->project->targetingSpecs()->get(['id', 'project_id', 'version', 'created_at']);
    }

    #[Computed]
    public function spec(): ?TargetingSpec
    {
        $query = $this->project->targetingSpecs();

        return $this->version > 0
            ? $query->where('version', $this->version)->first() ?? $this->project->latestSpec
            : $this->project->latestSpec;
    }

    /**
     * Warnings of the shown spec version plus failed research sources.
     *
     * @return Collection<int, Warning>
     */
    #[Computed]
    public function warnings(): Collection
    {
        $spec = $this->spec;
        if ($spec === null) {
            return new Collection;
        }

        return $spec->warnings()->with('persona:id,name,public_id')->get()
            ->sortBy([
                static fn (Warning $a, Warning $b): int => $b->severity->rank() <=> $a->severity->rank(),
                static fn (Warning $a, Warning $b): int => $a->id <=> $b->id,
            ])->values();
    }

    #[Computed]
    public function canGeneratePersonas(): bool
    {
        return app(ProjectRunner::class)->canGeneratePersonas($this->project);
    }

    #[Computed]
    public function canBuildSpec(): bool
    {
        return app(ProjectRunner::class)->canBuildSpec($this->project);
    }

    #[Computed]
    public function failedSources(): int
    {
        return $this->sources->where('status', SourceStatus::Failed)->count();
    }

    public function render(): View
    {
        return view('livewire.projects.show')->title($this->project->client_name);
    }

    /**
     * @param  callable(): void  $action
     */
    private function act(callable $action): void
    {
        $this->authorize('run', $this->project);
        $this->error = null;

        try {
            $action();
        } catch (ProjectActionNotAllowed $e) {
            $this->error = $e->getMessage();
        }

        $this->refreshStatus();
    }
}
