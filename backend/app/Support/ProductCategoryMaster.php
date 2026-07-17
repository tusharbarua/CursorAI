<?php

namespace App\Support;

use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Models\ProductCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Version-controlled product category master data.
 *
 * Stable unique keys are {@see self::definitions()} `code` values (PNL, INV, …).
 * Display names and slugs may be corrected without breaking product FKs.
 */
class ProductCategoryMaster
{
    /**
     * @return list<array{
     *     code: string,
     *     slug: string,
     *     name: string,
     *     solar_category: string,
     *     sort_order: int,
     *     is_system: bool,
     *     aliases: list<string>
     * }>
     */
    public static function definitions(): array
    {
        return [
            [
                'code' => 'PNL',
                'slug' => 'solar-module',
                'name' => 'Solar Module',
                'solar_category' => 'panel',
                'sort_order' => 10,
                'is_system' => true,
                'aliases' => ['Solar Panels', 'Solar Panel', 'Solar Module', 'Solar Modules'],
            ],
            [
                'code' => 'INV',
                'slug' => 'inverter',
                'name' => 'Inverter',
                'solar_category' => 'inverter',
                'sort_order' => 20,
                'is_system' => true,
                'aliases' => ['Inverters', 'Inverter'],
            ],
            [
                'code' => 'BAT',
                'slug' => 'battery-ess',
                'name' => 'Battery / Energy Storage System',
                'solar_category' => 'battery',
                'sort_order' => 30,
                'is_system' => true,
                'aliases' => ['Batteries', 'Battery', 'ESS', 'Energy Storage System', 'Battery / ESS'],
            ],
            [
                'code' => 'STR',
                'slug' => 'mounting-system',
                'name' => 'Mounting System',
                'solar_category' => 'structure',
                'sort_order' => 40,
                'is_system' => true,
                'aliases' => [
                    'Mounting Structures',
                    'Mounting Structure',
                    'Mounting System',
                    'Mounting Systems',
                ],
            ],
            [
                'code' => 'CBL',
                'slug' => 'dc-ac-cable',
                'name' => 'DC/AC Cable',
                'solar_category' => 'cable',
                'sort_order' => 50,
                'is_system' => true,
                'aliases' => ['DC/AC Cables', 'DC/AC Cable', 'Cable', 'Cables'],
            ],
            [
                'code' => 'CON',
                'slug' => 'connectors-jb',
                'name' => 'Connectors & Junction Boxes',
                'solar_category' => 'connector',
                'sort_order' => 60,
                'is_system' => true,
                'aliases' => ['Connectors', 'Junction Boxes', 'Connectors & Junction Boxes'],
            ],
            [
                'code' => 'MTR',
                'slug' => 'net-meter',
                'name' => 'Net Meter',
                'solar_category' => 'meter',
                'sort_order' => 70,
                'is_system' => true,
                'aliases' => ['Net Meters', 'Net Meter', 'Meters'],
            ],
            [
                'code' => 'ACC',
                'slug' => 'accessories-bos',
                'name' => 'Accessories / Balance of System',
                'solar_category' => 'accessory',
                'sort_order' => 80,
                'is_system' => true,
                'aliases' => [
                    'Accessories',
                    'Aceesories', // historical misspelling — keep for remapping
                    'BOS',
                    'Balance of System',
                    'Accessories / Balance of System',
                ],
            ],
            [
                'code' => 'ITC',
                'slug' => 'installation-testing-commissioning',
                'name' => 'Installation, Testing & Commissioning',
                'solar_category' => 'service',
                'sort_order' => 90,
                'is_system' => true,
                'aliases' => [
                    'Installation, Testing & Commissioning',
                    'Installation Testing & Commissioning',
                    'ITC',
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function requiredCodes(): array
    {
        return array_column(self::definitions(), 'code');
    }

    /**
     * Ensure all master categories exist for one organization (idempotent).
     *
     * @return array{created: int, updated: int, restored: int, unchanged: int}
     */
    public static function ensureForOrganization(int $organizationId): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'restored' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($organizationId, &$stats) {
            foreach (self::definitions() as $definition) {
                $result = self::upsertCategory($organizationId, $definition);
                $stats[$result]++;
            }
        });

        return $stats;
    }

    /**
     * Ensure master categories for every organization.
     *
     * @return array{organizations: int, created: int, updated: int, restored: int, unchanged: int}
     */
    public static function ensureForAllOrganizations(): array
    {
        $totals = [
            'organizations' => 0,
            'created' => 0,
            'updated' => 0,
            'restored' => 0,
            'unchanged' => 0,
        ];

        Organization::query()->orderBy('id')->each(function (Organization $organization) use (&$totals) {
            $totals['organizations']++;
            $stats = self::ensureForOrganization((int) $organization->id);
            foreach (['created', 'updated', 'restored', 'unchanged'] as $key) {
                $totals[$key] += $stats[$key];
            }
        });

        return $totals;
    }

    /**
     * @param  array{
     *     code: string,
     *     slug: string,
     *     name: string,
     *     solar_category: string,
     *     sort_order: int,
     *     is_system: bool,
     *     aliases: list<string>
     * }  $definition
     * @return 'created'|'updated'|'restored'|'unchanged'
     */
    protected static function upsertCategory(int $organizationId, array $definition): string
    {
        $category = self::findExisting($organizationId, $definition);

        $attributes = [
            'code' => $definition['code'],
            'slug' => $definition['slug'],
            'name' => $definition['name'],
            'solar_category' => $definition['solar_category'],
            'sort_order' => $definition['sort_order'],
            'is_system' => $definition['is_system'],
            'is_active' => true,
        ];

        if (! $category) {
            ProductCategory::query()->create(array_merge($attributes, [
                'organization_id' => $organizationId,
            ]));

            return 'created';
        }

        $wasTrashed = $category->trashed();
        if ($wasTrashed) {
            $category->restore();
        }

        $dirty = false;
        foreach ($attributes as $key => $value) {
            if ($category->{$key} != $value) {
                $category->{$key} = $value;
                $dirty = true;
            }
        }

        if ($dirty) {
            $category->save();
        }

        if ($wasTrashed) {
            return 'restored';
        }

        return $dirty ? 'updated' : 'unchanged';
    }

    /**
     * @param  array{code: string, slug: string, solar_category: string, aliases: list<string>}  $definition
     */
    protected static function findExisting(int $organizationId, array $definition): ?ProductCategory
    {
        $base = ProductCategory::withTrashed()
            ->where('organization_id', $organizationId);

        $byCode = (clone $base)->where('code', $definition['code'])->first();
        if ($byCode) {
            return $byCode;
        }

        $bySlug = (clone $base)->where('slug', $definition['slug'])->first();
        if ($bySlug) {
            return $bySlug;
        }

        $aliasNames = collect($definition['aliases'])
            ->merge([$definition['name']])
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->unique()
            ->values()
            ->all();

        $byAlias = (clone $base)
            ->where(function ($query) use ($aliasNames) {
                foreach ($aliasNames as $alias) {
                    $query->orWhereRaw('LOWER(name) = ?', [$alias]);
                }
            })
            ->where(function ($query) use ($definition) {
                $query->whereNull('solar_category')
                    ->orWhere('solar_category', $definition['solar_category']);
            })
            ->orderBy('id')
            ->first();

        return $byAlias;
    }

    /**
     * @return Collection<int, array{code: string, slug: string, name: string, solar_category: string}>
     */
    public static function definitionCollection(): Collection
    {
        return collect(self::definitions())->map(fn (array $row) => [
            'code' => $row['code'],
            'slug' => $row['slug'],
            'name' => $row['name'],
            'solar_category' => $row['solar_category'],
        ]);
    }
}
