<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'photo_mime_type')) {
                $table->string('photo_mime_type', 100)->nullable()->after('photo_path');
            }
            if (! Schema::hasColumn('employees', 'photo_size')) {
                $table->unsignedInteger('photo_size')->nullable()->after('photo_mime_type');
            }
            if (! Schema::hasColumn('employees', 'deleted_by')) {
                $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('employee_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_documents', 'original_file_name')) {
                $table->string('original_file_name')->nullable()->after('document_type');
            }
            if (! Schema::hasColumn('employee_documents', 'stored_file_name')) {
                $table->string('stored_file_name')->nullable()->after('original_file_name');
            }
            if (! Schema::hasColumn('employee_documents', 'mime_type')) {
                $table->string('mime_type', 150)->nullable()->after('file_path');
            }
            if (! Schema::hasColumn('employee_documents', 'file_size')) {
                $table->unsignedBigInteger('file_size')->nullable()->after('mime_type');
            }
            if (! Schema::hasColumn('employee_documents', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('file_size');
            }
            if (! Schema::hasColumn('employee_documents', 'archived_by')) {
                $table->foreignId('archived_by')->nullable()->after('uploaded_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('employee_documents', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('archived_by');
            }
        });

        Schema::table('employee_documents', function (Blueprint $table) {
            $table->index(['employee_id', 'uploaded_by'], 'employee_documents_employee_uploaded_idx');
            $table->index(['employee_id', 'document_type', 'version'], 'employee_documents_type_version_idx');
        });
    }

    public function down(): void
    {
        Schema::table('employee_documents', function (Blueprint $table) {
            $table->dropIndex('employee_documents_employee_uploaded_idx');
            $table->dropIndex('employee_documents_type_version_idx');
        });

        Schema::table('employee_documents', function (Blueprint $table) {
            if (Schema::hasColumn('employee_documents', 'archived_by')) {
                $table->dropConstrainedForeignId('archived_by');
            }
            foreach (['archived_at', 'version', 'file_size', 'mime_type', 'stored_file_name', 'original_file_name'] as $column) {
                if (Schema::hasColumn('employee_documents', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (Schema::hasColumn('employees', 'deleted_by')) {
                $table->dropConstrainedForeignId('deleted_by');
            }
            foreach (['photo_size', 'photo_mime_type'] as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
