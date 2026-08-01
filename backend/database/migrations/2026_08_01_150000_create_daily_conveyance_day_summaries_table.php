<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('daily_conveyance_day_summaries')) {
            return;
        }

        Schema::create('daily_conveyance_day_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('conveyance_date');
            $table->decimal('food_cost', 14, 2)->default(0);
            $table->decimal('miscellaneous_cost', 14, 2)->default(0);
            $table->string('miscellaneous_description', 500)->nullable();
            $table->decimal('advance_received', 14, 2)->default(0);
            $table->string('advance_reference', 500)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Non-unique helper indexes only. Active uniqueness is a partial index below
            // so soft-deleted rows do not block recreation on PostgreSQL.
            $table->index(['user_id', 'conveyance_date'], 'daily_conveyance_day_summaries_user_date_idx');
            $table->index(['organization_id', 'conveyance_date'], 'daily_conveyance_day_summaries_org_date_idx');
        });

        DB::statement(
            'CREATE UNIQUE INDEX daily_conveyance_day_summaries_org_user_date_active_unique
             ON daily_conveyance_day_summaries (organization_id, user_id, conveyance_date)
             WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_conveyance_day_summaries');
    }
};
