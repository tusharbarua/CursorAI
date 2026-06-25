<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('departments') && ! Schema::hasColumn('departments', 'description')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->text('description')->nullable()->after('name');
            });
        }

        if (Schema::hasTable('employees')) {
            Schema::table('employees', function (Blueprint $table) {
                if (! Schema::hasColumn('employees', 'photo_path')) {
                    $table->string('photo_path')->nullable()->after('phone');
                }
                if (! Schema::hasColumn('employees', 'date_of_birth')) {
                    $table->date('date_of_birth')->nullable()->after('photo_path');
                }
                if (! Schema::hasColumn('employees', 'gender')) {
                    $table->string('gender', 20)->nullable()->after('date_of_birth');
                }
                if (! Schema::hasColumn('employees', 'blood_group')) {
                    $table->string('blood_group', 10)->nullable()->after('gender');
                }
                if (! Schema::hasColumn('employees', 'marital_status')) {
                    $table->string('marital_status', 20)->nullable()->after('blood_group');
                }
                if (! Schema::hasColumn('employees', 'present_address')) {
                    $table->text('present_address')->nullable()->after('marital_status');
                }
                if (! Schema::hasColumn('employees', 'permanent_address')) {
                    $table->text('permanent_address')->nullable()->after('present_address');
                }
                if (! Schema::hasColumn('employees', 'emergency_contact_name')) {
                    $table->string('emergency_contact_name')->nullable()->after('permanent_address');
                }
                if (! Schema::hasColumn('employees', 'emergency_contact_phone')) {
                    $table->string('emergency_contact_phone', 20)->nullable()->after('emergency_contact_name');
                }
                if (! Schema::hasColumn('employees', 'designation_id')) {
                    $table->unsignedBigInteger('designation_id')->nullable()->after('department_id');
                }
                if (! Schema::hasColumn('employees', 'reporting_manager_id')) {
                    $table->unsignedBigInteger('reporting_manager_id')->nullable()->after('designation_id');
                }
                if (! Schema::hasColumn('employees', 'employment_status')) {
                    $table->string('employment_status', 30)->default('active')->after('employment_type');
                }
                if (! Schema::hasColumn('employees', 'work_location')) {
                    $table->string('work_location')->nullable()->after('employment_status');
                }
                if (! Schema::hasColumn('employees', 'branch_office')) {
                    $table->string('branch_office')->nullable()->after('work_location');
                }
                if (! Schema::hasColumn('employees', 'probation_end_date')) {
                    $table->date('probation_end_date')->nullable()->after('join_date');
                }
                if (! Schema::hasColumn('employees', 'confirmation_date')) {
                    $table->date('confirmation_date')->nullable()->after('probation_end_date');
                }
                if (! Schema::hasColumn('employees', 'contract_end_date')) {
                    $table->date('contract_end_date')->nullable()->after('confirmation_date');
                }
                if (! Schema::hasColumn('employees', 'passport_number')) {
                    $table->string('passport_number', 30)->nullable()->after('nid_number');
                }
                if (! Schema::hasColumn('employees', 'tin_number')) {
                    $table->string('tin_number', 20)->nullable()->after('passport_number');
                }
                if (! Schema::hasColumn('employees', 'bank_name')) {
                    $table->string('bank_name')->nullable()->after('tin_number');
                }
                if (! Schema::hasColumn('employees', 'bank_account_number')) {
                    $table->string('bank_account_number', 50)->nullable()->after('bank_name');
                }
                if (! Schema::hasColumn('employees', 'bank_branch')) {
                    $table->string('bank_branch')->nullable()->after('bank_account_number');
                }
                if (! Schema::hasColumn('employees', 'bank_routing_number')) {
                    $table->string('bank_routing_number', 30)->nullable()->after('bank_branch');
                }
                if (! Schema::hasColumn('employees', 'house_rent')) {
                    $table->decimal('house_rent', 18, 4)->default(0)->after('basic_salary');
                }
                if (! Schema::hasColumn('employees', 'medical_allowance')) {
                    $table->decimal('medical_allowance', 18, 4)->default(0)->after('house_rent');
                }
                if (! Schema::hasColumn('employees', 'transport_allowance')) {
                    $table->decimal('transport_allowance', 18, 4)->default(0)->after('medical_allowance');
                }
                if (! Schema::hasColumn('employees', 'mobile_allowance')) {
                    $table->decimal('mobile_allowance', 18, 4)->default(0)->after('transport_allowance');
                }
                if (! Schema::hasColumn('employees', 'other_allowance')) {
                    $table->decimal('other_allowance', 18, 4)->default(0)->after('mobile_allowance');
                }
                if (! Schema::hasColumn('employees', 'gross_salary')) {
                    $table->decimal('gross_salary', 18, 4)->default(0)->after('other_allowance');
                }
                if (! Schema::hasColumn('employees', 'provident_fund')) {
                    $table->decimal('provident_fund', 18, 4)->default(0)->after('gross_salary');
                }
                if (! Schema::hasColumn('employees', 'tax_deduction')) {
                    $table->decimal('tax_deduction', 18, 4)->default(0)->after('provident_fund');
                }
                if (! Schema::hasColumn('employees', 'other_deduction')) {
                    $table->decimal('other_deduction', 18, 4)->default(0)->after('tax_deduction');
                }
                if (! Schema::hasColumn('employees', 'net_salary')) {
                    $table->decimal('net_salary', 18, 4)->default(0)->after('other_deduction');
                }
            });
        }

        if (! Schema::hasTable('designations')) {
            Schema::create('designations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name');
                $table->string('code', 30)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['organization_id', 'name']);
                $table->index(['organization_id', 'is_active']);
            });
        }

        if (Schema::hasTable('employees') && Schema::hasTable('designations') && Schema::hasColumn('employees', 'designation_id')) {
            Schema::table('employees', function (Blueprint $table) {
                if (! $this->foreignKeyExists('employees', 'employees_designation_id_foreign')) {
                    $table->foreign('designation_id')->references('id')->on('designations')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'reporting_manager_id')) {
            Schema::table('employees', function (Blueprint $table) {
                if (! $this->foreignKeyExists('employees', 'employees_reporting_manager_id_foreign')) {
                    $table->foreign('reporting_manager_id')->references('id')->on('employees')->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('shifts')) {
            Schema::create('shifts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->time('start_time');
                $table->time('end_time');
                $table->unsignedSmallInteger('grace_period_minutes')->default(15);
                $table->decimal('half_day_threshold_hours', 5, 2)->nullable();
                $table->decimal('working_hours', 5, 2)->default(8);
                $table->json('weekly_off_days')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('employee_shift_assignments')) {
            Schema::create('employee_shift_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['employee_id', 'is_active']);
                $table->index(['organization_id', 'shift_id']);
            });
        }

        if (! Schema::hasTable('employee_documents')) {
            Schema::create('employee_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->string('document_type', 50);
                $table->string('title');
                $table->string('file_path');
                $table->date('issued_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['employee_id', 'document_type']);
            });
        }

        if (! Schema::hasTable('employee_lifecycle_events')) {
            Schema::create('employee_lifecycle_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->string('event_type', 50);
                $table->date('event_date');
                $table->text('description')->nullable();
                $table->json('metadata')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['employee_id', 'event_date']);
                $table->index(['organization_id', 'event_type']);
            });
        }

        if (! Schema::hasTable('leave_types')) {
            Schema::create('leave_types', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('code', 30);
                $table->decimal('annual_allocation', 8, 2)->default(0);
                $table->boolean('carry_forward_allowed')->default(false);
                $table->decimal('max_carry_forward', 8, 2)->nullable();
                $table->boolean('is_paid')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['organization_id', 'code']);
                $table->index(['organization_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('leave_balances')) {
            Schema::create('leave_balances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->decimal('allocated', 8, 2)->default(0);
                $table->decimal('used', 8, 2)->default(0);
                $table->decimal('carried_forward', 8, 2)->default(0);
                $table->decimal('balance', 8, 2)->default(0);
                $table->timestamps();

                $table->unique(['employee_id', 'leave_type_id', 'year']);
                $table->index(['organization_id', 'year']);
            });
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('attendances', 'shift_id')) {
                    $table->foreignId('shift_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
                }
                if (! Schema::hasColumn('attendances', 'device_id')) {
                    $table->string('device_id', 100)->nullable()->after('shift_id');
                }
                if (! Schema::hasColumn('attendances', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable()->after('device_id');
                }
                if (! Schema::hasColumn('attendances', 'location')) {
                    $table->string('location')->nullable()->after('ip_address');
                }
                if (! Schema::hasColumn('attendances', 'remarks')) {
                    $table->text('remarks')->nullable()->after('notes');
                }
            });
        }

        if (! Schema::hasTable('attendance_corrections')) {
            Schema::create('attendance_corrections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
                $table->time('corrected_check_in')->nullable();
                $table->time('corrected_check_out')->nullable();
                $table->string('corrected_status', 30)->nullable();
                $table->text('reason');
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'status']);
                $table->index(['employee_id', 'status']);
            });
        }

        if (Schema::hasTable('leave_requests')) {
            Schema::table('leave_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('leave_requests', 'leave_type_id')) {
                    $table->foreignId('leave_type_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
                }
                if (! Schema::hasColumn('leave_requests', 'attachment_path')) {
                    $table->string('attachment_path')->nullable()->after('reason');
                }
                if (! Schema::hasColumn('leave_requests', 'rejection_reason')) {
                    $table->text('rejection_reason')->nullable()->after('approved_at');
                }
                if (! Schema::hasColumn('leave_requests', 'total_days')) {
                    $table->decimal('total_days', 8, 2)->nullable()->after('end_date');
                }
            });
        }

        if (! Schema::hasTable('salary_structures')) {
            Schema::create('salary_structures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->decimal('basic_salary', 18, 4)->default(0);
                $table->decimal('house_rent', 18, 4)->default(0);
                $table->decimal('medical_allowance', 18, 4)->default(0);
                $table->decimal('transport_allowance', 18, 4)->default(0);
                $table->decimal('mobile_allowance', 18, 4)->default(0);
                $table->decimal('other_allowance', 18, 4)->default(0);
                $table->decimal('gross_salary', 18, 4)->default(0);
                $table->decimal('provident_fund', 18, 4)->default(0);
                $table->decimal('tax_deduction', 18, 4)->default(0);
                $table->decimal('other_deduction', 18, 4)->default(0);
                $table->decimal('net_salary', 18, 4)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['employee_id', 'is_active']);
                $table->index(['organization_id', 'effective_from']);
            });
        }

        if (! Schema::hasTable('payroll_periods')) {
            Schema::create('payroll_periods', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('period_number', 30);
                $table->unsignedTinyInteger('month');
                $table->unsignedSmallInteger('year');
                $table->date('start_date');
                $table->date('end_date');
                $table->enum('status', ['draft', 'processing', 'approved', 'paid', 'locked'])->default('draft');
                $table->decimal('total_gross', 18, 4)->default(0);
                $table->decimal('total_deductions', 18, 4)->default(0);
                $table->decimal('total_net', 18, 4)->default(0);
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['organization_id', 'period_number']);
                $table->index(['organization_id', 'year', 'month']);
                $table->index(['organization_id', 'status']);
            });
        }

        if (Schema::hasTable('payroll_runs') && ! Schema::hasColumn('payroll_runs', 'payroll_period_id')) {
            Schema::table('payroll_runs', function (Blueprint $table) {
                $table->foreignId('payroll_period_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            });
        }

        if (! Schema::hasTable('payslips')) {
            Schema::create('payslips', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_period_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('payroll_item_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedTinyInteger('month');
                $table->unsignedSmallInteger('year');
                $table->decimal('gross_salary', 18, 4)->default(0);
                $table->decimal('total_deduction', 18, 4)->default(0);
                $table->decimal('net_payable', 18, 4)->default(0);
                $table->string('payment_status', 30)->default('pending');
                $table->string('pdf_path')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['payroll_period_id', 'employee_id']);
                $table->index(['organization_id', 'year', 'month']);
                $table->index(['employee_id', 'payment_status']);
            });
        }

        if (! Schema::hasTable('salary_payments')) {
            Schema::create('salary_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->decimal('amount', 18, 4);
                $table->date('payment_date');
                $table->string('payment_method', 30)->default('bank_transfer');
                $table->string('reference_number', 50)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'payment_date']);
                $table->index(['employee_id', 'payment_date']);
            });
        }

        if (! Schema::hasTable('appraisal_cycles')) {
            Schema::create('appraisal_cycles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->unsignedSmallInteger('year');
                $table->date('start_date');
                $table->date('end_date');
                $table->enum('status', ['draft', 'active', 'closed'])->default('draft');
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'year']);
                $table->index(['organization_id', 'status']);
            });
        }

        if (! Schema::hasTable('employee_kpis')) {
            Schema::create('employee_kpis', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('appraisal_cycle_id')->constrained()->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->string('kpi_name');
                $table->decimal('target_value', 12, 4)->nullable();
                $table->decimal('actual_value', 12, 4)->nullable();
                $table->decimal('weight', 8, 2)->default(0);
                $table->decimal('score', 8, 2)->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['appraisal_cycle_id', 'employee_id']);
                $table->index(['organization_id', 'employee_id']);
            });
        }

        if (Schema::hasTable('employees')) {
            Schema::table('employees', function (Blueprint $table) {
                if (Schema::hasColumn('employees', 'department_id') && ! $this->indexExists('employees', 'employees_organization_id_department_id_index')) {
                    $table->index(['organization_id', 'department_id']);
                }
                if (Schema::hasColumn('employees', 'employment_status') && ! $this->indexExists('employees', 'employees_organization_id_employment_status_index')) {
                    $table->index(['organization_id', 'employment_status']);
                }
                if (Schema::hasColumn('employees', 'is_active') && ! $this->indexExists('employees', 'employees_organization_id_is_active_index')) {
                    $table->index(['organization_id', 'is_active']);
                }
            });
        }

        if (Schema::hasTable('attendances') && Schema::hasColumn('attendances', 'attendance_date')) {
            if (! $this->indexExists('attendances', 'attendances_organization_id_attendance_date_index')) {
                Schema::table('attendances', function (Blueprint $table) {
                    $table->index(['organization_id', 'attendance_date']);
                });
            }
        }

        if (Schema::hasTable('leave_requests') && Schema::hasColumn('leave_requests', 'status')) {
            if (! $this->indexExists('leave_requests', 'leave_requests_organization_id_status_index')) {
                Schema::table('leave_requests', function (Blueprint $table) {
                    $table->index(['organization_id', 'status']);
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_kpis');
        Schema::dropIfExists('appraisal_cycles');
        Schema::dropIfExists('salary_payments');
        Schema::dropIfExists('payslips');

        if (Schema::hasTable('payroll_runs') && Schema::hasColumn('payroll_runs', 'payroll_period_id')) {
            Schema::table('payroll_runs', function (Blueprint $table) {
                $table->dropConstrainedForeignId('payroll_period_id');
            });
        }

        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('employee_lifecycle_events');
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('employee_shift_assignments');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('designations');
    }

    protected function foreignKeyExists(string $table, string $name): bool
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'pgsql') {
            $result = $connection->selectOne(
                'SELECT 1 FROM information_schema.table_constraints WHERE constraint_name = ? AND table_name = ?',
                [$name, $table]
            );

            return $result !== null;
        }

        if ($driver === 'sqlite') {
            $foreignKeys = $connection->select("PRAGMA foreign_key_list({$table})");

            foreach ($foreignKeys as $fk) {
                if (($fk->from ?? null) === str_replace("{$table}_", '', str_replace('_foreign', '', $name))) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    protected function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'pgsql') {
            $result = $connection->selectOne(
                'SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ?',
                [$table, $indexName]
            );

            return $result !== null;
        }

        if ($driver === 'sqlite') {
            $indexes = $connection->select("PRAGMA index_list({$table})");

            foreach ($indexes as $index) {
                if (($index->name ?? '') === $indexName) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
