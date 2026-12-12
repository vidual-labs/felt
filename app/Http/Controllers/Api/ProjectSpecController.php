<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/projects/{id}/spec[?version=N]: the stored targeting spec JSON, unchanged.
 */
final class ProjectSpecController
{
    public function show(Request $request, Project $project): JsonResponse
    {
        $version = $request->query('version');
        if ($version !== null && (! is_string($version) || ! ctype_digit($version) || (int) $version < 1)) {
            return response()->json(['message' => 'version must be a positive integer.'], 422);
        }

        $spec = $version !== null
            ? $project->targetingSpecs()->where('version', (int) $version)->first()
            : $project->latestSpec;

        if ($spec === null) {
            return response()->json(['message' => $version !== null ? 'Spec version not found.' : 'This project has no targeting spec yet.'], 404);
        }

        return response()->json($spec->spec, 200, [
            'X-Felt-Spec-Version' => (string) $spec->version,
            'X-Felt-Schema-Version' => $spec->schema_version,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
