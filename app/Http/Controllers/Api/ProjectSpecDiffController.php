<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Project;
use App\Targeting\SpecDiffer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/projects/{id}/spec/diff[?from=N&to=M]: what changed between two spec versions.
 * Defaults: `to` is the latest version, `from` the version before `to`.
 */
final class ProjectSpecDiffController
{
    public function show(Request $request, Project $project, SpecDiffer $differ): JsonResponse
    {
        $params = [];
        foreach (['from', 'to'] as $name) {
            $value = $request->query($name);
            if ($value !== null && (! is_string($value) || ! ctype_digit($value) || (int) $value < 1)) {
                return response()->json(['message' => "{$name} must be a positive integer."], 422);
            }
            $params[$name] = $value !== null ? (int) $value : null;
        }

        $to = $params['to'] !== null
            ? $project->targetingSpecs()->where('version', $params['to'])->first()
            : $project->latestSpec;
        if ($to === null) {
            return response()->json(['message' => $params['to'] !== null ? 'Spec version not found.' : 'This project has no targeting spec yet.'], 404);
        }

        $from = $params['from'] !== null
            ? $project->targetingSpecs()->where('version', $params['from'])->first()
            : $project->targetingSpecs()->where('version', '<', $to->version)->first();
        if ($from === null) {
            return response()->json(['message' => $params['from'] !== null ? 'Spec version not found.' : "There is no version before v{$to->version} to compare with."], 404);
        }

        return response()->json(
            ['project' => ['id' => $project->public_id, 'client_name' => $project->client_name]] + $differ->compare($from, $to),
            200,
            [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
