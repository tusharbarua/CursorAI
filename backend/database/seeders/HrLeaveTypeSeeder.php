<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Organization;
use App\Modules\HR\Models\LeaveType;
use Illuminate\Database\Seeder;

class HrLeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $organizations = Organization::query()->get();

        $defaults = [
            ['name' => 'Annual Leave', 'code' => 'ANNUAL', 'annual_allocation' => 20, 'carry_forward_allowed' => true, 'max_carry_forward' => 5, 'is_paid' => true],
            ['name' => 'Sick Leave', 'code' => 'SICK', 'annual_allocation' => 14, 'carry_forward_allowed' => false, 'is_paid' => true],
            ['name' => 'Casual Leave', 'code' => 'CASUAL', 'annual_allocation' => 10, 'carry_forward_allowed' => false, 'is_paid' => true],
            ['name' => 'Unpaid Leave', 'code' => 'UNPAID', 'annual_allocation' => 0, 'carry_forward_allowed' => false, 'is_paid' => false],
            ['name' => 'Maternity Leave', 'code' => 'MATERNITY', 'annual_allocation' => 112, 'carry_forward_allowed' => false, 'is_paid' => true],
        ];

        foreach ($organizations as $organization) {
            foreach ($defaults as $type) {
                LeaveType::firstOrCreate(
                    [
                        'organization_id' => $organization->id,
                        'code' => $type['code'],
                    ],
                    array_merge($type, [
                        'organization_id' => $organization->id,
                        'is_active' => true,
                    ])
                );
            }
        }
    }
}
