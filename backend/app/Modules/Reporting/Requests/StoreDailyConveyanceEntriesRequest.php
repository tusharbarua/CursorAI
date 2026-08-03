<?php

namespace App\Modules\Reporting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\Reporting\Models\DailyConveyanceEntry;
use App\Support\DailyConveyanceAuthorization;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDailyConveyanceEntriesRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return DailyConveyanceAuthorization::canCreate($this->user());
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'entries' => ['required', 'array', 'min:1', 'max:50'],
            'entries.*.conveyance_date' => ['required', 'date', 'after_or_equal:2026-01-01'],
            'entries.*.started_from' => ['required', 'string', 'max:255'],
            'entries.*.departure_time' => ['required', 'date_format:H:i'],
            'entries.*.destination' => ['required', 'string', 'max:255'],
            'entries.*.arrival_time' => ['required', 'date_format:H:i'],
            'entries.*.transport_means' => ['required', Rule::in(DailyConveyanceEntry::TRANSPORT_MEANS)],
            'entries.*.other_transport_means' => ['nullable', 'string', 'max:255'],
            'entries.*.amount' => ['required', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'entries.*.remarks' => ['nullable', 'string', 'max:2000'],
            'day_summaries' => ['nullable', 'array', 'max:50'],
            'day_summaries.*.conveyance_date' => ['required', 'date', 'after_or_equal:2026-01-01'],
            'day_summaries.*.food_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summaries.*.miscellaneous_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summaries.*.miscellaneous_description' => ['nullable', 'string', 'max:500'],
            'day_summaries.*.advance_received' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'day_summaries.*.advance_reference' => ['nullable', 'string', 'max:500'],
            'day_summaries.*.remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->input('entries', []) as $index => $entry) {
                $from = trim((string) ($entry['started_from'] ?? ''));
                $to = trim((string) ($entry['destination'] ?? ''));
                if ($from === '') {
                    $validator->errors()->add("entries.$index.started_from", 'Started From is required.');
                }
                if ($to === '') {
                    $validator->errors()->add("entries.$index.destination", 'Destination is required.');
                }
                if (($entry['transport_means'] ?? '') === 'other'
                    && trim((string) ($entry['other_transport_means'] ?? '')) === '') {
                    $validator->errors()->add(
                        "entries.$index.other_transport_means",
                        'Please specify the transport means.'
                    );
                }

                $amount = (float) ($entry['amount'] ?? -1);
                if (abs($amount) < 0.00001 && trim((string) ($entry['remarks'] ?? '')) === '') {
                    $validator->errors()->add(
                        "entries.$index.remarks",
                        'A zero-cost reason is required when conveyance amount is 0.00.'
                    );
                }
            }

            foreach ($this->input('day_summaries', []) as $index => $summary) {
                $misc = (float) ($summary['miscellaneous_cost'] ?? 0);
                $advance = (float) ($summary['advance_received'] ?? 0);
                if ($misc > 0 && trim((string) ($summary['miscellaneous_description'] ?? '')) === '') {
                    $validator->errors()->add(
                        "day_summaries.$index.miscellaneous_description",
                        'Miscellaneous description is required when miscellaneous cost is greater than zero.'
                    );
                }
                if ($advance > 0 && trim((string) ($summary['advance_reference'] ?? '')) === '') {
                    $validator->errors()->add(
                        "day_summaries.$index.advance_reference",
                        'Advance reference is required when advance received is greater than zero.'
                    );
                }
            }
        });
    }
}
