<?php

namespace App\Modules\Reporting\Models;

use App\Modules\Core\Models\User;
use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DailyConveyanceEntry extends Model
{
    use BelongsToOrganization;
    use SoftDeletes;

    public const TRANSPORT_MEANS = ['cng', 'uber', 'bus', 'train', 'other'];

    protected $fillable = [
        'organization_id',
        'monthly_report_id',
        'user_id',
        'conveyance_date',
        'started_from',
        'departure_time',
        'destination',
        'arrival_time',
        'transport_means',
        'other_transport_means',
        'amount',
        'remarks',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'conveyance_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function monthlyReport(): BelongsTo
    {
        return $this->belongsTo(DailyConveyanceMonthlyReport::class, 'monthly_report_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transportMeansLabel(): string
    {
        if ($this->transport_means === 'other') {
            return trim((string) $this->other_transport_means) !== ''
                ? (string) $this->other_transport_means
                : 'Other';
        }

        return match ($this->transport_means) {
            'cng' => 'CNG',
            'uber' => 'Uber',
            'bus' => 'Bus',
            'train' => 'Train',
            default => ucfirst((string) $this->transport_means),
        };
    }
}
