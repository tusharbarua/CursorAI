<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->string('logo_path')->nullable();
            $table->string('header_title')->default('Solar EPC Proposal & Quotation');
            $table->text('header_text')->nullable();
            $table->text('office_address')->nullable();
            $table->json('phone_numbers')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->json('social_links')->nullable();
            $table->text('footer_thank_you')->nullable();
            $table->json('bank_details')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->text('signature_block')->nullable();
            $table->string('seal_path')->nullable();
            $table->text('warranty_notes')->nullable();
            $table->text('disclaimer')->nullable();
            $table->json('styling')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('quotation_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category')->default('solar_epc');
            $table->boolean('is_default')->default(false);
            $table->text('intro')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('quotation_term_clauses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_terms_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('content');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('lead_id')->constrained()->nullOnDelete();
            $table->foreignId('quotation_template_id')->nullable()->after('project_id')
                ->constrained('quotation_templates')->nullOnDelete();
            $table->foreignId('quotation_terms_id')->nullable()->after('quotation_template_id')
                ->constrained('quotation_terms')->nullOnDelete();
            $table->foreignId('parent_quotation_id')->nullable()->after('quotation_terms_id')
                ->constrained('quotations')->nullOnDelete();
            $table->unsignedSmallInteger('revision_number')->default(1)->after('quotation_number');
            $table->string('title')->nullable()->after('revision_number');
            $table->string('contact_person')->nullable()->after('customer_id');
            $table->text('project_location')->nullable()->after('contact_person');
            $table->text('custom_terms_html')->nullable()->after('terms');
            $table->text('internal_notes')->nullable()->after('custom_terms_html');
            $table->text('customer_notes')->nullable()->after('internal_notes');
            $table->json('solar_summary')->nullable()->after('capacity_kw');
            $table->foreignId('converted_invoice_id')->nullable()->after('solar_summary');
            $table->foreignId('converted_project_id')->nullable()->after('converted_invoice_id');
            $table->timestamp('sent_at')->nullable()->after('converted_project_id');
            $table->timestamp('approved_at')->nullable()->after('sent_at');
            $table->timestamp('rejected_at')->nullable()->after('approved_at');
            $table->foreignId('approved_by')->nullable()->after('rejected_at')->constrained('users')->nullOnDelete();
            $table->string('verification_code', 32)->nullable()->after('approved_by');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE quotations DROP CONSTRAINT IF EXISTS quotations_status_check");
            DB::statement("ALTER TABLE quotations ADD CONSTRAINT quotations_status_check CHECK (status::text = ANY (ARRAY['draft'::text, 'sent'::text, 'under_review'::text, 'approved'::text, 'rejected'::text, 'expired'::text, 'converted'::text]))");
        }

        Schema::create('quotation_item_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('quotation_id')
                ->constrained('quotation_item_groups')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0)->after('line_number');
            $table->json('specifications')->nullable()->after('description');
            $table->boolean('is_optional')->default(false)->after('specifications');
            $table->string('image_path')->nullable()->after('is_optional');
        });

        Schema::create('quotation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('change_summary')->nullable();
            $table->timestamps();

            $table->unique(['quotation_id', 'version_number']);
        });

        Schema::create('quotation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('action', ['submitted', 'approved', 'rejected', 'revision_requested', 'sent']);
            $table->enum('approval_level', ['internal', 'director'])->default('internal');
            $table->text('comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_approvals');
        Schema::dropIfExists('quotation_versions');
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
            $table->dropColumn(['sort_order', 'specifications', 'is_optional', 'image_path']);
        });
        Schema::dropIfExists('quotation_item_groups');
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('quotation_template_id');
            $table->dropConstrainedForeignId('quotation_terms_id');
            $table->dropConstrainedForeignId('parent_quotation_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'revision_number', 'title', 'contact_person', 'project_location',
                'custom_terms_html', 'internal_notes', 'customer_notes', 'solar_summary',
                'converted_invoice_id', 'converted_project_id', 'sent_at', 'approved_at',
                'rejected_at', 'verification_code',
            ]);
        });
        Schema::dropIfExists('quotation_term_clauses');
        Schema::dropIfExists('quotation_terms');
        Schema::dropIfExists('quotation_templates');
    }
};
