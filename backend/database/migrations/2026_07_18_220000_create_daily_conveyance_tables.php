<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('daily_conveyance_monthly_reports')) {
            Schema::create('daily_conveyance_monthly_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedSmallInteger('report_year');
                $table->unsignedTinyInteger('report_month');
                $table->string('status', 20)->default('draft');
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('rejection_reason')->nullable();
                $table->timestamps();

                $table->unique(
                    ['organization_id', 'user_id', 'report_year', 'report_month'],
                    'daily_conveyance_reports_user_month_unique'
                );
                $table->index(['user_id', 'report_year', 'report_month'], 'daily_conveyance_reports_user_period_idx');
                $table->index(['status']);
            });
        }

        if (! Schema::hasTable('daily_conveyance_entries')) {
            Schema::create('daily_conveyance_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('monthly_report_id')->constrained('daily_conveyance_monthly_reports')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('conveyance_date');
                $table->string('started_from', 255);
                $table->time('departure_time');
                $table->string('destination', 255);
                $table->time('arrival_time');
                $table->string('transport_means', 32);
                $table->string('other_transport_means', 255)->nullable();
                $table->decimal('amount', 14, 2);
                $table->text('remarks')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['user_id']);
                $table->index(['conveyance_date']);
                $table->index(['user_id', 'conveyance_date'], 'daily_conveyance_entries_user_date_idx');
                $table->index(['monthly_report_id', 'conveyance_date'], 'daily_conveyance_entries_report_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_conveyance_entries');
        Schema::dropIfExists('daily_conveyance_monthly_reports');
    }
};
