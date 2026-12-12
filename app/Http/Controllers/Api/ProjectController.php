<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Project;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/projects: lists projects with their latest spec version, so tools can discover ids.
 */
final class ProjectController
{
    public function index(): JsonResponse
    {
        $projects = Project::query()
            ->with('latestSpec:id,project_id,version,created_at')
            ->orderBy('client_name')
            ->get()
            ->map(static fn (Project $p): array => [
                'id' => $p->public_id,
                'client_name' => $p->client_name,
                'status' => $p->status->value,
                'latest_spec_version' => $p->latestSpec?->version,
                'latest_spec_created_at' => $p->latestSpec?->created_at->toIso8601String(),
                'spec_url' => $p->latestSpec !== null ? route('api.projects.spec', $p) : null,
            ]);

        return response()->json(['data' => $projects]);
    }
}
