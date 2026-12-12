<?php

declare(strict_types=1);

namespace App\Research;

use App\Enums\CampaignGoal;
use App\Enums\MarketRelationship;
use App\Enums\Reach;
use App\Enums\SourceType;
use App\Models\Project;

/**
 * Decides which research sources run for a project, driven by its classification dimensions.
 */
final class ResearchPlanner
{
    /**
     * @return list<array{type: SourceType, target: string|null, reason: string}>
     */
    public function plan(Project $project): array
    {
        $plan = [];

        if ($project->website !== null && $project->website !== '') {
            $plan[] = ['type' => SourceType::WebsiteCrawl, 'target' => $project->website, 'reason' => 'Client website is set.'];
        }

        $plan[] = ['type' => SourceType::WebResearch, 'target' => null, 'reason' => 'Always runs.'];
        $plan[] = ['type' => SourceType::KeywordPlanner, 'target' => null, 'reason' => 'Search demand is relevant for every project.'];

        if ($this->reviewsRelevant($project)) {
            $plan[] = ['type' => SourceType::GoogleReviews, 'target' => $project->client_name, 'reason' => 'Local or consumer business: reviews show motivations and pain points.'];
            foreach ($project->competitorList() as $competitor) {
                $plan[] = ['type' => SourceType::GoogleReviews, 'target' => $competitor->name, 'reason' => 'Competitor reviews.'];
            }
        }

        if ($this->metaRelevant($project)) {
            foreach ($project->competitorList() as $competitor) {
                $plan[] = ['type' => SourceType::MetaAdLibrary, 'target' => $competitor->name, 'reason' => 'Competitor ads show positioning and audiences.'];
            }
        }

        return $plan;
    }

    public function reviewsRelevant(Project $project): bool
    {
        return in_array($project->market_relationship, [MarketRelationship::B2C, MarketRelationship::B2B2C], true)
            || in_array($project->reach, [Reach::Hyperlocal, Reach::Regional], true);
    }

    /**
     * Meta is recommended for consumer, non-profit and recruiting/awareness/app/event goals.
     */
    public function metaRelevant(Project $project): bool
    {
        return in_array($project->market_relationship, [MarketRelationship::B2C, MarketRelationship::B2B2C, MarketRelationship::NonProfit], true)
            || in_array($project->campaign_goal, [
                CampaignGoal::Recruiting, CampaignGoal::Awareness, CampaignGoal::AppInstalls,
                CampaignGoal::EventAttendance, CampaignGoal::MembersDonations,
            ], true);
    }
}
