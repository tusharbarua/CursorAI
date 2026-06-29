<?php

namespace App\Support;

use App\Modules\Core\Models\User;
use App\Modules\Procurement\Models\GoodsReceivedNote;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\InstallationCertificate;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\DebitNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quotation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DocumentSequenceService
{
    public const TYPE_QUOTATION = 'quotation';

    public const TYPE_PROFORMA_INVOICE = 'proforma_invoice';

    public const TYPE_PURCHASE_ORDER = 'purchase_order';

    public const TYPE_GRN = 'grn';

    public const TYPE_INVOICE = 'invoice';

    public const TYPE_CREDIT_NOTE = 'credit_note';

    public const TYPE_DEBIT_NOTE = 'debit_note';

    public const TYPE_PROJECT = 'project';

    public const TYPE_INSTALLATION_CERTIFICATE = 'installation_certificate';

    public const TYPE_PROJECT_EXPENSE = 'project_expense';

    /** @var array<string, array{prefix: string, pad: int, legacy_prefixes: list<string>}> */
    protected array $definitions = [
        self::TYPE_QUOTATION => ['prefix' => 'ALR-SP', 'pad' => 4, 'legacy_prefixes' => ['ALR-SP']],
        self::TYPE_PROFORMA_INVOICE => ['prefix' => 'ALR-PI', 'pad' => 4, 'legacy_prefixes' => ['ALR-PI', 'PI']],
        self::TYPE_PURCHASE_ORDER => ['prefix' => 'ALR-PO', 'pad' => 4, 'legacy_prefixes' => ['ALR-PO', 'PO']],
        self::TYPE_GRN => ['prefix' => 'ALR-GRN', 'pad' => 4, 'legacy_prefixes' => ['ALR-GRN', 'GRN']],
        self::TYPE_INVOICE => ['prefix' => 'ALR-INV', 'pad' => 4, 'legacy_prefixes' => ['ALR-INV', 'INV']],
        self::TYPE_CREDIT_NOTE => ['prefix' => 'ALR-CN', 'pad' => 4, 'legacy_prefixes' => ['ALR-CN', 'CN']],
        self::TYPE_DEBIT_NOTE => ['prefix' => 'ALR-DN', 'pad' => 4, 'legacy_prefixes' => ['ALR-DN', 'DN']],
        self::TYPE_PROJECT => ['prefix' => 'ALR-PRJ', 'pad' => 4, 'legacy_prefixes' => ['ALR-PRJ', 'PRJ']],
        self::TYPE_INSTALLATION_CERTIFICATE => ['prefix' => 'ALR-SC', 'pad' => 4, 'legacy_prefixes' => ['ALR-SC', 'SC']],
        self::TYPE_PROJECT_EXPENSE => ['prefix' => 'ALR-EXP', 'pad' => 4, 'legacy_prefixes' => ['ALR-EXP', 'EXP']],
    ];

    public function next(
        int $organizationId,
        string $documentType,
        ?int $year = null,
        ?User $generatedBy = null,
        array $metadata = []
    ): string {
        if (! isset($this->definitions[$documentType])) {
            throw new InvalidArgumentException("Unknown document type [{$documentType}].");
        }

        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(function () use ($organizationId, $documentType, $year, $generatedBy, $metadata) {
            $row = DB::table('document_sequences')
                ->where('organization_id', $organizationId)
                ->where('document_type', $documentType)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                DB::table('document_sequences')->insert([
                    'organization_id' => $organizationId,
                    'document_type' => $documentType,
                    'year' => $year,
                    'current_sequence' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = DB::table('document_sequences')
                    ->where('organization_id', $organizationId)
                    ->where('document_type', $documentType)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();
            }

            $existingMax = $this->detectExistingMaxSequence($organizationId, $documentType, $year);
            $next = max((int) $row->current_sequence, $existingMax) + 1;

            DB::table('document_sequences')
                ->where('id', $row->id)
                ->update([
                    'current_sequence' => $next,
                    'updated_at' => now(),
                ]);

            $reference = $this->formatReference($documentType, $year, $next);

            DB::table('document_number_audits')->insert([
                'organization_id' => $organizationId,
                'document_type' => $documentType,
                'reference_number' => $reference,
                'generated_by' => $generatedBy?->id,
                'generated_at' => now(),
                'metadata' => $metadata === [] ? null : json_encode($metadata),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $reference;
        });
    }

    public function formatReference(string $documentType, int $year, int $sequence): string
    {
        $definition = $this->definitions[$documentType];

        return sprintf(
            '%s-%d-%s',
            $definition['prefix'],
            $year,
            str_pad((string) $sequence, $definition['pad'], '0', STR_PAD_LEFT)
        );
    }

    protected function detectExistingMaxSequence(int $organizationId, string $documentType, int $year): int
    {
        $definition = $this->definitions[$documentType];
        $max = 0;

        foreach ($this->referenceSources($documentType) as $source) {
            foreach ($definition['legacy_prefixes'] as $legacyPrefix) {
                $pattern = "{$legacyPrefix}-{$year}-%";
                $numbers = $source['model']::withTrashed()
                    ->where('organization_id', $organizationId)
                    ->where($source['column'], 'like', $pattern)
                    ->pluck($source['column']);

                foreach ($numbers as $number) {
                    if (preg_match('/-(\d+)$/', (string) $number, $matches)) {
                        $max = max($max, (int) $matches[1]);
                    }
                }
            }
        }

        return $max;
    }

    /**
     * @return list<array{model: class-string, column: string}>
     */
    protected function referenceSources(string $documentType): array
    {
        return match ($documentType) {
            self::TYPE_QUOTATION => [['model' => Quotation::class, 'column' => 'quotation_number']],
            self::TYPE_PROFORMA_INVOICE => [],
            self::TYPE_PURCHASE_ORDER => [['model' => PurchaseOrder::class, 'column' => 'po_number']],
            self::TYPE_GRN => [['model' => GoodsReceivedNote::class, 'column' => 'grn_number']],
            self::TYPE_INVOICE => [['model' => Invoice::class, 'column' => 'invoice_number']],
            self::TYPE_CREDIT_NOTE => [['model' => CreditNote::class, 'column' => 'credit_note_number']],
            self::TYPE_DEBIT_NOTE => [['model' => DebitNote::class, 'column' => 'debit_note_number']],
            self::TYPE_PROJECT => [['model' => Project::class, 'column' => 'project_code']],
            self::TYPE_INSTALLATION_CERTIFICATE => [['model' => InstallationCertificate::class, 'column' => 'certificate_number']],
            default => [],
        };
    }
}
