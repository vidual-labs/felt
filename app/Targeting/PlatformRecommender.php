<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Enums\CampaignGoal;
use App\Enums\DecisionMode;
use App\Enums\MarketRelationship;
use App\Enums\Platform;
use App\Models\Project;

final class PlatformRecommender
{
    /**
     * LinkedIn targeting is built for business audiences and for recruiting.
     */
    public function includesLinkedIn(Project $project): bool
    {
        return $this->isBusiness($project) || $project->campaign_goal === CampaignGoal::Recruiting;
    }

    /**
     * @param  bool  $withLinkedIn  false when the spec has no LinkedIn targeting (no LinkedIn access)
     */
    public function primary(Project $project, bool $withLinkedIn = true): Platform
    {
        // Business audiences reached by role (lead generation, awareness, events, hiring) live on LinkedIn.
        $linkedInGoals = [CampaignGoal::Leads, CampaignGoal::Awareness, CampaignGoal::EventAttendance, CampaignGoal::Recruiting];
        if ($withLinkedIn && $this->isBusiness($project) && in_array($project->campaign_goal, $linkedInGoals, true)) {
            return Platform::LinkedIn;
        }

        $metaGoals = [CampaignGoal::Recruiting, CampaignGoal::Awareness, CampaignGoal::AppInstalls, CampaignGoal::EventAttendance, CampaignGoal::MembersDonations];
        if (in_array($project->campaign_goal, $metaGoals, true)) {
            return Platform::Meta;
        }

        if ($this->isBusiness($project) || $project->decision_mode !== DecisionMode::Impulse) {
            return Platform::Google;
        }

        return Platform::Meta;
    }

    private function isBusiness(Project $project): bool
    {
        return in_array($project->market_relationship, [MarketRelationship::B2B, MarketRelationship::B2G], true);
    }
}
