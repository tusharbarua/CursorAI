<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->date('in_service_date')->nullable()->after('acquisition_date');
            $table->foreignId('supplier_id')->nullable()->after('dep_expense_account_id')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('vendor_bill_id')->nullable()->after('supplier_id')->constrained('vendor_bills')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->after('vendor_bill_id')->constrained('projects')->nullOnDelete();
            $table->string('location', 255)->nullable()->after('project_id');
            $table->date('disposal_date')->nullable()->after('status');
            $table->decimal('disposal_proceeds', 20, 4)->nullable()->after('disposal_date');
            $table->decimal('disposal_gain_loss', 20, 4)->nullable()->after('disposal_proceeds');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('vendor_bill_id');
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn([
                'in_service_date',
                'location',
                'disposal_date',
                'disposal_proceeds',
                'disposal_gain_loss',
            ]);
        });
    }
};
