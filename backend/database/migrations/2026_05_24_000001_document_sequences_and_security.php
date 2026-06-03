<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('current_sequence')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'document_type', 'year']);
        });

        Schema::create('document_number_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('reference_number', 50);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'document_type', 'generated_at']);
            $table->unique(['organization_id', 'reference_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_number_audits');
        Schema::dropIfExists('document_sequences');
    }
};
