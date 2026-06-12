<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('outcome_status', 30)->nullable()->after('status');
            $table->timestamp('outcome_at')->nullable()->after('outcome_status');
            $table->foreignId('outcome_by')->nullable()->after('outcome_at')->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->after('outcome_by');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->string('stage_template', 20)->default('legacy')->after('stage_number');
            $table->foreignId('sales_person_id')->nullable()->after('site_supervisor_id')->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('sales_person_id')->constrained('users')->nullOnDelete();
            $table->decimal('quotation_value', 18, 4)->default(0)->after('contract_value');
            $table->decimal('projected_cost', 18, 4)->default(0)->after('quotation_value');
            $table->decimal('projected_profit', 18, 4)->default(0)->after('projected_cost');
            $table->decimal('projected_profit_margin_percent', 8, 4)->default(0)->after('projected_profit');
            $table->decimal('actual_bom_cost', 18, 4)->default(0)->after('projected_profit_margin_percent');
            $table->foreignId('completed_by')->nullable()->after('actual_completion_date')->constrained('users')->nullOnDelete();
        });

        Schema::table('project_stages', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('completed_at');
            $table->foreignId('approved_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('completion_notes')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('completion_notes');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable()->after('rejected_by');
        });

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->foreignId('project_stage_id')->nullable()->after('project_id')->constrained('project_stages')->nullOnDelete();
            $table->text('notes')->nullable()->after('description');
            $table->json('completion_evidence')->nullable()->after('attachments');
            $table->foreignId('assigned_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
        });

        Schema::table('project_bom_items', function (Blueprint $table) {
            $table->text('remarks')->nullable()->after('procurement_category');
        });

        Schema::table('project_boms', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('approved_at');
            $table->foreignId('rejected_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
            $table->boolean('is_locked')->default(false)->after('rejection_reason');
            $table->foreignId('finalized_by')->nullable()->after('is_locked')->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable()->after('finalized_by');
        });

        Schema::create('project_stage_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_stage_id', 'user_id']);
        });

        Schema::create('project_stage_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('project_stage_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_stage_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->string('mime_type', 100)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_bom_costings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_bom_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->string('status', 20)->default('draft');
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('project_bom_costing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_bom_costing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_bom_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('line_number')->default(1);
            $table->string('description');
            $table->decimal('quantity', 18, 4)->default(0);
            $table->string('unit', 20)->default('pcs');
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('total_cost', 18, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('project_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 60);
            $table->string('event_label');
            $table->json('metadata')->nullable();
            $table->foreignId('project_stage_id')->nullable()->constrained('project_stages')->nullOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->foreignId('project_bom_id')->nullable()->constrained('project_boms')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_activity_logs');
        Schema::dropIfExists('project_bom_costing_items');
        Schema::dropIfExists('project_bom_costings');
        Schema::dropIfExists('project_stage_attachments');
        Schema::dropIfExists('project_stage_comments');
        Schema::dropIfExists('project_stage_assignments');

        Schema::table('project_boms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['submitted_at', 'rejected_at', 'rejection_reason', 'is_locked', 'finalized_at']);
        });

        Schema::table('project_bom_items', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });

        Schema::table('project_tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_stage_id');
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn(['notes', 'completion_evidence']);
        });

        Schema::table('project_stages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn([
                'submitted_at', 'approved_at', 'completion_notes',
                'rejected_at', 'rejection_reason',
            ]);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_person_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn([
                'stage_template', 'quotation_value', 'projected_cost',
                'projected_profit', 'projected_profit_margin_percent', 'actual_bom_cost',
            ]);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outcome_by');
            $table->dropColumn(['outcome_status', 'outcome_at', 'archived_at']);
        });
    }
};
