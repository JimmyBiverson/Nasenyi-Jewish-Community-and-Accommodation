<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accommodation_room_types', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->string('name', 150);
            $table->text('description');
            $table->string('category', 100)->nullable()->index();
            $table->string('beds', 100)->nullable();
            $table->unsignedSmallInteger('size')->nullable();
            $table->unsignedTinyInteger('capacity');
            $table->unsignedTinyInteger('min_nights')->default(1);
            $table->unsignedTinyInteger('max_nights')->default(30);
            $table->unsignedTinyInteger('advance_days')->default(0);
            $table->json('prices');
            $table->json('amenities')->nullable();
            $table->json('images')->nullable();
            $table->boolean('featured')->default(false);
            $table->boolean('published')->default(false)->index();
            $table->timestamps();
        });
        Schema::create('accommodation_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_type_id')->constrained('accommodation_room_types')->restrictOnDelete();
            $table->string('label', 100)->unique();
            $table->string('status', 24)->default('ready')->index();
            $table->timestamps();
        });
        Schema::create('accommodation_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_type_id')->constrained('accommodation_room_types')->restrictOnDelete();
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('weekends_only')->default(false);
            $table->unsignedTinyInteger('priority')->default(0);
            $table->json('prices');
            $table->index(['room_type_id', 'starts_on', 'ends_on']);
        });
        Schema::create('accommodation_catalog', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24);
            $table->string('slug', 150);
            $table->string('name', 150);
            $table->text('description');
            $table->string('image', 2048)->nullable();
            $table->boolean('published')->default(false);
            $table->json('data');
            $table->unique(['kind', 'slug']);
            $table->index(['kind', 'published']);
            $table->timestamps();
        });
        Schema::create('accommodation_bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 44)->unique();
            $table->uuid('request_key')->unique();
            $table->string('kind', 20);
            $table->string('status', 24)->index();
            $table->string('payment_status', 24)->default('unpaid');
            $table->date('check_in')->nullable()->index();
            $table->date('check_out')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->unsignedTinyInteger('adults');
            $table->unsignedTinyInteger('children')->default(0);
            $table->char('currency', 3);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('deposit_minor');
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->string('guest_email_key', 64)->index();
            $table->text('guest');
            $table->json('quote');
            $table->timestamps();
        });
        Schema::create('accommodation_nights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained('accommodation_rooms')->restrictOnDelete();
            $table->date('night')->index();
            $table->foreignId('booking_id')->nullable()->constrained('accommodation_bookings')->cascadeOnDelete();
            $table->string('reason', 140)->nullable();
            $table->unique(['room_id', 'night']);
        });
        Schema::create('accommodation_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('accommodation_bookings')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('accommodation_catalog')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('status', 24)->default('requested');
            $table->date('service_date')->index();
            $table->timestamp('slot_start')->nullable();
            $table->timestamp('slot_end')->nullable();
            $table->unsignedSmallInteger('quantity');
            $table->foreignId('vehicle_id')->nullable()->constrained('accommodation_catalog')->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('accommodation_catalog')->restrictOnDelete();
            $table->text('details')->nullable();
            $table->index(['item_id', 'service_date']);
            $table->index(['vehicle_id', 'slot_start', 'slot_end'], 'ac_vehicle_slots');
            $table->index(['driver_id', 'slot_start', 'slot_end'], 'ac_driver_slots');
        });
        Schema::create('accommodation_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('accommodation_bookings')->restrictOnDelete();
            $table->string('reference', 50)->unique();
            $table->uuid('tracking_id')->nullable()->unique();
            $table->string('method', 24);
            $table->string('status', 24)->index();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->text('checkout_url')->nullable();
            $table->string('confirmation', 150)->nullable();
            $table->timestamps();
        });
        Schema::create('accommodation_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('accommodation_bookings')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('status', 24)->default('open')->index();
            $table->text('details');
            $table->timestamps();
        });
        Schema::create('accommodation_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('accommodation_bookings')->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('event_key', 100)->unique();
            $table->string('delivery', 20)->default('pending')->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('accommodation_staff', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 24);
            $table->primary(['user_id', 'permission']);
        });
    }

    public function down(): void
    {
        foreach (['staff', 'notices', 'requests', 'payments', 'orders', 'nights', 'bookings', 'catalog', 'rates', 'rooms', 'room_types'] as $table) {
            Schema::dropIfExists('accommodation_'.$table);
        }
    }
};
