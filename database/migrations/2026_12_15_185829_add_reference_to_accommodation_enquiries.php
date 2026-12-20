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
        Schema::table('accommodation_enquiries', function (Blueprint $table) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->string('enquiry_reference', 28)->nullable()->unique();
            });

            DB::table('contact_messages')->where('channel', 'accommodation')->whereNull('enquiry_reference')
                ->select('id')->chunkById(100, function ($messages): void {
                    foreach ($messages as $message) {
                        DB::table('contact_messages')->where('id', $message->id)->whereNull('enquiry_reference')
                            ->update(['enquiry_reference' => 'ENQ-'.strtoupper(bin2hex(random_bytes(12)))]);
                    }
                });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accommodation_enquiries', function (Blueprint $table) {
            Schema::table('contact_messages', function (Blueprint $table): void {
                $table->dropUnique(['enquiry_reference']);
                $table->dropColumn('enquiry_reference');
            });
        });
    }
};
