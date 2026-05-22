<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->decimal('current_balance', 18, 4)->default(0)->after('opening_balance');
            $table->boolean('is_system')->default(false)->after('is_group');
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreignId('reversed_journal_entry_id')
                ->nullable()
                ->after('posted_at')
                ->constrained('journal_entries')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_journal_entry_id');
        });

        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropColumn(['current_balance', 'is_system']);
        });
    }
};
