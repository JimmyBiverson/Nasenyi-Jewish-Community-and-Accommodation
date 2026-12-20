<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 160)->unique();
            $table->string('kind', 24);
            $table->unsignedBigInteger('record_id');
            $table->string('label', 160);
            $table->string('delivery', 20)->default('pending');
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();
            $table->index(['delivery', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_alerts');
    }
};
