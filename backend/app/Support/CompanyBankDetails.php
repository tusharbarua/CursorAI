<?php

namespace App\Support;

use App\Modules\Core\Services\SettingService;

class CompanyBankDetails
{
    /** @var array<string, string> */
    public const FIELD_LABELS = [
        'bank_name' => 'Bank Name',
        'branch' => 'Branch Name',
        'account_name' => 'Account Name',
        'account_number' => 'Account Number',
        'routing_number' => 'Routing Number',
        'swift_code' => 'SWIFT Code',
    ];

    /** @var list<string> */
    public const ALLOWED_KEYS = [
        'bank_name',
        'branch',
        'account_name',
        'account_number',
        'routing_number',
        'swift_code',
    ];

    /** @var list<string> */
    public const EXCLUDED_KEYS = [
        'mobile_banking',
        'bkash',
        'nagad',
        'rocket',
        'mobile_wallet',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function sanitize(array $input): array
    {
        $sanitized = [];

        foreach (self::ALLOWED_KEYS as $key) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = trim((string) $input[$key]);
            if ($value !== '') {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * @return array<string, string>
     */
    public static function forOrganization(int $organizationId): array
    {
        $settings = app(SettingService::class)->getGroup($organizationId, 'banking');
        $details = [];

        foreach (self::ALLOWED_KEYS as $key) {
            $value = trim((string) ($settings->get($key) ?? ''));
            if ($value !== '') {
                $details[$key] = $value;
            }
        }

        return $details;
    }

    /**
     * Company banking settings override template defaults for PDF output.
     *
     * @param  array<string, mixed>|null  $templateDetails
     * @return array<string, string>
     */
    public static function resolveForPdf(int $organizationId, ?array $templateDetails = null): array
    {
        $templateFiltered = [];

        if (is_array($templateDetails)) {
            foreach ($templateDetails as $key => $value) {
                if (in_array($key, self::EXCLUDED_KEYS, true)) {
                    continue;
                }
                if (! in_array($key, self::ALLOWED_KEYS, true)) {
                    continue;
                }
                $text = trim((string) $value);
                if ($text !== '') {
                    $templateFiltered[$key] = $text;
                }
            }
        }

        $companyDetails = self::forOrganization($organizationId);

        return array_filter(
            array_merge($templateFiltered, $companyDetails),
            fn ($value) => filled($value)
        );
    }

    public static function label(string $key): string
    {
        return self::FIELD_LABELS[$key] ?? ucwords(str_replace('_', ' ', $key));
    }
}
