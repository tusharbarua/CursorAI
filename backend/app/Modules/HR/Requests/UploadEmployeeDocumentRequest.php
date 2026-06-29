<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class UploadEmployeeDocumentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'document_type' => ['required', 'string', 'max:50'],
            'title' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'file' => ['required', 'file', 'max:10240'],
        ];
    }
}
