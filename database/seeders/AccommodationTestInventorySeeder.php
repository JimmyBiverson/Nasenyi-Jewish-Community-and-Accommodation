<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AccommodationTestInventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (DB::connection()->getDatabaseName() !== 'nasenyi' && ! app()->environment('testing')) {
            throw new RuntimeException('Select the nasenyi database before adding the test rooms.');
        }

        $types = [
            'test-garden-room' => ['Test Garden Room', 'Garden', 2, 2200, 85000, 'deluxe-room', ['Complimentary Wi-Fi', 'Private bathroom'], ['TEST-G01']],
            'test-twin-room' => ['Test Twin Room', 'Twin', 2, 3200, 120000, 'deluxe-room', ['Complimentary Wi-Fi', 'Hot and cold water'], ['TEST-T01', 'TEST-T02']],
            'test-family-suite' => ['Test Family Suite', 'Family', 4, 4800, 180000, 'family-suite', ['Complimentary Wi-Fi', 'Private bathroom', 'Comfortable bedding'], ['TEST-F01']],
        ];

        DB::transaction(function () use ($types): void {
            $now = now();
            foreach ($types as $slug => [$name, $category, $capacity, $usd, $ugx, $photo, $amenities, $units]) {
                DB::table('accommodation_room_types')->insertOrIgnore([
                    'slug' => $slug, 'name' => $name, 'category' => $category, 'capacity' => $capacity,
                    'description' => 'Test inventory for trying room searches and reservations. The photo is illustrative.',
                    'prices' => json_encode(['USD' => $usd, 'UGX' => $ugx], JSON_THROW_ON_ERROR),
                    'amenities' => json_encode($amenities, JSON_THROW_ON_ERROR),
                    'images' => json_encode(['/media/hospitality/'.$photo.'.webp'], JSON_THROW_ON_ERROR),
                    'published' => true, 'featured' => $slug === 'test-garden-room', 'created_at' => $now, 'updated_at' => $now,
                ]);
                $type = DB::table('accommodation_room_types')->where('slug', $slug)->firstOrFail();
                foreach ($units as $label) {
                    DB::table('accommodation_rooms')->insertOrIgnore([
                        'room_type_id' => $type->id, 'label' => $label, 'status' => 'ready', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        });
    }
}
