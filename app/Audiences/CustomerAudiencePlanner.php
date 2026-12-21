<?php

declare(strict_types=1);

namespace App\Audiences;

use App\Enums\Platform;
use App\Enums\SpecialAdCategory;
use App\Enums\WarningCode;
use App\Enums\WarningSeverity;
use App\Models\CustomerImport;
use App\Models\Persona;
use App\Models\Project;
use App\Targeting\MetaSpecBuilder;
use App\Targeting\WarningBag;
use Illuminate\Support\Str;

/**
 * Which customer lists a project gets from its imported customer data: all customers (exclusion from
 * acquisition and lookalike seed) and one list per customer segment, seed for the persona that covers it.
 * The spec describes the lists; the hashed audience export fills them from a re-uploaded customer file.
 */
final class CustomerAudiencePlanner
{
    public const ALL = 'all-customers';

    /**
     * @return list<array{id: string, name: string, segment: int|null, persona_id: string|null, customers: int}>
     */
    public function lists(CustomerImport $import): array
    {
        $lists = [[
            'id' => self::ALL,
            'name' => 'All customers',
            'segment' => null,
            'persona_id' => null,
            'customers' => (int) $import->row_count,
        ]];

        if ($import->assignmentModel() === null) {
            return $lists;
        }

        foreach ($import->segmentList() as $segment) {
            $name = (string) ($segment['name'] ?? 'Segment');
            $lists[] = [
                'id' => Str::slug($name),
                'name' => $name,
                'segment' => (int) ($segment['index'] ?? 0),
                'persona_id' => isset($segment['persona_id']) ? (string) $segment['persona_id'] : null,
                'customers' => (int) ($segment['size'] ?? 0),
            ];
        }

        return $lists;
    }

    /**
     * Platforms that get a file. LinkedIn and TikTok only for projects that get targeting on them.
     *
     * @return list<Platform>
     */
    public static function platforms(bool $withLinkedIn, bool $withTikTok = false): array
    {
        return array_values(array_filter([
            Platform::Meta,
            Platform::Google,
            $withLinkedIn ? Platform::LinkedIn : null,
            $withTikTok ? Platform::TikTok : null,
        ]));
    }

    public static function file(Platform $platform, string $listId): string
    {
        return $platform->value.'/'.$listId.'.csv';
    }

    /**
     * The spec's custom_audiences block, or null without ready customer data. Uses are read from the
     * finished persona blocks, so the block and the personas never disagree.
     *
     * @param  list<array<string, mixed>>  $specPersonas
     * @param  list<SpecialAdCategory>  $categories
     * @return array<string, mixed>|null
     */
    public function specBlock(Project $project, array $specPersonas, bool $withLinkedIn, bool $withTikTok, array $categories, WarningBag $warnings): ?array
    {
        $import = $project->readyCustomerImport();
        if ($import === null) {
            return null;
        }

        $excludedBy = [];
        $seedFor = [];
        foreach ($specPersonas as $persona) {
            if (($persona['is_negative'] ?? false) === true || ! is_array($persona['meta'] ?? null)) {
                continue;
            }
            if (((array) ($persona['meta']['exclusions']['custom_audiences'] ?? [])) !== []) {
                $excludedBy[] = (string) $persona['id'];
            }
            foreach ((array) $persona['meta']['lookalikes'] as $lookalike) {
                if (str_starts_with((string) ($lookalike['seed_source'] ?? ''), MetaSpecBuilder::ALL_CUSTOMERS_SEED)) {
                    $seedFor[] = (string) $persona['id'];
                }
            }
        }

        $restricting = array_filter($categories, static fn (SpecialAdCategory $c): bool => $c->restrictsDetailedTargeting()) !== [];
        $minimums = (array) config('felt.customer_list_min_sizes');
        $platforms = self::platforms($withLinkedIn, $withTikTok);
        $personaIds = array_column($specPersonas, 'id');

        $lists = [];
        foreach ($this->lists($import) as $list) {
            $uses = [];
            if ($list['segment'] === null) {
                if ($excludedBy !== []) {
                    $uses[] = ['use' => 'exclusion', 'persona_ids' => array_values(array_unique($excludedBy))];
                }
                if ($seedFor !== []) {
                    $uses[] = ['use' => 'lookalike_seed', 'persona_ids' => array_values(array_unique($seedFor))];
                }
            } elseif ($list['persona_id'] !== null && in_array($list['persona_id'], $personaIds, true)) {
                $uses[] = ['use' => 'persona_seed', 'persona_ids' => [$list['persona_id']]];
            }

            $files = [];
            foreach ($platforms as $platform) {
                $minimum = (int) ($minimums[$platform->value] ?? 100);
                $belowMinimum = $list['customers'] < $minimum;
                if ($belowMinimum && $uses !== []) {
                    $warnings->add(
                        WarningCode::CustomerListTooSmall,
                        WarningSeverity::Warning,
                        sprintf('The customer list "%s" has %s customers; %s needs at least %s matched people, and usually only part of a list matches. Use a broader list.', $list['name'], number_format($list['customers']), $platform->label(), number_format($minimum)),
                        $platform,
                        $list['persona_id'],
                    );
                }
                $files[] = [
                    'platform' => $platform->value,
                    'file' => self::file($platform, $list['id']),
                    'min_size' => $minimum,
                    'below_minimum' => $belowMinimum,
                    'notes' => $this->notes($platform, $restricting),
                ];
            }

            $lists[] = $list + ['uses' => $uses, 'files' => $files];
        }

        if ($import->segmentList() !== [] && $import->assignmentModel() === null) {
            $warnings->add(
                WarningCode::CustomerListSegmentsUnavailable,
                WarningSeverity::Info,
                'The customer data was imported before felt kept what it needs to sort customers into segments. Upload the customer file again to get one hashed list per segment.',
            );
        }

        return [
            'source' => 'imported customer data',
            'classification' => 'client_confidential',
            'identifiers' => ['email', 'first_name', 'last_name', 'postal_code', 'country'],
            'hashing' => 'sha256',
            'lists' => $lists,
        ];
    }

    /**
     * @return list<string>
     */
    private function notes(Platform $platform, bool $restricting): array
    {
        return match ($platform) {
            Platform::Meta => $restricting
                ? ['Special ad category: no lookalike audiences. Use the list to include or exclude customers only.']
                : [],
            Platform::Google => ['Customer Match needs an eligible account (policy compliance and spend history). Country and postal code stay unhashed, as Google requires.'],
            Platform::LinkedIn => ['LinkedIn matches the hashed e-mail addresses only.'],
            Platform::TikTok => ['TikTok matches the hashed e-mail addresses only: upload the file as a customer file with the ID type "Email" (SHA-256).'],
        };
    }

    /**
     * The list a persona built from (or matched to) a customer segment seeds, if any.
     *
     * @return array{id: string, name: string, segment: int|null, persona_id: string|null, customers: int}|null
     */
    public function segmentListFor(CustomerImport $import, Persona $persona): ?array
    {
        foreach ($this->lists($import) as $list) {
            if ($list['segment'] !== null && $list['persona_id'] === $persona->public_id) {
                return $list;
            }
        }

        return null;
    }
}
