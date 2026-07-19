<?php

namespace App\Modules\Accounting\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaxCode extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    public const TREATMENT_STANDARD = 'standard';

    public const TREATMENT_REDUCED = 'reduced';

    public const TREATMENT_ZERO_RATED = 'zero_rated';

    public const TREATMENT_EXEMPT = 'exempt';

    public const TREATMENT_OUT_OF_SCOPE = 'out_of_scope';

    protected $fillable = [
        'organization_id',
        'code',
        'name',
        'treatment',
        'rate',
        'effective_from',
        'effective_to',
        'applies_to_sales',
        'applies_to_purchases',
        'recoverable_percent',
        'output_vat_account_id',
        'input_vat_account_id',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'recoverable_percent' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'applies_to_sales' => 'boolean',
            'applies_to_purchases' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function outputVatAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'output_vat_account_id');
    }

    public function inputVatAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'input_vat_account_id');
    }

    public function carriesVatAmount(): bool
    {
        return in_array($this->treatment, [self::TREATMENT_STANDARD, self::TREATMENT_REDUCED], true)
            && (float) $this->rate > 0;
    }
}
