<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HospitalityPresentation
{
    public const ROOM_PREVIEWS = ['sample-deluxe-room', 'sample-family-suite'];

    public static function photo(string $slot): ?array
    {
        $record = self::visuals()->get($slot);
        if (! $record?->image) {
            return null;
        }

        return self::fromRecord($record);
    }

    private static function visuals(): Collection
    {
        return request()->attributes->get('hospitality.visuals') ?? tap(
            DB::table('accommodation_catalog')->where('kind', 'visual')->where('published', true)->get()->keyBy('slug'),
            fn ($records) => request()->attributes->set('hospitality.visuals', $records)
        );
    }

    private static function fromRecord(\stdClass $record): array
    {
        $data = AccommodationBooking::decode($record->data);

        return ['image' => $record->image, 'alt' => $data['photo_alt'] ?? '', 'credit' => $data['photo_credit'] ?? null];
    }

    public static function journeys(): array
    {
        $records = DB::table('accommodation_catalog')->where('kind', 'journey')->orderBy('id')->get();
        if ($records->isEmpty()) {
            return config('hospitality.packages');
        }

        return $records->where('published', true)->mapWithKeys(function ($record): array {
            $data = AccommodationBooking::decode($record->data);

            return [$record->slug => [
                'name' => $record->name, 'intro' => $record->description,
                'tagline' => $data['tagline'] ?? '', 'audience' => $data['audience'] ?? '',
                'price' => $data['display_rate'] ?? 'On quotation', 'duration' => $data['duration'] ?? 'Flexible',
                'included' => $data['included'] ?? '', 'excluded' => $data['excluded'] ?? '',
                'programme' => collect(preg_split('/\R/', $data['programme_text'] ?? ''))
                    ->filter(fn (string $line): bool => str_contains($line, '|'))
                    ->mapWithKeys(function (string $line): array {
                        [$label, $detail] = array_map('trim', explode('|', $line, 2));

                        return [$label => $detail];
                    })->all(),
                'photo' => self::fromRecord($record),
            ]];
        })->all();
    }

    public static function transport(): array
    {
        $records = DB::table('accommodation_catalog')->where('kind', 'quote-transfer')->orderBy('id')->get();
        if ($records->isEmpty()) {
            return config('hospitality.transfer_services');
        }

        return $records->where('published', true)->mapWithKeys(function ($record): array {
            $data = AccommodationBooking::decode($record->data);

            return [$record->slug => [$record->name, $record->description, $data['action_label'] ?? 'Request a quotation', self::fromRecord($record)]];
        })->all();
    }

    public static function menu(): array
    {
        $stored = DB::table('accommodation_catalog')->where('kind', 'menu')->orderBy('id')->get()
            ->filter(fn ($record) => ! empty(AccommodationBooking::decode($record->data)['menu_item']));
        if ($stored->isEmpty()) {
            return collect(config('hospitality-menu'))->map(fn (array $dishes) => array_map(
                fn (array $dish) => ['name' => $dish[0], 'price' => $dish[1], 'description' => $dish[2], 'advance' => $dish[3] ?? false, 'image' => null, 'alt' => '', 'credit' => null],
                $dishes
            ))->all();
        }

        return $stored->where('published', true)->map(function ($record): array {
            $data = AccommodationBooking::decode($record->data);

            return [
                'category' => $data['category'] ?? 'From our kitchen', 'name' => $record->name,
                'price' => $data['prices']['UGX'] ?? null, 'description' => $record->description,
                'advance' => $data['advance_order'] ?? false, 'image' => $record->image,
                'alt' => $data['photo_alt'] ?? '', 'credit' => $data['photo_credit'] ?? null,
            ];
        })->groupBy('category')->map->values()->all();
    }

    public static function menuPhotoSlot(string $category): string
    {
        return 'menu-'.Str::slug($category);
    }

    public static function sample(string $slug): bool
    {
        return in_array($slug, self::ROOM_PREVIEWS, true);
    }

    public static function indexableRoom(string $slug): bool
    {
        return ! self::sample($slug) && ! str_starts_with($slug, 'test-');
    }
}
