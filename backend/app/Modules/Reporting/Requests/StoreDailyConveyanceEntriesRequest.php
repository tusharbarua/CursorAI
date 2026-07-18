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
            'entries.*.amount' => ['required', 'numeric', 'gt:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'entries.*.remarks' => ['nullable', 'string', 'max:2000'],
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
            }
        });
    }
}
