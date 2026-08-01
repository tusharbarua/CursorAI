<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Convert any full unique constraint on day summaries to a PostgreSQL-safe
 * partial unique index (active rows only) so soft-deleted rows do not block recreation.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('daily_conveyance_day_summaries')) {
            return;
        }

        DB::statement('ALTER TABLE daily_conveyance_day_summaries DROP CONSTRAINT IF EXISTS daily_conveyance_day_summaries_org_user_date_unique');
        DB::statement('DROP INDEX IF EXISTS daily_conveyance_day_summaries_org_user_date_unique');
        DB::statement('DROP INDEX IF EXISTS daily_conveyance_day_summaries_org_user_date_active_unique');

        DB::statement(
            'CREATE UNIQUE INDEX daily_conveyance_day_summaries_org_user_date_active_unique
             ON daily_conveyance_day_summaries (organization_id, user_id, conveyance_date)
             WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('daily_conveyance_day_summaries')) {
            return;
        }

        $blocking = DB::table('daily_conveyance_day_summaries')
            ->select('organization_id', 'user_id', 'conveyance_date', DB::raw('COUNT(*) as cnt'))
            ->groupBy('organization_id', 'user_id', 'conveyance_date')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($blocking->isNotEmpty()) {
            throw new \RuntimeException(
                'Cannot restore full unique constraint on daily_conveyance_day_summaries: '
                .'active/archived collisions exist for org/user/date.'
            );
        }

        DB::statement('DROP INDEX IF EXISTS daily_conveyance_day_summaries_org_user_date_active_unique');
        DB::statement(
            'CREATE UNIQUE INDEX daily_conveyance_day_summaries_org_user_date_unique
             ON daily_conveyance_day_summaries (organization_id, user_id, conveyance_date)'
        );
    }
};
