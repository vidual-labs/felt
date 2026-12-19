<?php

declare(strict_types=1);

namespace App\Targeting;

use App\Models\TargetingSpec;
use App\Support\SpecFormat;

/**
 * Compares two stored targeting spec versions of one project: what changed at project level
 * (`project_changes`), per persona (on Meta, on Google and in the exclusions a negative persona
 * contributes) and in the warnings. Used by the targeting tab and GET /api/projects/{id}/spec/diff.
 *
 * Persona ids change when personas are regenerated, so personas are matched by id first and then by name.
 * Every change has the same shape, so the web view and the API can render it without knowing the spec:
 *   set:   ['section', 'field', 'label', 'type' => 'set', 'added' => list<item>, 'removed' => list<item>]
 *   value: ['section', 'field', 'label', 'type' => 'value', 'from' => mixed, 'to' => mixed]
 * where an item is ['key' => string, 'label' => string]. Missing keys read as empty, so older or newer
 * schema versions compare without errors.
 *
 * @phpstan-type Item array{key: string, label: string}
 * @phpstan-type Change array<string, mixed>
 */
final class SpecDiffer
{
    /**
     * @return array<string, mixed>
     */
    public function compare(TargetingSpec $from, TargetingSpec $to): array
    {
        return [
            'from' => $this->reference($from),
            'to' => $this->reference($to),
        ] + $this->diff($from->spec, $to->spec);
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return array{summary: array<string, int|bool>, project_changes: list<Change>, personas: list<array<string, mixed>>, warnings: array{added: list<array<string, mixed>>, resolved: list<array<string, mixed>>}}
     */
    public function diff(array $from, array $to): array
    {
        $project = $this->projectChanges($from, $to);

        $before = $this->list($from['personas'] ?? null);
        $after = $this->list($to['personas'] ?? null);
        [$pairs, $removed] = $this->matchPersonas($before, $after);

        $personas = [];
        $idMap = [];
        foreach ($after as $index => $persona) {
            $pair = $pairs[$index] ?? null;
            if ($pair === null) {
                $personas[] = $this->personaEntry('added', null, $persona, null, []);

                continue;
            }
            [$previous, $matchedBy] = $pair;
            $idMap[$this->string($previous['id'] ?? null)] = $this->string($persona['id'] ?? null);
            $changes = $this->personaChanges($previous, $persona);
            $personas[] = $this->personaEntry($changes === [] ? 'unchanged' : 'changed', $previous, $persona, $matchedBy, $changes);
        }
        foreach ($removed as $persona) {
            $personas[] = $this->personaEntry('removed', $persona, null, null, []);
        }

        $warnings = $this->warningChanges($this->list($from['warnings'] ?? null), $this->list($to['warnings'] ?? null), $idMap);

        $count = static fn (string $status): int => count(array_filter($personas, static fn (array $p): bool => $p['status'] === $status));
        $changeCount = count($project) + array_sum(array_map(static fn (array $p): int => count($p['changes']), $personas));
        $summary = [
            'personas_added' => $count('added'),
            'personas_removed' => $count('removed'),
            'personas_changed' => $count('changed'),
            'personas_unchanged' => $count('unchanged'),
            'changes' => $changeCount,
            'warnings_added' => count($warnings['added']),
            'warnings_resolved' => count($warnings['resolved']),
        ];
        $summary['has_changes'] = $changeCount > 0 || $summary['personas_added'] > 0 || $summary['personas_removed'] > 0
            || $warnings['added'] !== [] || $warnings['resolved'] !== [];

        return ['summary' => $summary, 'project_changes' => $project, 'personas' => $personas, 'warnings' => $warnings];
    }

    /**
     * @return array<string, mixed>
     */
    private function reference(TargetingSpec $spec): array
    {
        return [
            'version' => $spec->version,
            'schema_version' => $spec->schema_version,
            'generated_at' => $spec->spec['generated_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return list<Change>
     */
    private function projectChanges(array $from, array $to): array
    {
        $a = $this->map($from['project'] ?? null);
        $b = $this->map($to['project'] ?? null);
        $dimsA = $this->map($a['dimensions'] ?? null);
        $dimsB = $this->map($b['dimensions'] ?? null);

        $changes = [];
        foreach (['market_relationship' => 'Market relationship', 'reach' => 'Reach', 'decision_mode' => 'Decision mode', 'campaign_goal' => 'Campaign goal', 'ticket_size' => 'Ticket size'] as $field => $label) {
            $changes[] = $this->value('project', $field, $label, $dimsA[$field] ?? null, $dimsB[$field] ?? null);
        }
        $changes[] = $this->value('project', 'language', 'Language', $a['language'] ?? null, $b['language'] ?? null);
        $regionItem = fn (array $r): array => $this->item($this->string($r['type'] ?? '').'|'.$this->string($r['label'] ?? ''), $this->string($r['label'] ?? ''));
        $changes[] = $this->set('project', 'regions', 'Regions', $this->items($a['regions'] ?? null, $regionItem), $this->items($b['regions'] ?? null, $regionItem));
        $changes[] = $this->set('project', 'special_ad_categories', 'Special ad categories', $this->scalarItems($from['special_ad_categories'] ?? null), $this->scalarItems($to['special_ad_categories'] ?? null));
        $listItem = fn (array $l): array => $this->item(
            $this->string($l['id'] ?? '').'|'.$this->string($l['customers'] ?? ''),
            sprintf('%s (%s customers)', $this->string($l['name'] ?? ''), number_format((int) ($l['customers'] ?? 0))),
        );
        $changes[] = $this->set('project', 'customer_lists', 'Customer lists', $this->items($this->map($from['custom_audiences'] ?? null)['lists'] ?? null, $listItem), $this->items($this->map($to['custom_audiences'] ?? null)['lists'] ?? null, $listItem));
        $changes[] = $this->value('project', 'uses_fakes', 'Built on fakes', $this->map($from['provenance'] ?? null)['uses_fakes'] ?? null, $this->map($to['provenance'] ?? null)['uses_fakes'] ?? null);

        return $this->clean($changes);
    }

    /**
     * Pairs every persona of the new version with one of the old version: by id, then by name.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return array{0: array<int, array{0: array<string, mixed>, 1: string}>, 1: list<array<string, mixed>>}
     */
    private function matchPersonas(array $before, array $after): array
    {
        $open = $before;
        $pairs = [];
        foreach (['id' => fn (array $p): string => $this->string($p['id'] ?? null), 'name' => fn (array $p): string => mb_strtolower(trim($this->string($p['name'] ?? null)))] as $by => $key) {
            foreach ($after as $index => $persona) {
                if (isset($pairs[$index]) || $key($persona) === '') {
                    continue;
                }
                foreach ($open as $o => $candidate) {
                    if ($key($candidate) === $key($persona) && ($candidate['is_negative'] ?? false) === ($persona['is_negative'] ?? false)) {
                        $pairs[$index] = [$candidate, $by];
                        unset($open[$o]);
                        break;
                    }
                }
            }
        }

        return [$pairs, array_values($open)];
    }

    /**
     * @param  array<string, mixed>|null  $previous
     * @param  array<string, mixed>|null  $current
     * @param  list<Change>  $changes
     * @return array<string, mixed>
     */
    private function personaEntry(string $status, ?array $previous, ?array $current, ?string $matchedBy, array $changes): array
    {
        $shown = $current ?? $previous ?? [];

        return [
            'status' => $status,
            'id' => $current !== null ? $this->string($current['id'] ?? null) : null,
            'previous_id' => $previous !== null ? $this->string($previous['id'] ?? null) : null,
            'name' => $this->string($shown['name'] ?? null),
            'previous_name' => $previous !== null && $current !== null && ($previous['name'] ?? null) !== ($current['name'] ?? null) ? $this->string($previous['name'] ?? null) : null,
            'type' => $shown['type'] ?? null,
            'is_negative' => (bool) ($shown['is_negative'] ?? false),
            'matched_by' => $matchedBy,
            'changes' => $changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change>
     */
    private function personaChanges(array $a, array $b): array
    {
        $changes = [
            $this->value('persona', 'type', 'Persona type', $a['type'] ?? null, $b['type'] ?? null),
            $this->value('persona', 'headline', 'Headline', $a['headline'] ?? null, $b['headline'] ?? null),
            $this->value('persona', 'primary_platform', 'Lead platform', $a['primary_platform'] ?? null, $b['primary_platform'] ?? null),
            $this->value('persona', 'classification', 'Classification', $a['classification'] ?? null, $b['classification'] ?? null),
            $this->value('persona', 'evidence', 'Evidence', $this->map($a['evidence'] ?? null), $this->map($b['evidence'] ?? null)),
        ];

        return $this->clean(array_merge(
            $changes,
            $this->platformChanges('meta', 'Meta', $a['meta'] ?? null, $b['meta'] ?? null, $this->metaChanges(...)),
            $this->platformChanges('google', 'Google', $a['google'] ?? null, $b['google'] ?? null, $this->googleChanges(...)),
            $this->platformChanges('linkedin', 'LinkedIn', $a['linkedin'] ?? null, $b['linkedin'] ?? null, $this->linkedInChanges(...)),
            $this->platformChanges('tiktok', 'TikTok', $a['tiktok'] ?? null, $b['tiktok'] ?? null, $this->tikTokChanges(...)),
            $this->exclusionChanges($this->map($a['exclusion_contributions'] ?? null), $this->map($b['exclusion_contributions'] ?? null)),
        ));
    }

    /**
     * A platform section that appears or disappears is one change; otherwise its fields are compared.
     *
     * @param  callable(array<string, mixed>, array<string, mixed>): list<Change|null>  $fields
     * @return list<Change|null>
     */
    private function platformChanges(string $section, string $label, mixed $a, mixed $b, callable $fields): array
    {
        if (! is_array($a) || ! is_array($b)) {
            return [$this->value($section, 'included', $label.' targeting', is_array($a), is_array($b))];
        }

        /** @var array<string, mixed> $a */
        /** @var array<string, mixed> $b */
        return $fields($a, $b);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change|null>
     */
    private function metaChanges(array $a, array $b): array
    {
        $option = fn (array $o): array => $this->item($this->string($o['id'] ?? null), $this->string($o['name'] ?? null));
        $geoA = $this->map($a['geo_locations'] ?? null);
        $geoB = $this->map($b['geo_locations'] ?? null);
        $exA = $this->map($a['exclusions'] ?? null);
        $exB = $this->map($b['exclusions'] ?? null);
        $location = fn (array $l): array => $this->item(
            $this->string($l['latitude'] ?? '').','.$this->string($l['longitude'] ?? '').','.$this->string($l['radius'] ?? ''),
            $this->string($l['name'] ?? 'Point').' +'.$this->string($l['radius'] ?? '').' km',
        );
        $locale = fn (array $l): array => $this->item($this->string($l['key'] ?? null), $this->string($l['name'] ?? null));
        $lookalike = fn (array $l): array => $this->item($this->string($l['seed_source'] ?? '').'|'.$this->string($l['percentage_tier'] ?? ''), $this->string($l['seed_source'] ?? '').' · '.$this->string($l['percentage_tier'] ?? ''));
        $seed = fn (array $s): array => $this->item($this->string($s['source'] ?? '').'|'.$this->string($s['retention_days'] ?? ''), $this->string($s['source'] ?? '').' · '.$this->string($s['retention_days'] ?? '').' days');

        return [
            $this->set('meta', 'interests', 'Interests', $this->items($a['interests'] ?? null, $option), $this->items($b['interests'] ?? null, $option)),
            $this->set('meta', 'behaviors', 'Behaviours', $this->items($a['behaviors'] ?? null, $option), $this->items($b['behaviors'] ?? null, $option)),
            $this->set('meta', 'excluded_interests', 'Excluded interests', $this->items($exA['interests'] ?? null, $option), $this->items($exB['interests'] ?? null, $option)),
            $this->set('meta', 'excluded_behaviors', 'Excluded behaviours', $this->items($exA['behaviors'] ?? null, $option), $this->items($exB['behaviors'] ?? null, $option)),
            $this->set('meta', 'excluded_custom_audiences', 'Excluded custom audiences', $this->scalarItems($exA['custom_audiences'] ?? null), $this->scalarItems($exB['custom_audiences'] ?? null)),
            $this->value('meta', 'age', 'Age', ['min' => $a['age_min'] ?? null, 'max' => $a['age_max'] ?? null], ['min' => $b['age_min'] ?? null, 'max' => $b['age_max'] ?? null]),
            $this->value('meta', 'genders', 'Gender', $this->sorted($a['genders'] ?? null), $this->sorted($b['genders'] ?? null)),
            $this->set('meta', 'countries', 'Countries', $this->scalarItems($geoA['countries'] ?? null), $this->scalarItems($geoB['countries'] ?? null)),
            $this->set('meta', 'custom_locations', 'Radius locations', $this->items($geoA['custom_locations'] ?? null, $location), $this->items($geoB['custom_locations'] ?? null, $location)),
            $this->value('meta', 'postal_codes', 'Postal codes', count($this->list($geoA['zips'] ?? null)), count($this->list($geoB['zips'] ?? null))),
            $this->set('meta', 'locales', 'Languages', $this->items($a['locales'] ?? null, $locale), $this->items($b['locales'] ?? null, $locale)),
            $this->value('meta', 'placements', 'Placements', $this->map($a['placements'] ?? null)['mode'] ?? null, $this->map($b['placements'] ?? null)['mode'] ?? null),
            $this->value('meta', 'audience_strategy', 'Audience strategy', $this->map($a['audience_strategy'] ?? null)['recommendation'] ?? null, $this->map($b['audience_strategy'] ?? null)['recommendation'] ?? null),
            $this->set('meta', 'custom_audience_seeds', 'Custom audience seeds', $this->items($a['custom_audience_seeds'] ?? null, $seed), $this->items($b['custom_audience_seeds'] ?? null, $seed)),
            $this->set('meta', 'lookalikes', 'Lookalikes', $this->items($a['lookalikes'] ?? null, $lookalike), $this->items($b['lookalikes'] ?? null, $lookalike)),
            $this->value('meta', 'reach_estimate', 'Reach estimate', $this->reach($a['reach_estimate'] ?? null), $this->reach($b['reach_estimate'] ?? null)),
            $this->set('meta', 'restrictions_applied', 'Restrictions applied', $this->scalarItems($a['restrictions_applied'] ?? null), $this->scalarItems($b['restrictions_applied'] ?? null)),
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change|null>
     */
    private function googleChanges(array $a, array $b): array
    {
        $named = fn (array $s): array => $this->item(mb_strtolower($this->string($s['name'] ?? null)), $this->string($s['name'] ?? null));
        $segment = fn (array $s): array => $this->item(mb_strtolower($this->string($s['type'] ?? '').'|'.$this->string($s['name'] ?? null)), $this->string($s['name'] ?? null));
        $language = fn (array $l): array => $this->item($this->string($l['language_constant'] ?? null), $this->string($l['name'] ?? null));
        $demA = $this->map($a['demographics'] ?? null);
        $demB = $this->map($b['demographics'] ?? null);
        $volume = fn (mixed $v): array => ['total_monthly_searches' => $this->map($v)['total_monthly_searches'] ?? null, 'status' => $this->map($v)['status'] ?? null];

        return [
            $this->set('google', 'keywords', 'Keywords', $this->items($a['keywords'] ?? null, $this->keyword(...)), $this->items($b['keywords'] ?? null, $this->keyword(...))),
            $this->set('google', 'negative_keywords', 'Negative keywords', $this->items($a['negative_keywords'] ?? null, $this->keyword(...)), $this->items($b['negative_keywords'] ?? null, $this->keyword(...))),
            $this->set('google', 'custom_segments', 'Custom segments', $this->items($a['custom_segments'] ?? null, $segment), $this->items($b['custom_segments'] ?? null, $segment)),
            $this->set('google', 'in_market_segments', 'In-market segments', $this->items($a['in_market_segments'] ?? null, $named), $this->items($b['in_market_segments'] ?? null, $named)),
            $this->set('google', 'affinity_segments', 'Affinity segments', $this->items($a['affinity_segments'] ?? null, $named), $this->items($b['affinity_segments'] ?? null, $named)),
            $this->set('google', 'age_ranges', 'Age ranges', $this->scalarItems($demA['age_ranges'] ?? null), $this->scalarItems($demB['age_ranges'] ?? null)),
            $this->set('google', 'genders', 'Genders', $this->scalarItems($demA['genders'] ?? null), $this->scalarItems($demB['genders'] ?? null)),
            $this->set('google', 'locations', 'Locations', $this->items($a['locations'] ?? null, $named), $this->items($b['locations'] ?? null, $named)),
            $this->set('google', 'languages', 'Languages', $this->items($a['languages'] ?? null, $language), $this->items($b['languages'] ?? null, $language)),
            $this->value('google', 'volume_summary', 'Search volume', $volume($a['volume_summary'] ?? null), $volume($b['volume_summary'] ?? null)),
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change|null>
     */
    private function linkedInChanges(array $a, array $b): array
    {
        $changes = [];
        foreach ([
            'locations' => 'Locations', 'interface_locales' => 'Profile language', 'job_titles' => 'Job titles', 'skills' => 'Skills',
            'job_functions' => 'Job functions', 'seniorities' => 'Seniorities', 'industries' => 'Industries',
            'company_sizes' => 'Company sizes', 'exclusions' => 'Exclusions',
        ] as $field => $label) {
            $changes[] = $this->set('linkedin', $field, $label, $this->items($a[$field] ?? null, $this->linkedInEntity(...)), $this->items($b[$field] ?? null, $this->linkedInEntity(...)));
        }
        $expansion = fn (mixed $e): mixed => $this->map($e)['enabled'] ?? null;
        $count = fn (mixed $c): array => ['total' => $this->map($c)['total'] ?? null, 'status' => $this->map($c)['status'] ?? null];
        $changes[] = $this->value('linkedin', 'audience_expansion', 'Audience expansion', $expansion($a['audience_expansion'] ?? null), $expansion($b['audience_expansion'] ?? null));
        $changes[] = $this->value('linkedin', 'audience_count', 'Audience count', $count($a['audience_count'] ?? null), $count($b['audience_count'] ?? null));
        $changes[] = $this->set('linkedin', 'restrictions_applied', 'Restrictions applied', $this->scalarItems($a['restrictions_applied'] ?? null), $this->scalarItems($b['restrictions_applied'] ?? null));

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change|null>
     */
    private function tikTokChanges(array $a, array $b): array
    {
        $option = fn (array $o): array => $this->item($this->string($o['id'] ?? null), $this->string($o['name'] ?? null));
        $categories = fn (mixed $block): mixed => $this->map($block)['categories'] ?? null;
        $changes = [];
        foreach (['locations' => 'Locations', 'languages' => 'Languages', 'interests' => 'Interests'] as $field => $label) {
            $changes[] = $this->set('tiktok', $field, $label, $this->items($a[$field] ?? null, $option), $this->items($b[$field] ?? null, $option));
        }
        $changes[] = $this->set('tiktok', 'video_interactions', 'Video interactions', $this->items($categories($a['video_interactions'] ?? null), $option), $this->items($categories($b['video_interactions'] ?? null), $option));
        $changes[] = $this->set('tiktok', 'creator_interactions', 'Creator interactions', $this->items($categories($a['creator_interactions'] ?? null), $option), $this->items($categories($b['creator_interactions'] ?? null), $option));
        $ageGroups = fn (mixed $groups): array => array_map(fn (array $i): array => $this->item($i['key'], SpecFormat::ageRange($i['key'])), $this->scalarItems($groups));
        $changes[] = $this->set('tiktok', 'age_groups', 'Age groups', $ageGroups($a['age_groups'] ?? null), $ageGroups($b['age_groups'] ?? null));
        $changes[] = $this->value('tiktok', 'gender', 'Gender', $a['gender'] ?? null, $b['gender'] ?? null);
        $changes[] = $this->set('tiktok', 'excluded_custom_audiences', 'Excluded customer lists', $this->scalarItems($a['excluded_custom_audiences'] ?? null), $this->scalarItems($b['excluded_custom_audiences'] ?? null));
        $expansion = fn (mixed $e): mixed => $this->map($e)['enabled'] ?? null;
        $changes[] = $this->value('tiktok', 'targeting_expansion', 'Targeting expansion', $expansion($a['targeting_expansion'] ?? null), $expansion($b['targeting_expansion'] ?? null));
        $changes[] = $this->value('tiktok', 'audience_size', 'Audience size', $this->reach($a['audience_size'] ?? null), $this->reach($b['audience_size'] ?? null));
        $changes[] = $this->set('tiktok', 'restrictions_applied', 'Restrictions applied', $this->scalarItems($a['restrictions_applied'] ?? null), $this->scalarItems($b['restrictions_applied'] ?? null));

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $e
     * @return Item
     */
    private function linkedInEntity(array $e): array
    {
        return $this->item($this->string($e['urn'] ?? null), $this->string($e['name'] ?? null));
    }

    /**
     * What a negative persona contributes to the other personas' exclusions.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<Change|null>
     */
    private function exclusionChanges(array $a, array $b): array
    {
        if ($a === [] && $b === []) {
            return [];
        }
        $option = fn (array $o): array => $this->item($this->string($o['id'] ?? null), $this->string($o['name'] ?? null));

        return [
            $this->set('exclusions', 'meta_interests', 'Excluded on Meta: interests', $this->items($a['meta_interests'] ?? null, $option), $this->items($b['meta_interests'] ?? null, $option)),
            $this->set('exclusions', 'meta_behaviors', 'Excluded on Meta: behaviours', $this->items($a['meta_behaviors'] ?? null, $option), $this->items($b['meta_behaviors'] ?? null, $option)),
            $this->set('exclusions', 'google_negative_keywords', 'Negative keywords on Google', $this->items($a['google_negative_keywords'] ?? null, $this->keyword(...)), $this->items($b['google_negative_keywords'] ?? null, $this->keyword(...))),
            $this->set('exclusions', 'linkedin', 'Excluded on LinkedIn', $this->items($a['linkedin'] ?? null, $this->linkedInEntity(...)), $this->items($b['linkedin'] ?? null, $this->linkedInEntity(...))),
        ];
    }

    /**
     * Warnings are matched by code, platform, persona and message; the old persona ids are translated to the
     * new ones first, so a warning that only moved to a regenerated persona counts as unchanged.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @param  array<string, string>  $idMap
     * @return array{added: list<array<string, mixed>>, resolved: list<array<string, mixed>>}
     */
    private function warningChanges(array $before, array $after, array $idMap): array
    {
        $key = fn (array $w, bool $old): string => implode('|', [
            $this->string($w['code'] ?? null),
            $this->string($w['platform'] ?? null),
            $old ? ($idMap[$this->string($w['persona_id'] ?? null)] ?? $this->string($w['persona_id'] ?? null)) : $this->string($w['persona_id'] ?? null),
            $this->string($w['message'] ?? null),
        ]);

        $oldKeys = array_map(static fn (array $w): string => $key($w, true), $before);
        $newKeys = array_map(static fn (array $w): string => $key($w, false), $after);

        return [
            'added' => array_values(array_filter($after, static fn (array $w): bool => ! in_array($key($w, false), $oldKeys, true))),
            'resolved' => array_values(array_filter($before, static fn (array $w): bool => ! in_array($key($w, true), $newKeys, true))),
        ];
    }

    /**
     * @param  array<string, mixed>  $k
     * @return Item
     */
    private function keyword(array $k): array
    {
        $text = $this->string($k['text'] ?? null);
        $match = strtoupper($this->string($k['match_type'] ?? null));

        return $this->item(mb_strtolower($text).'|'.$match, SpecFormat::googleKeyword(['text' => $text, 'match_type' => $match]));
    }

    /**
     * @return array{lower: mixed, upper: mixed, status: mixed}
     */
    private function reach(mixed $estimate): array
    {
        $e = $this->map($estimate);

        return ['lower' => $e['lower'] ?? null, 'upper' => $e['upper'] ?? null, 'status' => $e['status'] ?? null];
    }

    /**
     * @param  list<Item>  $before
     * @param  list<Item>  $after
     * @return Change|null
     */
    private function set(string $section, string $field, string $label, array $before, array $after): ?array
    {
        $oldKeys = array_column($before, 'key');
        $newKeys = array_column($after, 'key');
        $added = array_values(array_filter($after, static fn (array $i): bool => ! in_array($i['key'], $oldKeys, true)));
        $removed = array_values(array_filter($before, static fn (array $i): bool => ! in_array($i['key'], $newKeys, true)));

        if ($added === [] && $removed === []) {
            return null;
        }

        return ['section' => $section, 'field' => $field, 'label' => $label, 'type' => 'set', 'added' => $added, 'removed' => $removed];
    }

    /**
     * @return Change|null
     */
    private function value(string $section, string $field, string $label, mixed $from, mixed $to): ?array
    {
        if ($from === $to) {
            return null;
        }

        return ['section' => $section, 'field' => $field, 'label' => $label, 'type' => 'value', 'from' => $from, 'to' => $to];
    }

    /**
     * @param  list<Change|null>  $changes
     * @return list<Change>
     */
    private function clean(array $changes): array
    {
        return array_values(array_filter($changes, static fn (?array $c): bool => $c !== null));
    }

    /**
     * @param  callable(array<string, mixed>): Item  $toItem
     * @return list<Item>
     */
    private function items(mixed $list, callable $toItem): array
    {
        $items = [];
        foreach ($this->list($list) as $entry) {
            $item = $toItem($entry);
            $items[$item['key']] ??= $item;
        }

        return array_values($items);
    }

    /**
     * @return list<Item>
     */
    private function scalarItems(mixed $list): array
    {
        $items = [];
        foreach (is_array($list) ? $list : [] as $value) {
            if (is_scalar($value)) {
                $items[(string) $value] ??= $this->item((string) $value, (string) $value);
            }
        }

        return array_values($items);
    }

    /**
     * @return list<int|string>
     */
    private function sorted(mixed $list): array
    {
        $values = array_values(array_filter(is_array($list) ? $list : [], static fn (mixed $v): bool => is_int($v) || is_string($v)));
        sort($values);

        return $values;
    }

    /**
     * @return Item
     */
    private function item(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var list<array<string, mixed>> $entries */
        $entries = array_values(array_filter($value, is_array(...)));

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function map(mixed $value): array
    {
        /** @var array<string, mixed> $map */
        $map = is_array($value) ? $value : [];

        return $map;
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
