<?php

use App\Modules\Sales\Models\QuotationTemplate;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        QuotationTemplate::query()->each(function (QuotationTemplate $template) {
            $styling = $template->styling ?? [];
            $changed = false;

            foreach (['cover_image_path', 'signature_image_path'] as $key) {
                $path = $styling[$key] ?? null;
                if (! is_string($path)) {
                    continue;
                }

                if (str_ends_with(strtolower($path), '.webp')) {
                    if ($key === 'cover_image_path') {
                        $styling[$key] = 'quotation-templates/default/proposal-cover.png';
                    } else {
                        unset($styling[$key]);
                    }
                    $changed = true;
                }
            }

            if ($changed) {
                $template->update(['styling' => $styling]);
            }
        });
    }

    public function down(): void
    {
        // Non-destructive cleanup.
    }
};
