<?php

use App\Modules\Sales\Models\QuotationTemplate;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'prepared_by_name' => 'Fahmida Sharmin',
            'prepared_by_email' => 'contact@alektraepc.com',
            'signature_name' => 'ENGR FAHMIDA SHARMIN',
            'signature_title' => 'Assistant Engineer',
            'verification_url_base' => 'https://erp.alektraepc.com/verify/quotation',
            'cover_image_path' => 'quotation-templates/default/proposal-cover.png',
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
