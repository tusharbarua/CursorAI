<?php

namespace App\Modules\Projects\Requests;

use App\Http\Requests\BaseFormRequest;

class AdvanceProjectStageRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'comments' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
