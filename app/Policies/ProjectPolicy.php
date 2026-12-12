<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * felt is a single-agency installation: every operator may work on every client project.
 * The policy exists so that this rule lives in one place and can be tightened later.
 */
final class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Project $project): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Project $project): bool
    {
        return ! $project->status->isBusy();
    }

    public function run(User $user, Project $project): bool
    {
        return ! $project->status->isBusy();
    }

    public function delete(User $user, Project $project): bool
    {
        return ! $project->status->isBusy();
    }
}
