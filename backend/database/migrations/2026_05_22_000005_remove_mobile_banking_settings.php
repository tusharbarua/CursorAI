<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')
            ->where('group', 'banking')
            ->whereIn('key', ['mobile_banking', 'bkash', 'nagad', 'rocket', 'mobile_wallet'])
            ->delete();
    }

    public function down(): void
    {
        // No rollback for removed mobile banking keys.
    }
};
