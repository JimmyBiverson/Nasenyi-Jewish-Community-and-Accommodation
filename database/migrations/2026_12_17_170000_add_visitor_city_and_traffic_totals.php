<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('visitor_sessions','city')) {
            Schema::table('visitor_sessions', fn (Blueprint $table) => $table->string('city', 100)->nullable());
        }
        if (! Schema::hasTable('visitor_traffic_totals')) {
            Schema::create('visitor_traffic_totals', function (Blueprint $table): void {
                $table->id();
                $table->dateTime('hour');
                $table->char('country',2);
                $table->string('city',100);
                $table->unsignedBigInteger('requests')->default(0);
                $table->unique(['hour','country','city']);
            });
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('visitor_traffic_totals');
        if (Schema::hasColumn('visitor_sessions','city')) {
            Schema::table('visitor_sessions', fn (Blueprint $table) => $table->dropColumn('city'));
        }
    }
};
