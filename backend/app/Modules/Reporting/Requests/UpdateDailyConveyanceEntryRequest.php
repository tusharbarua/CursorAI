<?php

namespace App\Modules\Reporting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Support\DailyConveyanceAuthorization;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDailyConveyanceEntryRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return DailyConveyanceAuthorization::canCreate($this->user());
    }

    public function rules(): array
    {
        return [
            'conveyance_date' => ['required', 'date', 'after_or_equal:2026-01-01'],
            'started_from' => ['required', 'string', 'max:255'],
            'departure_time' => ['required', 'date_format:H:i'],
            'destination' => ['required', 'string', 'max:255'],
            'arrival_time' => ['required', 'date_format:H:i'],
            'transport_means' => ['required', Rule::in(DailyConveyanceEntry::TRANSPORT_MEANS)],
            'other_transport_means' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'day_summary' => ['nullable', 'array'],
            'day_summary.food_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summary.miscellaneous_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summary.miscellaneous_description' => ['nullable', 'string', 'max:500'],
            'day_summary.advance_received' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summary.advance_reference' => ['nullable', 'string', 'max:500'],
            'day_summary.remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (trim((string) $this->input('started_from')) === '') {
                $validator->errors()->add('started_from', 'Started From is required.');
            }
            if (trim((string) $this->input('destination')) === '') {
                $validator->errors()->add('destination', 'Destination is required.');
            }
            if ($this->input('transport_means') === 'other'
                && trim((string) $this->input('other_transport_means')) === '') {
                $validator->errors()->add('other_transport_means', 'Please specify the transport means.');
            }

            $amount = (float) $this->input('amount', -1);
            if (abs($amount) < 0.00001 && trim((string) $this->input('remarks')) === '') {
                $validator->errors()->add(
                    'remarks',
                    'A zero-cost reason is required when conveyance amount is 0.00.'
                );
            }

            $summary = $this->input('day_summary');
            if (is_array($summary)) {
                $misc = (float) ($summary['miscellaneous_cost'] ?? 0);
                $advance = (float) ($summary['advance_received'] ?? 0);
                if ($misc > 0 && trim((string) ($summary['miscellaneous_description'] ?? '')) === '') {
                    $validator->errors()->add(
                        'day_summary.miscellaneous_description',
                        'Miscellaneous description is required when miscellaneous cost is greater than zero.'
                    );
                }
                if ($advance > 0 && trim((string) ($summary['advance_reference'] ?? '')) === '') {
                    $validator->errors()->add(
                        'day_summary.advance_reference',
                        'Advance reference is required when advance received is greater than zero.'
                    );
                }
            }
        });
    }
}
