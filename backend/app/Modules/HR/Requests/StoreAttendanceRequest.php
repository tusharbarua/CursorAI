<?php

namespace App\Modules\HR\Requests;

use App\Http\Requests\BaseFormRequest;

class StoreAttendanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'exists:employees,id'],
            'shift_id' => ['nullable', 'exists:shifts,id'],
            'attendance_date' => ['required', 'date'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', 'in:present,absent,late,half_day,leave,holiday'],
            'work_hours' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
            'device_id' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'string', 'max:45'],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }
}
