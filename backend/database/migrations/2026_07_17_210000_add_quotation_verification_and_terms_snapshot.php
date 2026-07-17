<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            if (! Schema::hasColumn('quotations', 'terms_snapshot')) {
                $table->json('terms_snapshot')->nullable()->after('quotation_terms_id');
            }
            if (! Schema::hasColumn('quotations', 'verification_token')) {
                $table->string('verification_token', 64)->nullable()->unique()->after('verification_code');
            }
            if (! Schema::hasColumn('quotations', 'issued_pdf_path')) {
                $table->string('issued_pdf_path', 500)->nullable()->after('verification_token');
            }
            if (! Schema::hasColumn('quotations', 'issued_pdf_hash')) {
                $table->string('issued_pdf_hash', 64)->nullable()->after('issued_pdf_path');
            }
            if (! Schema::hasColumn('quotations', 'issued_pdf_at')) {
                $table->timestamp('issued_pdf_at')->nullable()->after('issued_pdf_hash');
            }
            if (! Schema::hasColumn('quotations', 'content_checksum')) {
                $table->string('content_checksum', 64)->nullable()->after('issued_pdf_at');
            }
            if (! Schema::hasColumn('quotations', 'verification_revoked_at')) {
                $table->timestamp('verification_revoked_at')->nullable()->after('content_checksum');
            }
            if (! Schema::hasColumn('quotations', 'verification_revoked_by')) {
                $table->foreignId('verification_revoked_by')->nullable()->after('verification_revoked_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('quotations', 'verification_revoke_reason')) {
                $table->string('verification_revoke_reason', 500)->nullable()->after('verification_revoked_by');
            }
            if (! Schema::hasColumn('quotations', 'verification_revoke_note')) {
                $table->text('verification_revoke_note')->nullable()->after('verification_revoke_reason');
            }
            if (! Schema::hasColumn('quotations', 'superseded_at')) {
                $table->timestamp('superseded_at')->nullable()->after('verification_revoke_note');
            }
            if (! Schema::hasColumn('quotations', 'superseded_by_token')) {
                $table->string('superseded_by_token', 64)->nullable()->after('superseded_at');
            }
        });

        if (! Schema::hasTable('quotation_issued_archives')) {
            Schema::create('quotation_issued_archives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
                $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('revision_number');
                $table->string('verification_token', 64)->unique();
                $table->string('issued_pdf_path', 500);
                $table->string('issued_pdf_hash', 64);
                $table->timestamp('issued_pdf_at')->nullable();
                $table->timestamp('superseded_at')->nullable();
                $table->string('superseded_by_token', 64)->nullable();
                $table->timestamps();

                $table->index(['quotation_id', 'revision_number']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_issued_archives');

        Schema::table('quotations', function (Blueprint $table) {
            $columns = [
                'terms_snapshot',
                'verification_token',
                'issued_pdf_path',
                'issued_pdf_hash',
                'issued_pdf_at',
                'content_checksum',
                'verification_revoked_at',
                'verification_revoked_by',
                'verification_revoke_reason',
                'verification_revoke_note',
                'superseded_at',
                'superseded_by_token',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('quotations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
