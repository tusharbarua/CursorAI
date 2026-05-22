<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Setting;
use Illuminate\Support\Collection;

class SettingService
{
    public function getGroup(int $organizationId, string $group): Collection
    {
        return Setting::query()
            ->where('organization_id', $organizationId)
            ->where('group', $group)
            ->get()
            ->mapWithKeys(fn (Setting $s) => [$s->key => $this->castValue($s)]);
    }

    public function getAll(int $organizationId): array
    {
        $settings = Setting::query()
            ->where('organization_id', $organizationId)
            ->get()
            ->groupBy('group')
            ->map(fn ($items) => $items->mapWithKeys(
                fn (Setting $s) => [$s->key => $this->castValue($s)]
            ));

        $org = Organization::findOrFail($organizationId);

        return [
            'organization' => $org,
            'settings' => $settings,
        ];
    }

    public function upsert(int $organizationId, string $group, array $pairs): void
    {
        foreach ($pairs as $key => $value) {
            Setting::updateOrCreate(
                [
                    'organization_id' => $organizationId,
                    'group' => $group,
                    'key' => $key,
                ],
                [
                    'value' => is_array($value) ? json_encode($value) : (string) $value,
                    'type' => is_numeric($value) ? 'number' : (is_bool($value) ? 'boolean' : 'string'),
                ]
            );
        }
    }

    public function updateOrganization(int $organizationId, array $data): Organization
    {
        $org = Organization::findOrFail($organizationId);
        $org->update(collect($data)->only([
            'name', 'legal_name', 'tin_number', 'bin_number', 'trade_license',
            'email', 'phone', 'address', 'city', 'district', 'currency',
            'default_vat_rate', 'timezone', 'locale',
        ])->filter()->all());

        return $org->fresh();
    }

    protected function castValue(Setting $setting): mixed
    {
        return match ($setting->type) {
            'number' => (float) $setting->value,
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($setting->value, true),
            default => $setting->value,
        };
    }
}
