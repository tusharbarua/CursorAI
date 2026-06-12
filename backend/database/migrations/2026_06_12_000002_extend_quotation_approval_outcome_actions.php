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

        DB::statement('ALTER TABLE quotation_approvals DROP CONSTRAINT IF EXISTS quotation_approvals_action_check');

        DB::statement("
            ALTER TABLE quotation_approvals
            ADD CONSTRAINT quotation_approvals_action_check
            CHECK (action IN (
                'submitted',
                'approved',
                'rejected',
                'revision_requested',
                'sent',
                'pending_decision',
                'unsold',
                'sold',
                'archived'
            ))
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE quotation_approvals DROP CONSTRAINT IF EXISTS quotation_approvals_action_check');

        DB::statement("
            ALTER TABLE quotation_approvals
            ADD CONSTRAINT quotation_approvals_action_check
            CHECK (action IN (
                'submitted',
                'approved',
                'rejected',
                'revision_requested',
                'sent'
            ))
        ");
    }
};
