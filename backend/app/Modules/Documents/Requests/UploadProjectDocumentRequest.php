<?php

namespace App\Modules\Documents\Requests;

use App\Modules\Documents\Constants\DocumentCategories;
use Illuminate\Foundation\Http\FormRequest;

class UploadProjectDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1'],
            'files.*' => [
                'required',
                'file',
                'max:51200',
                'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt,dwg,dxf',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain,image/vnd.dwg,application/acad,application/x-acad,application/autocad_dwg,image/x-dwg,drawing/dwg,application/dxf,image/vnd.dxf,image/x-dxf',
            ],
            'category' => ['nullable', 'string', 'in:'.implode(',', DocumentCategories::all())],
            'folder_id' => ['nullable', 'exists:document_folders,id'],
            'project_stage_id' => ['nullable', 'exists:project_stages,id'],
            'drawing_status' => ['nullable', 'in:draft,under_review,approved,superseded,archived'],
            'revision_label' => ['nullable', 'string', 'max:20'],
            'link_type' => ['nullable', 'string', 'max:100'],
            'link_id' => ['nullable', 'integer'],
            'visibility' => ['nullable', 'in:private,team,organization'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
