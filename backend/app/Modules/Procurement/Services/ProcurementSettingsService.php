<?php

namespace App\Modules\Procurement\Services;

use App\Modules\Core\Services\SettingService;
use App\Support\ProcurementPoTerms;

class ProcurementSettingsService
{
    public function __construct(
        protected SettingService $settings
    ) {}

    public function getPoGeneralTerms(int $organizationId): string
    {
        $value = $this->settings->getGroup($organizationId, 'procurement')->get('po_general_terms');

        return trim((string) ($value ?? '')) ?: ProcurementPoTerms::DEFAULT_GENERAL_TERMS;
    }

    public function updatePoGeneralTerms(int $organizationId, string $terms): void
    {
        $this->settings->upsert($organizationId, 'procurement', [
            'po_general_terms' => $terms,
        ]);
    }

    public function getSettings(int $organizationId): array
    {
        return [
            'po_general_terms' => $this->getPoGeneralTerms($organizationId),
        ];
    }
}
