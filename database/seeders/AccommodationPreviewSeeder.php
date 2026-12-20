<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccommodationPreviewSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing') && DB::connection()->getDriverName() === 'sqlite'
            && str_contains((string) DB::connection()->getDatabaseName(), 'nasenyi-accommodation-preview'), 403);

        SiteSetting::updateOrCreate(['key' => 'accommodation'], ['value' => json_encode([
            'currency' => 'USD', 'pay_on_arrival' => true, 'notice_email' => false,
            'hero_intro' => 'Preview the room search, booking flow, airport transfer options and meals in this development database.',
            'hero_images' => ['/media/community/hero-dji0916.webp', '/media/headers/community.webp'],
            'amenities' => ['Community visits', 'Stay planning', 'Meals by reservation'],
            'policy' => 'Demonstration reservations can be amended or cancelled in the staff dashboard.',
            'privacy' => 'This is an isolated development preview. Use sample contact details.',
        ], JSON_THROW_ON_ERROR)]);
        $now = now();
        foreach (['garden' => 'Garden room', 'family' => 'Family room', 'group' => 'Group room'] as $slug => $name) {
            $type = DB::table('accommodation_room_types')->insertGetId([
                'slug' => 'preview-'.$slug, 'name' => 'Preview '.$name, 'category' => ucfirst($slug), 'capacity' => $slug === 'garden' ? 2 : 6,
                'description' => 'Demonstration room for testing availability, quoting and booking in the isolated preview.',
                'beds' => 'Preview configuration', 'amenities' => json_encode(['Stay planning', 'Guest support']),
                'prices' => json_encode(['USD' => 6000, 'UGX' => 200000]), 'featured' => true, 'published' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ([1, 2, 3] as $number) {
                DB::table('accommodation_rooms')->insert(['room_type_id' => $type, 'label' => strtoupper($slug).'-'.$number, 'status' => 'ready', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach ([
            ['transfer', 'preview-transfer', 'Preview airport transfer', ['prices' => ['USD' => 4500, 'UGX' => 150000], 'airport' => 'Entebbe International Airport', 'destination' => 'Nasenyi', 'capacity' => 6, 'luggage' => 6, 'slot_minutes' => 120]],
            ['meal', 'preview-meals', 'Preview meal plan', ['prices' => ['USD' => 1800, 'UGX' => 65000], 'capacity' => 25, 'time' => '17:00', 'category' => 'Meal package']],
            ['package', 'preview-package', 'Preview hospitality package', ['discount_bps' => 500]],
            ['faq', 'preview-faq', 'How are reservations confirmed?', []],
        ] as [$kind,$slug,$name,$options]) {
            DB::table('accommodation_catalog')->insert(['kind' => $kind, 'slug' => $slug, 'name' => $name, 'description' => 'Illustrative data for the isolated preview.',
                'published' => true, 'data' => json_encode($options), 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
