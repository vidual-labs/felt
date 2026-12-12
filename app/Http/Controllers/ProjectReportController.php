<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Project;
use App\Models\TargetingSpec;
use App\Models\Warning;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client report: personas with evidence and the targeting spec, as a web page and as a PDF.
 */
final class ProjectReportController
{
    public function show(Request $request, Project $project): View
    {
        return view('reports.project', $this->data($request, $project) + ['pdf' => false]);
    }

    public function pdf(Request $request, Project $project): Response
    {
        $data = $this->data($request, $project);

        return Pdf::loadView('reports.project', $data + ['pdf' => true])
            ->setPaper('a4')
            ->download(sprintf('felt-%s-v%d.pdf', Str::slug($project->client_name), $data['spec']->version));
    }

    /**
     * @return array{project: Project, spec: TargetingSpec, personas: \Illuminate\Database\Eloquent\Collection<int, Persona>, warnings: Collection<int, Warning>}
     */
    private function data(Request $request, Project $project): array
    {
        Gate::authorize('view', $project);

        $version = (int) $request->query('version', '0');
        $spec = $version > 0
            ? $project->targetingSpecs()->where('version', $version)->first()
            : $project->latestSpec;
        abort_if($spec === null, 404, 'This project has no targeting spec yet.');

        return [
            'project' => $project,
            'spec' => $spec,
            'personas' => $project->personas()->with('personaAttributes.signals')->get(),
            'warnings' => $spec->warnings()->with('persona:id,name')->get()
                ->sortByDesc(static fn ($w): int => $w->severity->rank())->values(),
        ];
    }
}
