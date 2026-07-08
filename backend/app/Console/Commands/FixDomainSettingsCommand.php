<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\Setting;
use App\Modules\Sales\Models\QuotationTemplate;
use Illuminate\Console\Command;

class FixDomainSettingsCommand extends Command
{
    protected $signature = 'alektra:fix-domain-settings {--dry-run : Show what would change without saving}';

    protected $description = 'Fix ERP/public domain usage in scoped settings and quotation templates.';

    private const ERP_BASE_URL = 'https://erp.alektraepc.com';

    private const PUBLIC_WEBSITE = 'alektraepc.com';

    private const OLD_DOMAIN_PATTERNS = [
        'http://alektra.com.bd',
        'https://alektra.com.bd',
        'www.alektra.com.bd',
        'alektra.com.bd',
        'erp.alektra.com.bd',
        'alektraerp.com',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $changes = [];

        $changes = array_merge($changes, $this->fixQuotationTemplates($dryRun));
        $changes = array_merge($changes, $this->fixSettingsTable($dryRun));

        if (empty($changes)) {
            $this->info('No domain updates were required.');

            return self::SUCCESS;
        }

        foreach ($changes as $change) {
            $this->line(sprintf(
                '%s.%s[%s] %s => %s',
                $change['table'],
                $change['column'],
                $change['id'],
                $change['from'],
                $change['to']
            ));
        }

        $this->info(($dryRun ? '[dry-run] ' : '').'Updated '.count($changes).' values.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{table:string,column:string,id:int|string,from:string,to:string}>
     */
    private function fixQuotationTemplates(bool $dryRun): array
    {
        $changes = [];

        QuotationTemplate::query()->chunkById(100, function ($templates) use (&$changes, $dryRun) {
            foreach ($templates as $template) {
                $dirty = false;

                $website = (string) ($template->website ?? '');
                $normalizedWebsite = $this->normalizePublicWebsite($website);
                if ($normalizedWebsite !== '' && $normalizedWebsite !== $website) {
                    $changes[] = $this->changeRow('quotation_templates', 'website', $template->id, $website, $normalizedWebsite);
                    $template->website = $normalizedWebsite;
                    $dirty = true;
                }

                $styling = $template->styling ?? [];
                if (is_array($styling)) {
                    $verificationBase = (string) ($styling['verification_url_base'] ?? '');
                    $normalizedVerification = $this->normalizeErpVerificationBase($verificationBase, 'verify/quotation');
                    if ($normalizedVerification !== '' && $normalizedVerification !== $verificationBase) {
                        $changes[] = $this->changeRow(
                            'quotation_templates',
                            'styling->verification_url_base',
                            $template->id,
                            $verificationBase,
                            $normalizedVerification
                        );
                        $styling['verification_url_base'] = $normalizedVerification;
                        $dirty = true;
                    }

                    $signatureWebsite = (string) ($styling['proposal_signature_website'] ?? '');
                    $normalizedSignatureWebsite = $this->normalizePublicWebsite($signatureWebsite);
                    if ($normalizedSignatureWebsite !== '' && $normalizedSignatureWebsite !== $signatureWebsite) {
                        $changes[] = $this->changeRow(
                            'quotation_templates',
                            'styling->proposal_signature_website',
                            $template->id,
                            $signatureWebsite,
                            $normalizedSignatureWebsite
                        );
                        $styling['proposal_signature_website'] = $normalizedSignatureWebsite;
                        $dirty = true;
                    }
                }

                if ($dirty) {
                    $template->styling = $styling;
                    if (! $dryRun) {
                        $template->save();
                    }
                }
            }
        });

        return $changes;
    }

    /**
     * @return array<int, array{table:string,column:string,id:int|string,from:string,to:string}>
     */
    private function fixSettingsTable(bool $dryRun): array
    {
        $changes = [];

        $erpKeys = [
            'app_url',
            'frontend_url',
            'next_public_app_url',
            'erp_base_url',
            'verification_url_base',
            'quotation_verification_url_base',
            'certificate_verification_url_base',
        ];

        $publicKeys = [
            'public_website',
            'company_website',
            'website',
            'proposal_signature_website',
        ];

        Setting::query()
            ->whereIn('key', array_merge($erpKeys, $publicKeys))
            ->chunkById(200, function ($settings) use (&$changes, $dryRun, $erpKeys, $publicKeys) {
                foreach ($settings as $setting) {
                    $current = (string) ($setting->value ?? '');
                    if ($current === '') {
                        continue;
                    }

                    $updated = $current;

                    if (in_array($setting->key, $erpKeys, true)) {
                        $updated = str_contains($setting->key, 'certificate')
                            ? $this->normalizeErpVerificationBase($current, 'certificate/verify')
                            : (str_contains($setting->key, 'quotation')
                                ? $this->normalizeErpVerificationBase($current, 'verify/quotation')
                                : $this->normalizeErpBase($current));
                    } elseif (in_array($setting->key, $publicKeys, true)) {
                        $updated = $this->normalizePublicWebsite($current);
                    }

                    if ($updated === '' || $updated === $current) {
                        continue;
                    }

                    $changes[] = $this->changeRow('settings', 'value', (int) $setting->id, $current, $updated);
                    if (! $dryRun) {
                        $setting->value = $updated;
                        $setting->save();
                    }
                }
            });

        return $changes;
    }

    private function normalizeErpBase(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $this->containsKnownOldDomain($trimmed) || str_contains($trimmed, 'localhost') || str_contains($trimmed, '127.0.0.1')) {
            return self::ERP_BASE_URL;
        }

        return rtrim($trimmed, '/');
    }

    private function normalizeErpVerificationBase(string $value, string $defaultPath): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $this->containsKnownOldDomain($trimmed) || str_contains($trimmed, 'localhost') || str_contains($trimmed, '127.0.0.1')) {
            return self::ERP_BASE_URL.'/'.ltrim($defaultPath, '/');
        }

        if (str_starts_with($trimmed, self::ERP_BASE_URL)) {
            return rtrim($trimmed, '/');
        }

        $parts = parse_url($trimmed);
        $path = isset($parts['path']) ? trim((string) $parts['path']) : '';

        if ($path !== '') {
            return self::ERP_BASE_URL.'/'.ltrim($path, '/');
        }

        return self::ERP_BASE_URL.'/'.ltrim($defaultPath, '/');
    }

    private function normalizePublicWebsite(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $this->containsKnownOldDomain($trimmed) || str_contains($trimmed, 'localhost') || str_contains($trimmed, '127.0.0.1')) {
            return self::PUBLIC_WEBSITE;
        }

        $normalized = preg_replace('#^https?://#i', '', $trimmed) ?? $trimmed;
        $normalized = preg_replace('#^www\.#i', '', $normalized) ?? $normalized;
        $normalized = rtrim($normalized, '/');

        return $normalized;
    }

    private function containsKnownOldDomain(string $value): bool
    {
        $haystack = strtolower($value);
        foreach (self::OLD_DOMAIN_PATTERNS as $pattern) {
            if (str_contains($haystack, strtolower($pattern))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{table:string,column:string,id:int|string,from:string,to:string}
     */
    private function changeRow(string $table, string $column, int|string $id, string $from, string $to): array
    {
        return [
            'table' => $table,
            'column' => $column,
            'id' => $id,
            'from' => $from,
            'to' => $to,
        ];
    }
}
