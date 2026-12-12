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
    public function primary(Project $project): Platform
    {
        $metaGoals = [CampaignGoal::Recruiting, CampaignGoal::Awareness, CampaignGoal::AppInstalls, CampaignGoal::EventAttendance, CampaignGoal::MembersDonations];

        if (in_array($project->campaign_goal, $metaGoals, true)) {
            return Platform::Meta;
        }

        if (in_array($project->market_relationship, [MarketRelationship::B2B, MarketRelationship::B2G], true)
            || $project->decision_mode !== DecisionMode::Impulse) {
            return Platform::Google;
        }

        return Platform::Meta;
    }
}
