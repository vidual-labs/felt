<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Audiences\CustomerAudiencePlanner;
use App\Customers\CustomerImporter;
use App\Customers\CustomerImportException;
use App\Enums\SignalKind;
use App\Enums\SourceStatus;
use App\Models\CustomerImport;
use App\Models\Persona;
use App\Models\Project;
use App\Models\Signal;
use App\Models\Source;
use App\Models\TargetingSpec;
use App\Models\Warning;
use App\Personas\PersonaRefiner;
use App\Projects\ProjectActionNotAllowed;
use App\Projects\ProjectRunner;
use App\Targeting\SpecDiffer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * A client project: pipeline controls, research progress, signals, personas, targeting and warnings.
 *
 * @property-read Collection<int, Source> $sources
 * @property-read Collection<int, Persona> $personas
 * @property-read array<string, int> $signalCounts
 * @property-read Collection<int, Signal> $signals
 * @property-read Collection<int, TargetingSpec> $specs
 * @property-read TargetingSpec|null $spec
 * @property-read array<string, mixed>|null $diff
 * @property-read Collection<int, Warning> $warnings
 * @property-read bool $canGeneratePersonas
 * @property-read bool $canBuildSpec
 * @property-read int $failedSources
 * @property-read CustomerImport|null $customerImport
 * @property-read bool $customerModelStep
 */
#[Layout('layouts.app')]
final class Show extends Component
{
    use WithFileUploads;

    public const TABS = ['overview', 'research', 'customers', 'personas', 'targeting', 'warnings'];

    public Project $project;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(as: 'v', except: 0)]
    public int $version = 0;

    /** Spec version the shown version is compared with on the targeting tab (0 = no comparison). */
    #[Url(as: 'cmp', except: 0)]
    public int $compare = 0;

    #[Url(as: 'kind', except: '')]
    public string $signalKind = '';

    public ?string $error = null;

    /** @var TemporaryUploadedFile|null */
    public $customerFile = null;

    /** @var array<int|string, string> column index => customer field */
    public array $customerMapping = [];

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
        $this->compare = 0;
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->project);
        $name = $this->project->client_name;
        $this->project->delete();
        session()->flash('status', "Project “{$name}” deleted.");
        $this->redirectRoute('projects.index', navigate: true);
    }

    /**
     * Runs as soon as a file has been uploaded, so Livewire's unencrypted temporary copy is deleted right
     * away; the importer keeps an encrypted copy until the columns are confirmed.
     */
    public function updatedCustomerFile(): void
    {
        $this->error = null;

        try {
            // Inside the try: a refused upload must still lose its plaintext temporary copy.
            $this->authorize('update', $this->project);
            $this->validate(['customerFile' => ['required', 'file', 'max:10240', 'mimes:csv,txt']], [
                'customerFile.mimes' => 'Upload a CSV file (.csv or .txt).',
                'customerFile.max' => 'The file is larger than 10 MB. Export only the columns you need.',
            ]);
            $this->assertNotBusy();
            $file = $this->customerFile;
            if ($file instanceof TemporaryUploadedFile) {
                $import = app(CustomerImporter::class)->upload($this->project, $file);
                $this->customerMapping = [];
                foreach ($import->columns ?? [] as $column) {
                    $this->customerMapping[$column['index']] = $column['suggested'];
                }
            }
        } catch (CustomerImportException $e) {
            $this->error = $e->getMessage();
        } finally {
            if ($this->customerFile instanceof TemporaryUploadedFile) {
                $this->customerFile->delete();
            }
            $this->customerFile = null;
            unset($this->customerImport, $this->personas);
        }
    }

    public function confirmCustomerColumns(CustomerImporter $importer): void
    {
        $this->authorize('update', $this->project);
        $this->error = null;
        $import = $this->customerImport;
        if ($import === null) {
            return;
        }

        try {
            $this->assertNotBusy();
            $importer->confirm($import, $this->customerMapping);
        } catch (CustomerImportException $e) {
            $this->error = $e->getMessage();
        }
        unset($this->customerImport);
    }

    public function removeCustomerData(CustomerImporter $importer): void
    {
        $this->authorize('update', $this->project);
        $this->error = null;

        try {
            $this->assertNotBusy();
            $importer->remove($this->project);
            $this->customerMapping = [];
        } catch (CustomerImportException $e) {
            $this->error = $e->getMessage();
        }
        unset($this->customerImport, $this->personas);
    }

    #[Computed]
    public function customerImport(): ?CustomerImport
    {
        return $this->project->customerImport()->first();
    }

    /**
     * The hashed customer lists the export would build.
     *
     * @return list<array{id: string, name: string, segment: int|null, persona_id: string|null, customers: int}>
     */
    #[Computed]
    public function customerLists(): array
    {
        $import = $this->customerImport;

        return $import !== null && $import->isReady() ? app(CustomerAudiencePlanner::class)->lists($import) : [];
    }

    /** Whether customer data can go through the local model step (otherwise: statistics only). */
    #[Computed]
    public function customerModelStep(): bool
    {
        return ! app(PersonaRefiner::class)->localModelMissing();
    }

    /** @throws CustomerImportException */
    private function assertNotBusy(): void
    {
        if ($this->project->refresh()->status->isBusy()) {
            throw new CustomerImportException('Wait until the current step has finished, then change the customer data.');
        }
    }

    /** Called by wire:poll while a step is running. */
    public function refreshStatus(): void
    {
        $this->project->refresh();
        unset($this->sources, $this->personas, $this->specs, $this->spec, $this->diff, $this->warnings, $this->signals, $this->signalCounts, $this->customerImport, $this->customerLists);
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
     * Changes from the compared version to the shown one, or null when nothing (valid) is selected.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function diff(): ?array
    {
        $spec = $this->spec;
        if ($spec === null || $this->compare < 1 || $this->compare === $spec->version) {
            return null;
        }
        $baseline = $this->project->targetingSpecs()->where('version', $this->compare)->first();

        return $baseline !== null ? app(SpecDiffer::class)->compare($baseline, $spec) : null;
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
