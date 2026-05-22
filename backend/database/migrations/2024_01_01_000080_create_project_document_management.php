<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('organization_id')->constrained()->cascadeOnDelete();
            $table->string('category', 50)->nullable()->after('name');
            $table->foreignId('project_stage_id')->nullable()->after('category')->constrained()->nullOnDelete();
            $table->enum('drawing_status', ['draft', 'under_review', 'approved', 'superseded', 'archived'])->nullable()->after('category');
            $table->string('revision_label', 20)->nullable()->after('current_version');
            $table->string('link_type', 100)->nullable()->after('documentable_id');
            $table->unsignedBigInteger('link_id')->nullable()->after('link_type');
            $table->boolean('is_archived')->default(false)->after('visibility');
            $table->unsignedInteger('download_count')->default(0)->after('is_archived');
            $table->text('search_text')->nullable()->after('download_count');
            $table->json('metadata')->nullable()->after('search_text');
            $table->string('thumbnail_path')->nullable()->after('path');

            $table->index(['project_id', 'category']);
            $table->index(['link_type', 'link_id']);
        });

        Schema::table('document_folders', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('organization_id')->constrained()->cascadeOnDelete();
            $table->string('category', 50)->nullable()->after('slug');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            $table->boolean('is_current')->default(false)->after('version_number');
            $table->string('original_filename')->nullable()->after('path');
            $table->string('mime_type', 100)->nullable()->after('original_filename');
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->json('markup_data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('action', ['uploaded', 'viewed', 'downloaded', 'version_added', 'restored', 'archived', 'deleted', 'restored_from_trash', 'commented', 'approved']);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('project_document_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->enum('checklist_type', ['net_metering', 'handover', 'engineering', 'custom'])->default('net_metering');
            $table->string('item_code', 50);
            $table->string('item_label');
            $table->boolean('is_required')->default(true);
            $table->enum('status', ['missing', 'uploaded', 'submitted', 'approved', 'rejected', 'expired'])->default('missing');
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expiry_date')->nullable();
            $table->date('submitted_at')->nullable();
            $table->date('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'checklist_type', 'item_code']);
        });

        Schema::create('project_media_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->enum('album_type', ['site_progress', 'drone', 'thermal', 'before_after', 'general'])->default('general');
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('captured_date')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('project_media_album_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_media_album_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('caption')->nullable();
            $table->enum('comparison_role', ['before', 'after', 'none'])->default('none');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('category', 50)->nullable();
            $table->foreignId('project_stage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('link_type', 100)->nullable();
            $table->unsignedBigInteger('link_id')->nullable();
            $table->timestamps();
            $table->unique('document_id');
            $table->index(['project_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_documents');
        Schema::dropIfExists('project_media_album_items');
        Schema::dropIfExists('project_media_albums');
        Schema::dropIfExists('project_document_checklists');
        Schema::dropIfExists('document_activity_logs');
        Schema::dropIfExists('document_comments');
        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropColumn(['is_current', 'original_filename', 'mime_type']);
        });
        Schema::table('document_folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('category');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('project_stage_id');
            $table->dropColumn([
                'category', 'drawing_status', 'revision_label', 'link_type', 'link_id',
                'is_archived', 'download_count', 'search_text', 'metadata', 'thumbnail_path',
            ]);
        });
    }
};
