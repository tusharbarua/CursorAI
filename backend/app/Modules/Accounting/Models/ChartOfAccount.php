<?php

namespace App\Modules\Accounting\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccount extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'parent_id',
        'code',
        'name',
        'root_type',
        'account_type',
        'is_group',
        'is_system',
        'is_active',
        'currency',
        'opening_balance',
        'current_balance',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'opening_balance' => 'decimal:4',
            'current_balance' => 'decimal:4',
            'sort_order' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'account_id');
    }

    public function isDebitNormal(): bool
    {
        return in_array($this->root_type, ['asset', 'expense'], true);
    }

    public function applyBalanceDelta(float $debit, float $credit): void
    {
        $delta = $this->isDebitNormal()
            ? ($debit - $credit)
            : ($credit - $debit);

        $this->increment('current_balance', $delta);
    }
}
