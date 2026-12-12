<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Agency overview: every client project with its pipeline status.
 *
 * @property-read Collection<int, Project> $projects
 * @property-read bool $anyBusy
 */
#[Layout('layouts.app')]
#[Title('Clients')]
final class Index extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        $this->authorize('viewAny', Project::class);

        return Project::query()
            ->withCount(['personas', 'signals', 'targetingSpecs'])
            ->with('latestSpec:id,project_id,version,created_at')
            ->when($this->search !== '', function ($query): void {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($this->search)).'%';
                $query->where(fn ($q) => $q->whereRaw('lower(client_name) like ?', [$term])->orWhereRaw("lower(coalesce(website, '')) like ?", [$term]));
            })
            ->latest('updated_at')
            ->get();
    }

    #[Computed]
    public function anyBusy(): bool
    {
        return $this->projects->contains(fn (Project $p): bool => $p->status->isBusy());
    }

    public function render(): View
    {
        return view('livewire.projects.index');
    }
}
