<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Services\NotificationService;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeLifecycleEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EmployeeService
{
    public function __construct(
        protected NotificationService $notifications,
        protected HrEmployeeFileService $files
    ) {}

    public function generateCode(int $organizationId): string
    {
        // Prefer max numeric suffix so soft-deleted gaps do not collide under concurrency.
        $codes = Employee::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('employee_code', 'like', 'EMP-%')
            ->pluck('employee_code');

        $max = 0;
        foreach ($codes as $code) {
            if (preg_match('/^EMP-(\d+)$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return 'EMP-'.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function syncSalaryTotalsPublic(array &$data): void
    {
        $this->syncSalaryTotals($data);
    }

    public function create(int $organizationId, array $data, ?int $createdBy = null, ?UploadedFile $photo = null): Employee
    {
        return DB::transaction(function () use ($organizationId, $data, $createdBy, $photo) {
            if (empty($data['employee_code'])) {
                $data['employee_code'] = $this->generateCode($organizationId);
            }

            $data['organization_id'] = $organizationId;
            // Never silently force onboard; only act when the client sent true.
            $shouldOnboard = ($data['onboard'] ?? false) === true;
            unset($data['onboard']);

            if (! array_key_exists('is_active', $data)) {
                $data['is_active'] = true;
            }

            $this->syncSalaryTotals($data);

            $employee = Employee::create($data);

            if ($photo) {
                $employee->update($this->files->storePhoto($employee, $photo));
            }

            if ($shouldOnboard) {
                $this->recordLifecycleEvent($employee, 'onboarded', $employee->join_date?->format('Y-m-d') ?? now()->toDateString(), 'Employee onboarded', $createdBy);
                $this->notifications->notifyEmployeeOnboarded($organizationId, [
                    'employee_id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'name' => $employee->full_name,
                ], $createdBy);
            }

            return $employee->fresh(['department', 'designationRelation', 'reportingManager', 'user']);
        });
    }

    public function update(Employee $employee, array $data, ?UploadedFile $photo = null): Employee
    {
        return DB::transaction(function () use ($employee, $data, $photo) {
            $this->syncSalaryTotals($data);
            $employee->update($data);

            if ($photo) {
                $previousPath = $employee->photo_path;
                $meta = $this->files->storePhoto($employee, $photo);
                $employee->update($meta);

                // Only remove the previous photo after the new file + DB update succeed.
                if (is_string($previousPath) && $previousPath !== '' && $previousPath !== ($meta['photo_path'] ?? null)) {
                    $this->files->deletePhotoIfExists($previousPath);
                }
            }

            return $employee->fresh(['department', 'designationRelation', 'reportingManager', 'user']);
        });
    }

    public function delete(Employee $employee, ?int $deletedBy = null): void
    {
        $employee->deleted_by = $deletedBy;
        $employee->save();
        $employee->delete();
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = Employee::query()
            ->where('organization_id', $organizationId)
            ->with(['department', 'designationRelation', 'reportingManager']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'ilike', "%{$search}%")
                    ->orWhere('last_name', 'ilike', "%{$search}%")
                    ->orWhere('employee_code', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")
                    ->orWhere('phone', 'ilike', "%{$search}%");
            });
        }

        if (isset($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($status = $filters['employment_status'] ?? null) {
            $query->where('employment_status', $status);
        }

        $sort = $filters['sort'] ?? '-created_at';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy($column, $direction);

        return $query->paginate($perPage);
    }

    public function recordLifecycleEvent(
        Employee $employee,
        string $eventType,
        string $eventDate,
        ?string $description = null,
        ?int $createdBy = null,
        array $metadata = []
    ): EmployeeLifecycleEvent {
        return EmployeeLifecycleEvent::create([
            'organization_id' => $employee->organization_id,
            'employee_id' => $employee->id,
            'event_type' => $eventType,
            'event_date' => $eventDate,
            'description' => $description,
            'metadata' => $metadata,
            'created_by' => $createdBy,
        ]);
    }

    protected function syncSalaryTotals(array &$data): void
    {
        $allowances = (float) ($data['house_rent'] ?? 0)
            + (float) ($data['medical_allowance'] ?? 0)
            + (float) ($data['transport_allowance'] ?? 0)
            + (float) ($data['mobile_allowance'] ?? 0)
            + (float) ($data['other_allowance'] ?? 0);

        if (! isset($data['gross_salary']) && isset($data['basic_salary'])) {
            $data['gross_salary'] = (float) $data['basic_salary'] + $allowances;
        }

        $deductions = (float) ($data['provident_fund'] ?? 0)
            + (float) ($data['tax_deduction'] ?? 0)
            + (float) ($data['other_deduction'] ?? 0);

        if (! isset($data['net_salary']) && isset($data['gross_salary'])) {
            $data['net_salary'] = (float) $data['gross_salary'] - $deductions;
        }
    }
}
