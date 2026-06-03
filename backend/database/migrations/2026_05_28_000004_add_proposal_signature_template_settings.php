<?php

use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\QuotationProposalSignature;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'proposal_signature_company_name' => QuotationProposalSignature::DEFAULT_COMPANY_NAME,
            'proposal_signature_designation' => QuotationProposalSignature::DEFAULT_DESIGNATION,
            'proposal_signature_department' => QuotationProposalSignature::DEFAULT_DEPARTMENT,
        ];

        QuotationTemplate::query()->each(function (QuotationTemplate $template) use ($defaults) {
            $styling = $template->styling ?? [];

            foreach ($defaults as $key => $value) {
                if (empty($styling[$key])) {
                    $styling[$key] = $value;
                }
            }

            $template->update(['styling' => $styling]);
        });
    }

    public function down(): void
    {
        // Non-destructive backfill — no rollback.
    }
};
