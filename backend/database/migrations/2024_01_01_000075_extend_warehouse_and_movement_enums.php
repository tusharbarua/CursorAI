<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE warehouses DROP CONSTRAINT IF EXISTS warehouses_type_check");
            DB::statement("ALTER TABLE warehouses ADD CONSTRAINT warehouses_type_check CHECK (type::text = ANY (ARRAY['main'::text, 'site'::text, 'project'::text, 'transit'::text, 'damaged'::text]))");
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_movement_type_check");
            DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_movement_type_check CHECK (movement_type::text = ANY (ARRAY['receipt'::text, 'issue'::text, 'transfer_in'::text, 'transfer_out'::text, 'adjustment'::text, 'return'::text, 'opening'::text, 'damage'::text]))");
        }
    }

    public function down(): void
    {
        // Enum rollback omitted for safety
    }
};
