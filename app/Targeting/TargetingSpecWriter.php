<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Models\Project;
use App\Models\TargetingSpec;
use Illuminate\Support\Facades\DB;

/**
 * Stores a new, immutable spec version with its warnings. Schema validation runs in the model.
 */
final class TargetingSpecWriter
{
    /**
     * @param  array<string, mixed>  $spec
     */
    public function write(Project $project, array $spec, WarningBag $warnings): TargetingSpec
    {
        return DB::transaction(function () use ($project, $spec, $warnings): TargetingSpec {
            // Serialise concurrent builds of the same project.
            Project::query()->whereKey($project->id)->lockForUpdate()->first();
            $version = ((int) TargetingSpec::query()->where('project_id', $project->id)->max('version')) + 1;

            $spec['spec_version'] = $version;
            $spec['warnings'] = $warnings->toSpec();

            $model = new TargetingSpec([
                'version' => $version,
                'schema_version' => (string) $spec['schema_version'],
                'spec' => $spec,
            ]);
            $project->targetingSpecs()->save($model);

            $personaIds = $project->personas()->pluck('id', 'public_id');
            foreach ($warnings->all() as $warning) {
                $model->warnings()->create([
                    'project_id' => $project->id,
                    'persona_id' => $warning['persona_id'] !== null ? ($personaIds[$warning['persona_id']] ?? null) : null,
                    'code' => $warning['code'],
                    'severity' => $warning['severity'],
                    'platform' => $warning['platform'],
                    'message' => $warning['message'],
                    'context' => $warning['context'] !== [] ? $warning['context'] : null,
                ]);
            }

            return $model;
        });
    }
}
