<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quotation_issued_archives')) {
            return;
        }

        Schema::table('quotation_issued_archives', function (Blueprint $table) {
            if (! Schema::hasColumn('quotation_issued_archives', 'content_checksum')) {
                $table->string('content_checksum', 64)->nullable()->after('issued_pdf_hash');
            }
            if (! Schema::hasColumn('quotation_issued_archives', 'status')) {
                $table->string('status', 32)->default('superseded')->after('superseded_by_token');
            }
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS quotation_issued_archives_dedupe_idx
                ON quotation_issued_archives (quotation_id, content_checksum, issued_pdf_hash)
                WHERE content_checksum IS NOT NULL AND status IN (\'superseded\', \'invalid_duplicate\')');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('quotation_issued_archives')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS quotation_issued_archives_dedupe_idx');
        }

        Schema::table('quotation_issued_archives', function (Blueprint $table) {
            if (Schema::hasColumn('quotation_issued_archives', 'status')) {
                $table->dropColumn('status');
            }
            if (Schema::hasColumn('quotation_issued_archives', 'content_checksum')) {
                $table->dropColumn('content_checksum');
            }
        });
    }
};
