<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use App\Services\AccommodationBooking;
use App\Services\HospitalityPresentation;
use App\Services\VisitorMetrics;
use App\Services\WebsiteAlerts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HospitalityShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->showcase();
            $this->settings();
        });
    }

    private function showcase(): void
    {
        foreach ([
            'hero-home' => '/media/community/hero-dji0916.webp', 'hero-rooms' => 'deluxe-room',
            'hero-airport-transfers' => 'airport', 'hero-kosher-meals' => 'breakfast',
            'hero-packages' => 'green-retreat', 'hero-gallery' => '/media/headers/gallery.webp',
            'hero-policies' => '/media/community/hero-dji0916.webp', 'hero-privacy' => '/media/community/hero-dji0916.webp',
            'plan-breakfast-only' => 'breakfast', 'plan-half-board' => 'rice-and-vegetables',
            'plan-full-board' => 'fish', 'plan-shabbat-festival-dining' => 'challah',
            'plan-group-dining' => 'salad', 'plan-extended-stays' => 'coffee',
            'menu-friday-evening' => 'challah', 'menu-saturday-lunch' => 'rice-and-vegetables',
        ] as $slug => $photo) {
            $this->catalog('visual', $slug, Str::headline($slug), 'Featured photo for this section.', $photo);
        }

        $categoryPhotos = [
            'Breakfast' => 'breakfast', 'Starters & light bites' => 'salad', 'Ugandan kitchen' => 'rice-and-vegetables',
            'International favourites' => 'fish', 'Desserts' => 'challah', 'Children’s plates' => 'pancakes',
            'Hot drinks' => 'coffee', 'Cold drinks' => 'juice',
        ];
        foreach (config('hospitality-menu') as $category => $dishes) {
            if ($photo = $categoryPhotos[$category]) {
                $this->catalog('visual', HospitalityPresentation::menuPhotoSlot($category), $category.' photo', 'Featured photo for this menu section.', $photo);
            }
            foreach ($dishes as $dish) {
                $this->catalog('menu', Str::slug($category.' '.$dish[0]), $dish[0], $dish[2], null, [
                    'category' => $category, 'menu_item' => true, 'advance_order' => $dish[3] ?? false, 'prices' => ['UGX' => $dish[1]],
                ]);
            }
        }

        $journeyPhotos = [
            'shabbat-weekend' => 'challah', 'jewish-heritage' => '/media/headers/heritage.webp',
            'uganda-discovery' => 'waterfall', 'community-impact' => '/media/community/farming-976ddf0.webp',
            'jewish-festivals' => '/media/community/festival-and-celebrations-e7f99c3.webp',
            'extended-stay' => 'green-retreat', 'custom-journey' => '/media/community/hero-dji0916.webp',
        ];
        foreach (config('hospitality.packages') as $slug => $journey) {
            $programme = collect($journey['programme'])->map(fn ($detail, $label) => "$label | $detail")->implode("\n");
            $this->catalog('journey', $slug, $journey['name'], $journey['intro'], $journeyPhotos[$slug], [
                'tagline' => $journey['tagline'], 'duration' => $journey['duration'], 'audience' => $journey['audience'],
                'display_rate' => $journey['price'], 'included' => $journey['included'], 'excluded' => $journey['excluded'],
                'programme_text' => $programme,
            ]);
        }
        foreach (config('hospitality.transfer_services') as $slug => [$name, $description, $button]) {
            $photo = $slug === 'intercity' ? '/media/community/hero-dji0916.webp' : 'airport';
            $this->catalog('quote-transfer', $slug, $name, $description, $photo, ['action_label' => $button]);
        }

        foreach ([
            ['Deluxe room example', 'Accommodation', 'deluxe-room'], ['Family suite example', 'Accommodation', 'family-suite'],
            ['Breakfast inspiration', 'Dining', 'breakfast'], ['A braided loaf', 'Dining', 'challah'],
            ['Festival and celebrations', 'Jewish Life', '/media/community/festival-and-celebrations-e7f99c3.webp'],
            ['Nasenyi community', 'People & Culture', '/media/headers/community.webp'],
            ['Countryside inspiration', 'Nature', 'waterfall'],
            ['Community farming', 'Community Projects', '/media/community/farming-976ddf0.webp'],
        ] as [$name, $category, $photo]) {
            $this->catalog('gallery', 'showcase-'.Str::slug($name), $name, '', $photo, ['category' => $category]);
        }

        foreach ([
            ['sample-deluxe-room', 'Deluxe Room', 2, 'deluxe-room', 'A welcoming retreat for guests seeking additional comfort, space and privacy during their visit. Suitable for volunteers, researchers, students and religious delegations visiting Nasenyi for longer or even short periods.'],
            ['sample-family-suite', 'Family Suite', 4, 'family-suite', 'A thoughtfully arranged accommodation option for families seeking to relax and enjoy meaningful experiences together.'],
        ] as [$slug, $name, $capacity, $photo, $description]) {
            DB::table('accommodation_room_types')->insertOrIgnore([
                'slug' => $slug, 'name' => $name, 'description' => $description, 'category' => 'Sample room',
                'capacity' => $capacity, 'prices' => json_encode(['USD' => 2200], JSON_THROW_ON_ERROR),
                'amenities' => json_encode(array_slice(config('hospitality.amenities'), 0, 4), JSON_THROW_ON_ERROR),
                'images' => json_encode(['/media/hospitality/'.$photo.'.webp'], JSON_THROW_ON_ERROR),
                'featured' => true, 'published' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function catalog(string $kind, string $slug, string $name, string $description, ?string $photo, array $data = []): void
    {
        $image = $photo;
        if ($photo && ! str_starts_with($photo, '/')) {
            [$alt, $credit] = config('hospitality-photography')[$photo];
            $data += ['photo_alt' => $alt, 'photo_credit' => $credit];
            $image = '/media/hospitality/'.$photo.'.webp';
        }
        DB::table('accommodation_catalog')->insertOrIgnore([
            'kind' => $kind, 'slug' => $slug, 'name' => $name, 'description' => $description, 'image' => $image,
            'data' => json_encode($data, JSON_THROW_ON_ERROR), 'published' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function settings(): void
    {
        $accommodation = AccommodationBooking::settings();
        $accommodation['contact_email'] = WebsiteAlerts::INBOX;
        $accommodation['pay_on_arrival'] = true;
        SiteSetting::updateOrCreate(['key' => 'accommodation'], ['value' => json_encode($accommodation, JSON_THROW_ON_ERROR)]);

        $analytics = VisitorMetrics::settings();
        $analytics['email'] = true;
        $analytics['dashboard'] = true;
        $analytics['frequency'] = 'session';
        $analytics['recipients'] = array_values(array_unique([WebsiteAlerts::INBOX, ...$analytics['recipients']]));
        SiteSetting::updateOrCreate(['key' => 'visitor_analytics'], ['value' => json_encode($analytics, JSON_THROW_ON_ERROR)]);
    }
}
