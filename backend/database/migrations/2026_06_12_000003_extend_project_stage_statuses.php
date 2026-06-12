<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE project_stages DROP CONSTRAINT IF EXISTS project_stages_status_check');

        DB::statement("
            ALTER TABLE project_stages
            ADD CONSTRAINT project_stages_status_check
            CHECK (status IN (
                'pending',
                'in_progress',
                'submitted_for_approval',
                'approved',
                'rejected',
                'blocked',
                'completed',
                'skipped'
            ))
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE project_stages DROP CONSTRAINT IF EXISTS project_stages_status_check');

        DB::statement("
            ALTER TABLE project_stages
            ADD CONSTRAINT project_stages_status_check
            CHECK (status IN (
                'pending',
                'in_progress',
                'completed',
                'skipped'
            ))
        ");
    }
};
