<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->string('channel', 24)->default('website');
            $table->string('phone', 40)->nullable();
            $table->index(['channel', 'id']);
        });
        DB::table('contact_messages')->whereIn('id', DB::table('website_alerts')->where('kind', 'quotation')->select('record_id'))
            ->update(['channel' => 'accommodation']);

        Schema::create('contact_replies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('contact_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('delivery', 16)->default('pending');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_replies');
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropIndex(['channel', 'id']);
            $table->dropColumn(['channel', 'phone']);
        });
    }
};
