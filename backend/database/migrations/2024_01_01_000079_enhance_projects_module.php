<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('quotation_id')->nullable()->after('sales_order_id')->constrained()->nullOnDelete();
            $table->foreignId('site_supervisor_id')->nullable()->after('project_manager_id')->constrained('users')->nullOnDelete();
            $table->decimal('budget_amount', 18, 4)->default(0)->after('vat_amount');
            $table->decimal('material_cost', 18, 4)->default(0)->after('budget_amount');
            $table->decimal('labor_cost', 18, 4)->default(0)->after('material_cost');
            $table->decimal('misc_cost', 18, 4)->default(0)->after('labor_cost');
            $table->decimal('actual_cost', 18, 4)->default(0)->after('misc_cost');
            $table->decimal('retention_percent', 8, 4)->default(0)->after('actual_cost');
            $table->decimal('retention_amount', 18, 4)->default(0)->after('retention_percent');
            $table->enum('payment_status', ['pending', 'partial', 'paid', 'overdue'])->default('pending')->after('retention_amount');
            $table->json('technical_specs')->nullable()->after('metadata');
            $table->text('engineering_notes')->nullable()->after('technical_specs');
            $table->string('procurement_status', 30)->default('pending')->after('engineering_notes');
            $table->unsignedTinyInteger('installation_progress')->default(0)->after('procurement_status');
            $table->unsignedTinyInteger('testing_progress')->default(0)->after('installation_progress');
            $table->string('commissioning_status', 30)->default('pending')->after('testing_progress');
            $table->string('net_metering_status', 30)->default('pending')->after('commissioning_status');
            $table->string('delivery_status', 30)->default('pending')->after('net_metering_status');
        });

        Schema::table('project_stages', function (Blueprint $table) {
            $table->unsignedSmallInteger('sla_days')->nullable()->after('stage_number');
            $table->boolean('requires_approval')->default(false)->after('sla_days');
            $table->date('target_date')->nullable()->after('requires_approval');
        });

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress_percent')->default(0)->after('status');
            $table->foreignId('depends_on_task_id')->nullable()->after('parent_id')->constrained('project_tasks')->nullOnDelete();
            $table->json('checklist')->nullable()->after('description');
            $table->json('attachments')->nullable()->after('checklist');
        });

        Schema::table('project_boms', function (Blueprint $table) {
            $table->foreignId('quotation_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        Schema::create('project_bom_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_bom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->string('description');
            $table->string('unit', 20)->default('pcs');
            $table->decimal('required_quantity', 18, 4)->default(0);
            $table->decimal('reserved_quantity', 18, 4)->default(0);
            $table->decimal('delivered_quantity', 18, 4)->default(0);
            $table->decimal('installed_quantity', 18, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->string('procurement_category', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('project_material_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_challan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dispatch_number', 30);
            $table->date('dispatch_date');
            $table->enum('status', ['draft', 'dispatched', 'received', 'partial', 'cancelled'])->default('draft');
            $table->string('received_by_name')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('signature_notes')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'dispatch_number']);
        });

        Schema::create('project_material_dispatch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_material_dispatch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_bom_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('quantity_damaged', 18, 4)->default(0);
            $table->decimal('quantity_installed', 18, 4)->default(0);
            $table->string('serial_number')->nullable();
            $table->string('batch_number')->nullable();
            $table->timestamps();
        });

        Schema::create('project_stage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_stage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_stage', 50)->nullable();
            $table->string('to_stage', 50);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('comments')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->enum('category', ['material', 'labor', 'procurement', 'miscellaneous'])->default('miscellaneous');
            $table->decimal('amount', 18, 4);
            $table->date('expense_date');
            $table->string('description');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_site_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->enum('report_type', ['daily_progress', 'site_visit', 'safety_checklist', 'thermal_inspection', 'drone_inspection'])->default('daily_progress');
            $table->date('report_date');
            $table->foreignId('engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('progress_percent')->nullable();
            $table->text('notes')->nullable();
            $table->json('photos')->nullable();
            $table->json('checklist')->nullable();
            $table->string('weather')->nullable();
            $table->timestamps();
        });

        Schema::create('net_metering_trackers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('utility_provider', 100)->nullable();
            $table->enum('application_status', [
                'not_started', 'draft', 'submitted', 'under_review', 'survey_scheduled',
                'survey_done', 'approved', 'meter_ordered', 'meter_installed',
                'synchronized', 'final_approved', 'rejected',
            ])->default('not_started');
            $table->date('application_submitted_at')->nullable();
            $table->date('survey_date')->nullable();
            $table->date('approval_date')->nullable();
            $table->date('inspection_date')->nullable();
            $table->date('meter_installation_date')->nullable();
            $table->date('synchronization_date')->nullable();
            $table->date('final_approval_date')->nullable();
            $table->json('documents_submitted')->nullable();
            $table->date('next_reminder_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('net_metering_trackers');
        Schema::dropIfExists('project_site_reports');
        Schema::dropIfExists('project_expenses');
        Schema::dropIfExists('project_stage_logs');
        Schema::dropIfExists('project_material_dispatch_items');
        Schema::dropIfExists('project_material_dispatches');
        Schema::dropIfExists('project_bom_items');
        Schema::table('project_boms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });
        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('depends_on_task_id');
            $table->dropColumn(['progress_percent', 'checklist', 'attachments']);
        });
        Schema::table('project_stages', function (Blueprint $table) {
            $table->dropColumn(['sla_days', 'requires_approval', 'target_date']);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropConstrainedForeignId('site_supervisor_id');
            $table->dropColumn([
                'budget_amount', 'material_cost', 'labor_cost', 'misc_cost', 'actual_cost',
                'retention_percent', 'retention_amount', 'payment_status', 'technical_specs',
                'engineering_notes', 'procurement_status', 'installation_progress',
                'testing_progress', 'commissioning_status', 'net_metering_status', 'delivery_status',
            ]);
        });
    }
};
