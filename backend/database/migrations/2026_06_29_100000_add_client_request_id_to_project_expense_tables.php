<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_expense_entries', function (Blueprint $table) {
            $table->uuid('client_request_id')->nullable()->after('rejection_reason');
            $table->unique(['project_id', 'client_request_id'], 'project_expense_entries_client_request_unique');
        });

        Schema::table('project_received_entries', function (Blueprint $table) {
            $table->uuid('client_request_id')->nullable()->after('remarks');
            $table->unique(['project_id', 'client_request_id'], 'project_received_entries_client_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('project_expense_entries', function (Blueprint $table) {
            $table->dropUnique('project_expense_entries_client_request_unique');
            $table->dropColumn('client_request_id');
        });

        Schema::table('project_received_entries', function (Blueprint $table) {
            $table->dropUnique('project_received_entries_client_request_unique');
            $table->dropColumn('client_request_id');
        });
    }
};
