<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_expense_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            $table->string('expense_type', 30);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->text('remarks')->nullable();
            $table->enum('status', ['draft', 'submitted', 'verified', 'rejected'])->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'entry_date']);
            $table->index(['project_id', 'expense_type']);
            $table->index(['project_id', 'status']);
            $table->index(['created_by']);
        });

        Schema::create('project_expense_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_entry_id')->constrained('project_expense_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->string('person_name')->nullable();
            $table->string('description');
            $table->decimal('amount', 18, 4)->default(0);
            $table->timestamps();

            $table->index(['expense_entry_id', 'line_no']);
        });

        Schema::create('project_received_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            $table->decimal('amount', 18, 4);
            $table->string('medium', 30);
            $table->string('reference_no')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'entry_date']);
            $table->index(['created_by']);
        });

        Schema::create('project_progress_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'entry_date']);
            $table->index(['project_id', 'entry_date']);
        });

        Schema::create('project_expense_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_entry_id')->nullable()->constrained('project_expense_entries')->cascadeOnDelete();
            $table->foreignId('received_entry_id')->nullable()->constrained('project_received_entries')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('original_file_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['expense_entry_id']);
            $table->index(['received_entry_id']);
        });

        Schema::create('project_expense_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id']);
        });

        Schema::create('project_expense_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('report_no', 30)->unique();
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_expense_reports');
        Schema::dropIfExists('project_expense_notes');
        Schema::dropIfExists('project_expense_attachments');
        Schema::dropIfExists('project_progress_entries');
        Schema::dropIfExists('project_received_entries');
        Schema::dropIfExists('project_expense_lines');
        Schema::dropIfExists('project_expense_entries');
    }
};
