<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_visitors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestamp('last_seen')->index();
        });
        Schema::create('visitor_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('visitor_id')->index();
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen')->index();
            $table->date('day')->index();
            $table->boolean('returning');
            $table->string('country', 2)->nullable();
            $table->string('browser', 24);
            $table->string('platform', 24);
            $table->string('device', 16);
            $table->string('source', 24);
            $table->string('referrer', 253)->nullable();
            $table->json('campaign')->nullable();
            $table->string('landing', 191);
            $table->string('exit', 191);
            $table->unsignedInteger('views')->default(0);
        });
        Schema::create('visitor_page_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('visitor_session_id')->constrained()->cascadeOnDelete();
            $table->timestamp('viewed_at')->index();
            $table->date('day')->index();
            $table->string('path', 191);
        });
        Schema::create('visitor_notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visitor_session_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->timestamp('created_at')->index();
            $table->timestamp('read_at')->nullable();
            $table->string('delivery', 16)->nullable();
            $table->unique(['visitor_session_id', 'kind']);
        });
        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('staff_id')->nullable()->index();
            $table->string('action', 100);
            $table->string('resource', 100)->nullable();
            $table->timestamp('created_at')->index();
        });
        Schema::table('content_entries', function (Blueprint $table): void {
            $table->softDeletes();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_sticky')->default(false);
            $table->json('display_options')->nullable();
            $table->json('author_ids')->nullable();
        });
        Schema::create('post_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->json('snapshot');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_revisions');
        Schema::table('content_entries', function (Blueprint $table): void {
            $table->dropColumn(['deleted_at', 'is_featured', 'is_sticky', 'display_options', 'author_ids']);
        });
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('visitor_notification_logs');
        Schema::dropIfExists('visitor_page_views');
        Schema::dropIfExists('visitor_sessions');
        Schema::dropIfExists('analytics_visitors');
    }
};
