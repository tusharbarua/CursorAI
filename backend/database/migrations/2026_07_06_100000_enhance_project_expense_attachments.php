<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_expense_attachments', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_line_id')->nullable()->after('expense_entry_id')
                ->constrained('project_expense_lines')->cascadeOnDelete();
            $table->string('stored_file_name')->nullable()->after('file_path');
            $table->softDeletes();

            $table->index(['project_id']);
            $table->index(['expense_line_id']);
        });
    }

    public function down(): void
    {
        Schema::table('project_expense_attachments', function (Blueprint $table) {
            $table->dropIndex(['project_id']);
            $table->dropIndex(['expense_line_id']);
            $table->dropSoftDeletes();
            $table->dropConstrainedForeignId('expense_line_id');
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('stored_file_name');
        });
    }
};
