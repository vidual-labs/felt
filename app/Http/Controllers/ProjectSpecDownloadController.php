<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Download one targeting spec version as a JSON file.
 */
final class ProjectSpecDownloadController
{
    public function __invoke(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        $version = (int) $request->query('version', '0');
        $spec = $version > 0
            ? $project->targetingSpecs()->where('version', $version)->first()
            : $project->latestSpec;
        abort_if($spec === null, 404, 'This project has no targeting spec yet.');

        $filename = sprintf('felt-%s-spec-v%d.json', Str::slug($project->client_name), $spec->version);

        return response($spec->specJson(), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
