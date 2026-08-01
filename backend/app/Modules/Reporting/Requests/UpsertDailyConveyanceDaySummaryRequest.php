<?php

namespace App\Modules\Reporting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Support\DailyConveyanceAuthorization;
use Illuminate\Validation\Validator;

class UpsertDailyConveyanceDaySummaryRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return DailyConveyanceAuthorization::canCreate($this->user());
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'conveyance_date' => ['required', 'date', 'after_or_equal:2026-01-01'],
            'food_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'miscellaneous_cost' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'miscellaneous_description' => ['nullable', 'string', 'max:500'],
            'advance_received' => ['nullable', 'numeric', 'gte:0', 'lte:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'advance_reference' => ['nullable', 'string', 'max:500'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $misc = (float) $this->input('miscellaneous_cost', 0);
            $advance = (float) $this->input('advance_received', 0);
            if ($misc > 0 && trim((string) $this->input('miscellaneous_description')) === '') {
                $validator->errors()->add(
                    'miscellaneous_description',
                    'Miscellaneous description is required when miscellaneous cost is greater than zero.'
                );
            }
            if ($advance > 0 && trim((string) $this->input('advance_reference')) === '') {
                $validator->errors()->add(
                    'advance_reference',
                    'Advance reference is required when advance received is greater than zero.'
                );
            }
        });
    }
}
