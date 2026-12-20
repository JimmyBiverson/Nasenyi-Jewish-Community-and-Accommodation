<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContactMessage;
use App\Models\Donation;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AccommodationBooking;
use App\Services\AccommodationDocument;
use App\Services\AccommodationPayments;
use App\Services\ContactReplies;
use App\Services\WebsiteAlerts;
use App\Support\AccommodationAccess;
use App\Support\ContentHtml;
use App\Support\ImageUpload;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccommodationController
{
    public const SECTIONS = [
        'bookings' => ['Reservations', ['manager', 'reception', 'finance']],
        'guests' => ['Guests', ['manager', 'reception']],
        'rooms' => ['Room types', ['manager', 'content']],
        'inventory' => ['Room inventory', ['manager', 'reception', 'housekeeping']],
        'rates' => ['Seasonal rates', ['manager']],
        'transfers' => ['Transfer schedule', ['manager', 'transport']],
        'meal-orders' => ['Kitchen schedule', ['manager', 'meals']],
        'finance' => ['Finance', ['manager', 'finance']],
        'settings' => ['Accommodation settings', ['manager', 'content']],
        'staff' => ['Staff permissions', []],
    ];

    public function __construct(private AccommodationBooking $bookings, private AccommodationPayments $payments) {}

    private function allow(Request $request, string ...$permissions): void
    {
        abort_unless(AccommodationAccess::can($request->user(), ...$permissions), 403);
    }

    public static function menu(?User $user): array
    {
        $grants = AccommodationAccess::grants($user);
        $sections = collect(self::SECTIONS)->filter(fn ($section, $name) => $name === 'staff'
            ? $user?->role === 'admin' : (bool) array_intersect($grants, $section[1]))->map(fn ($entry) => $entry[0]);
        foreach (AccommodationBooking::CATALOG as $kind => $label) {
            if (array_intersect($grants, self::catalogPermissions($kind))) {
                $sections->put($kind, $label);
            }
        }

        return $sections->all();
    }

    private static function catalogPermissions(string $kind): array
    {
        return match ($kind) {
            'transfer', 'quote-transfer', 'vehicle', 'driver' => ['manager', 'transport'],
            'meal', 'menu' => ['manager', 'meals'],
            'promo' => ['manager'],
            default => ['manager', 'content'],
        };
    }

    public function dashboard(Request $request): View
    {
        $this->allow($request);
        $this->bookings->expire();
        $now = CarbonImmutable::today(AccommodationBooking::ZONE);
        $today = $now->toDateString();
        $month = $request->string('month')->toString();
        $first = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month) ? AccommodationBooking::date($month.'-01') : $now->startOfMonth();
        $inventory = DB::table('accommodation_rooms')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $operational = (int) ($inventory['ready'] ?? 0) + (int) ($inventory['cleaning'] ?? 0);
        $bookings = DB::table('accommodation_bookings');
        $occupied = DB::table('accommodation_nights as n')->join('accommodation_bookings as b', 'b.id', '=', 'n.booking_id')
            ->whereNotIn('b.status', ['expired', 'cancelled', 'no_show']);
        $occupancy = (clone $occupied)->whereBetween('n.night', [$first->toDateString(), $first->endOfMonth()->toDateString()])
            ->selectRaw('n.night, count(*) as total')->groupBy('n.night')->pluck('total', 'night');
        $occupiedToday = $this->bookings->allocationsInUseNow()->whereNotNull('allocation.booking_id')->distinct()->count('allocation.room_id');
        $schedule = fn (string $kind) => $this->bookings->activeOrders()->where('service.kind', $kind)->where('service.service_date', '>=', $today);
        $counts = [
            'Reservations' => (clone $bookings)->count(),
            'Confirmed' => (clone $bookings)->where('status', 'confirmed')->count(),
            'Pending' => (clone $bookings)->whereIn('status', ['pending', 'awaiting_payment'])->count(),
            'Available rooms' => $this->bookings->unitsAvailableNow()->count(),
            'Occupancy (%)' => $operational > 0 ? (int) round(100 * $occupiedToday / $operational) : 0,
            'Arrivals today' => (clone $bookings)->where('check_in', $today)->whereIn('status', ['confirmed', 'checked_in'])->count(),
            'Departures today' => (clone $bookings)->where('check_out', $today)->whereIn('status', ['confirmed', 'checked_in', 'checked_out'])->count(),
            'Cancelled' => (clone $bookings)->where('status', 'cancelled')->count(),
            'Upcoming transfers' => $schedule('transfer')->count(),
            'Upcoming meal orders' => $schedule('meal')->count(),
        ];
        $rows = fn (string $kind) => $schedule($kind)->join('accommodation_catalog as item', 'item.id', '=', 'service.item_id')
            ->orderBy('service.service_date')->limit(5)->get(['service.service_date', 'service.quantity', 'service.status', 'item.name']);
        $displayFinance = AccommodationAccess::can($request->user(), 'manager', 'finance');

        return view('admin.accommodation.dashboard', [
            'counts' => $counts, 'inventory' => $inventory, 'occupancy' => $occupancy, 'operational' => $operational, 'occupiedToday' => $occupiedToday,
            'first' => $first, 'dates' => array_map(fn ($index) => $first->setDay($index), range(1, $first->daysInMonth)),
            'summary' => $displayFinance ? (clone $bookings)->whereNotIn('status', ['cancelled', 'expired', 'no_show'])
                ->selectRaw('currency, sum(paid_minor) as paid, sum(case when total_minor > paid_minor then total_minor - paid_minor else 0 end) as outstanding')
                ->groupBy('currency')->get() : collect(),
            'recent' => AccommodationAccess::can($request->user(), 'manager', 'reception', 'finance')
                ? (clone $bookings)->latest('id')->limit(7)->get(['id', 'reference', 'kind', 'status', 'check_in', 'check_out']) : collect(),
            'transfers' => AccommodationAccess::can($request->user(), 'manager', 'transport') ? $rows('transfer') : collect(),
            'meals' => AccommodationAccess::can($request->user(), 'manager', 'meals') ? $rows('meal') : collect(),
            'activity' => DB::table('accommodation_notices')->latest('id')->limit(6)->get(['event', 'created_at']),
            'accommodationAlerts' => AccommodationAccess::can($request->user(), 'manager', 'reception')
                ? WebsiteAlerts::recent(5, WebsiteAlerts::ACCOMMODATION_KINDS) : collect(),
            'categories' => DB::table('accommodation_room_types')->orderBy('name')->limit(9)->get(['name', 'category', 'images', 'capacity']),
        ]);
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $now = now();
        DB::transaction(function () use ($now): void {
            DB::table('website_alerts')->whereIn('kind', WebsiteAlerts::ACCOMMODATION_KINDS)->whereNull('read_at')->update(['read_at' => $now]);
            ContactMessage::where('channel', ContactMessage::ACCOMMODATION)->whereNull('read_at')->update(['read_at' => $now]);
            DB::table('accommodation_notices')->whereNull('read_at')->update(['read_at' => $now]);
        });

        return to_route('admin.accommodation.dashboard')->with('status', 'Accommodation notifications marked as read.');
    }

    public function retryNotificationEmail(Request $request, int $alert): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        WebsiteAlerts::retry($alert, WebsiteAlerts::ACCOMMODATION_KINDS);

        return to_route('admin.accommodation.dashboard')->with('status', 'Retry requested for this notification.');
    }

    public function section(Request $request, string $section): View
    {
        $menu = self::menu($request->user());
        abort_unless(isset(self::SECTIONS[$section]) || isset(AccommodationBooking::CATALOG[$section]), 404);
        abort_unless(isset($menu[$section]), 403);
        $catalog = isset(AccommodationBooking::CATALOG[$section]);
        $search = $request->string('q')->trim()->limit(80, '')->toString();
        $state = $request->string('status')->trim()->limit(24, '')->toString();
        $query = match ($section) {
            'bookings','guests' => DB::table('accommodation_bookings')->latest('id')
                ->when($search, fn (Builder $query) => $query->where('reference', strtoupper($search))),
            'rooms' => DB::table('accommodation_room_types')->orderBy('name')->when($search, fn (Builder $query) => $query->whereLike('name', '%'.$search.'%')),
            'inventory' => DB::table('accommodation_rooms')->orderBy('label'),
            'rates' => DB::table('accommodation_rates')->latest('starts_on'),
            'transfers','meal-orders' => DB::table('accommodation_orders')->where('kind', $section === 'transfers' ? 'transfer' : 'meal')->latest('service_date'),
            'finance' => DB::table('accommodation_payments')->latest('id'),
            'settings','staff' => null,
            default => DB::table('accommodation_catalog')->where('kind', $section)->orderBy('name')->when($search, fn (Builder $query) => $query->whereLike('name', '%'.$search.'%')),
        };
        if ($query && $state && in_array($section, ['bookings', 'transfers', 'meal-orders', 'finance'], true)) {
            $query->where('status', $state);
        }
        $editing = $query && $request->integer('edit') && ($catalog || in_array($section, ['rooms', 'inventory', 'rates'], true))
            ? (clone $query)->where('id', $request->integer('edit'))->firstOrFail() : null;

        $rows = $query?->paginate(20)->withQueryString();
        $roomUse = $section === 'inventory'
            ? $this->bookings->allocationsInUseNow()
                ->whereIn('allocation.room_id', $rows->pluck('id'))
                ->orderByDesc('allocation.night')
                ->get(['allocation.room_id', 'allocation.booking_id', 'booking.reference', 'booking.status', 'booking.check_out'])->keyBy('room_id')
            : collect();

        return view('admin.accommodation.section', [
            'section' => $section, 'title' => $menu[$section], 'search' => $search, 'state' => $state, 'editing' => $editing,
            'rows' => $rows, 'roomUse' => $roomUse, 'catalog' => $catalog, 'settings' => AccommodationBooking::settings(),
            'roomTypes' => DB::table('accommodation_room_types')->orderBy('name')->pluck('name', 'id'),
            'vehicles' => $this->bookings->catalog('vehicle')->orderBy('name')->pluck('name', 'id'),
            'drivers' => $this->bookings->catalog('driver')->orderBy('name')->pluck('name', 'id'),
            'items' => DB::table('accommodation_catalog')->whereIn('kind', ['meal', 'transfer'])->orderBy('name')->get(['id', 'name', 'kind']),
            'users' => $section === 'staff' ? User::orderBy('name')->limit(250)->get(['id', 'name', 'email', 'role']) : collect(),
            'grants' => $section === 'staff' ? DB::table('accommodation_staff')->get()->groupBy('user_id') : collect(),
        ]);
    }

    public function save(Request $request, string $section): RedirectResponse
    {
        if (isset(AccommodationBooking::CATALOG[$section])) {
            $this->allow($request, ...self::catalogPermissions($section));
            $this->saveCatalog($request, $section);
        } else {
            match ($section) {
                'rooms' => $this->saveRoom($request),
                'inventory' => $this->saveInventory($request),
                'rates' => $this->saveRate($request),
                default => abort(404),
            };
        }

        return to_route('admin.accommodation.section', $section)->with('status', 'Accommodation record saved.');
    }

    private function saveRoom(Request $request): void
    {
        $this->allow($request, 'manager', 'content');
        $data = $request->validate($this->namedRules() + [
            'category' => ['nullable', 'string', 'max:100'], 'beds' => ['nullable', 'string', 'max:100'], 'size' => ['nullable', 'integer', 'between:1,4000'],
            'capacity' => ['required', 'integer', 'between:1,60'], 'min_nights' => ['required', 'integer', 'between:1,60'],
            'max_nights' => ['required', 'integer', 'between:1,60', 'gte:min_nights'], 'advance_days' => ['required', 'integer', 'between:0,180'],
            'amenities' => ['nullable', 'string', 'max:2000'], 'images' => ['nullable', 'string', 'max:14000'], 'photo' => ImageUpload::rules('photo'),
        ] + $this->priceRules());
        $id = (int) ($data['id'] ?? 0);
        $prices = $this->prices($data);
        if ($request->boolean('published') && $prices === []) {
            throw ValidationException::withMessages(['price_usd' => 'Set at least one real nightly rate before publishing.']);
        }
        $request->validate(['slug' => [Rule::unique('accommodation_room_types', 'slug')->ignore($id)]]);
        $images = $this->imageList($data['images'] ?? null);
        if ($path = $this->uploaded($request)) {
            $images[] = $path;
        }
        $this->persist('accommodation_room_types', $id, Arr::only($data, ['name', 'slug', 'description', 'category', 'beds', 'size', 'capacity', 'min_nights', 'max_nights', 'advance_days']) + [
            'amenities' => json_encode($this->lines($data['amenities'] ?? null), JSON_THROW_ON_ERROR),
            'prices' => json_encode($prices, JSON_THROW_ON_ERROR), 'images' => json_encode($images, JSON_THROW_ON_ERROR),
            'published' => $request->boolean('published'), 'featured' => $request->boolean('featured'),
        ]);
    }

    private function saveInventory(Request $request): void
    {
        $this->allow($request, 'manager', 'housekeeping');
        $data = $request->validate(['id' => ['nullable', 'integer', 'min:1'], 'room_type_id' => ['required', 'integer', 'exists:accommodation_room_types,id'],
            'label' => ['required', 'string', 'max:100', Rule::unique('accommodation_rooms', 'label')->ignore($request->integer('id'))],
            'status' => ['required', Rule::in(AccommodationBooking::ROOM_STATES)]]);
        $id = (int) ($data['id'] ?? 0);
        DB::transaction(function () use ($request, $data, $id): void {
            $existing = $id ? DB::table('accommodation_rooms')->where('id', $id)->firstOrFail() : null;
            DB::table('accommodation_room_types')->whereIn('id', array_filter([$existing?->room_type_id, $data['room_type_id']]))
                ->orderBy('id')->lockForUpdate()->get();
            if (! AccommodationAccess::can($request->user(), 'manager')) {
                abort_unless($existing && in_array($data['status'], ['ready', 'cleaning'], true), 403);
                DB::table('accommodation_rooms')->where('id', $id)->update(['status' => $data['status'], 'updated_at' => now()]);

                return;
            }
            if ($existing && (in_array($data['status'], ['maintenance', 'out_of_service'], true) || $existing->room_type_id != $data['room_type_id'])
                && DB::table('accommodation_nights')->where('room_id', $id)->whereNotNull('booking_id')
                    ->where('night', '>=', CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString())->exists()) {
                throw ValidationException::withMessages(['status' => 'This room has upcoming allocations. Reassign or cancel those before blocking it.']);
            }
            $this->persist('accommodation_rooms', $id, Arr::except($data, ['id']));
        }, 3);
    }

    private function saveRate(Request $request): void
    {
        $this->allow($request, 'manager');
        $data = $request->validate(['id' => ['nullable', 'integer', 'min:1'], 'room_type_id' => ['required', 'integer', 'exists:accommodation_room_types,id'],
            'name' => ['required', 'string', 'max:100'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'priority' => ['required', 'integer', 'between:0,99'],
        ] + $this->priceRules());
        $prices = $this->prices($data);
        if ($prices === []) {
            throw ValidationException::withMessages(['price_usd' => 'Enter a seasonal rate in at least one currency.']);
        }
        DB::transaction(function () use ($request, $data, $prices): void {
            $id = (int) ($data['id'] ?? 0);
            $old = $id ? DB::table('accommodation_rates')->where('id', $id)->firstOrFail() : null;
            DB::table('accommodation_room_types')->whereIn('id', array_filter([$old?->room_type_id, $data['room_type_id']]))
                ->orderBy('id')->lockForUpdate()->get();
            $this->persist('accommodation_rates', $id, Arr::except($data, ['id', 'price_usd', 'price_ugx']) + [
                'weekends_only' => $request->boolean('weekends_only'), 'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
            ], false);
        }, 3);
    }

    private function saveCatalog(Request $request, string $kind): void
    {
        $data = $request->validate($this->namedRules() + [
            'image' => ['nullable', 'string', 'max:2048'], 'photo' => ImageUpload::rules('photo'),
            'capacity' => ['nullable', 'integer', 'between:1,500'], 'luggage' => ['nullable', 'integer', 'between:0,80'],
            'airport' => ['nullable', 'string', 'max:100'], 'destination' => ['nullable', 'string', 'max:140'],
            'slot_minutes' => ['nullable', 'integer', 'between:15,720'], 'concurrent' => ['nullable', 'integer', 'between:1,20'],
            'time' => ['nullable', 'date_format:H:i'], 'lead_hours' => ['nullable', 'integer', 'between:0,336'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'weekdays' => ['nullable', 'array', 'max:7'], 'weekdays.*' => ['integer', 'between:1,7'], 'schedule' => ['nullable', 'string', 'max:700'],
            'category' => ['nullable', 'string', 'max:100'], 'diet' => ['nullable', 'string', 'max:500'],
            'photo_alt' => ['nullable', 'string', 'max:200'], 'photo_credit' => ['nullable', 'url:https', 'max:2048'],
            'menu_item' => ['nullable', 'boolean'], 'advance_order' => ['nullable', 'boolean'],
            'action_label' => ['nullable', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:150'], 'audience' => ['nullable', 'string', 'max:100'],
            'duration' => ['nullable', 'string', 'max:140'], 'display_rate' => ['nullable', 'string', 'max:80'],
            'included' => ['nullable', 'string', 'max:2200'], 'excluded' => ['nullable', 'string', 'max:2200'],
            'programme_text' => ['nullable', 'string', 'max:6000'],
            'video_url' => ['nullable', 'url:https', 'max:2048', Rule::requiredIf($kind === 'gallery' && $request->input('category') === 'Videos' && $request->boolean('published'))],
            'room_type_id' => ['nullable', 'integer', 'exists:accommodation_room_types,id'],
            'meal_id' => ['nullable', 'integer', Rule::exists('accommodation_catalog', 'id')->where('kind', 'meal')],
            'transfer_id' => ['nullable', 'integer', Rule::exists('accommodation_catalog', 'id')->where('kind', 'transfer')],
            'discount_bps' => ['nullable', 'integer', 'between:0,10000'],
        ] + $this->priceRules());
        $id = (int) ($data['id'] ?? 0);
        if ($id) {
            DB::table('accommodation_catalog')->where('kind', $kind)->where('id', $id)->firstOrFail();
        }
        $request->validate(['slug' => [Rule::unique('accommodation_catalog', 'slug')->where('kind', $kind)->ignore($id)]]);
        $prices = $this->prices($data);
        if ($request->boolean('published') && in_array($kind, ['transfer', 'meal'], true) && ($prices === [] || ! isset($data['capacity']))) {
            throw ValidationException::withMessages(['price_usd' => 'Set a real price and capacity before publishing this service.']);
        }
        if (filled($data['image'] ?? null) && ! ContentHtml::safeUrl($data['image'])) {
            throw ValidationException::withMessages(['image' => 'Use an image URL or a public image path on this site.']);
        }
        if ($kind === 'menu' && $request->boolean('menu_item') && $request->boolean('published')
            && (blank($data['category'] ?? null) || ! isset($prices['UGX']))) {
            throw ValidationException::withMessages(['price_ugx' => 'Set the menu section and UGX price for a published menu item.']);
        }
        $options = Arr::except($data, ['id', 'name', 'slug', 'description', 'image', 'photo', 'price_ugx', 'price_usd']);
        if ($kind === 'menu') {
            $options['menu_item'] = $request->boolean('menu_item');
            $options['advance_order'] = $request->boolean('advance_order');
        }
        if ($kind !== 'gallery') {
            unset($options['video_url']);
        }
        $options['weekdays'] = array_map('intval', $options['weekdays'] ?? []);
        $this->persist('accommodation_catalog', $id, Arr::only($data, ['name', 'slug', 'description']) + [
            'kind' => $kind, 'image' => $this->uploaded($request) ?? ($data['image'] ?? null),
            'published' => $request->boolean('published'), 'data' => json_encode($options + ['prices' => $prices], JSON_THROW_ON_ERROR),
        ]);
    }

    private function namedRules(): array
    {
        return ['id' => ['nullable', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'], 'description' => ['required', 'string', 'max:16000']];
    }

    private function priceRules(): array
    {
        return ['price_usd' => ['nullable', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'], 'price_ugx' => ['nullable', 'regex:/^\d{1,9}$/D']];
    }

    private function prices(array $data): array
    {
        return array_filter(['UGX' => Donation::minorUnits($data['price_ugx'] ?? '', 'UGX'),
            'USD' => Donation::minorUnits($data['price_usd'] ?? '', 'USD')], fn ($amount) => $amount !== null);
    }

    private function lines(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $value ?? ''))));
    }

    private function imageList(?string $value): array
    {
        $images = $this->lines($value);
        if (count($images) > 20 || count(array_filter($images, fn ($path) => strlen($path) <= 2048 && ContentHtml::safeUrl($path))) !== count($images)) {
            throw ValidationException::withMessages(['images' => 'Enter up to 20 safe image addresses, one per line.']);
        }

        return $images;
    }

    private function uploaded(Request $request): ?string
    {
        if (! $request->hasFile('photo')) {
            return null;
        }
        $path = ImageUpload::store($request->file('photo'), 'content');
        if (! $path) {
            throw ValidationException::withMessages(['photo' => 'The uploaded image could not be stored.']);
        }

        return '/storage/'.$path;
    }

    private function persist(string $table, int $id, array $data, bool $timestamp = true): void
    {
        if ($timestamp) {
            $data['updated_at'] = now();
        }
        if ($id) {
            DB::table($table)->where('id', $id)->firstOrFail();
            DB::table($table)->where('id', $id)->update($data);
        } else {
            DB::table($table)->insert($data + ($timestamp ? ['created_at' => now()] : []));
        }
    }

    public function block(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $data = $request->validate(['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d', 'after:start'],
            'reason' => ['nullable', 'string', 'max:140'], 'action' => ['required', 'in:block,release']]);
        $nights = $this->bookings->nights($data['start'], $data['end']);
        $this->bookings->expire();
        try {
            DB::transaction(function () use ($id, $nights, $data): void {
                $room = DB::table('accommodation_rooms')->where('id', $id)->firstOrFail();
                DB::table('accommodation_room_types')->where('id', $room->room_type_id)->lockForUpdate()->firstOrFail();
                if ($data['action'] === 'release') {
                    DB::table('accommodation_nights')->where('room_id', $id)->whereNull('booking_id')->whereIn('night', $nights)->delete();
                } else {
                    DB::table('accommodation_nights')->insert(array_map(fn ($night) => [
                        'room_id' => $id, 'night' => $night, 'reason' => $data['reason'] ?? 'Staff block',
                    ], $nights));
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['start' => 'One or more nights already have a booking or block.']);
        }

        return back()->with('status', 'Room block updated.');
    }

    public function booking(Request $request, int $id): View
    {
        $this->allow($request, 'manager', 'reception', 'finance');
        $this->bookings->expire();
        $booking = DB::table('accommodation_bookings')->where('id', $id)->firstOrFail();
        $reception = AccommodationAccess::can($request->user(), 'manager', 'reception');
        $finance = AccommodationAccess::can($request->user(), 'manager', 'finance');

        return view('admin.accommodation.booking', [
            'booking' => $booking, 'reception' => $reception, 'finance' => $finance,
            'guest' => $reception ? AccommodationBooking::guest($booking) : [], 'quote' => AccommodationBooking::decode($booking->quote),
            'replies' => $reception ? ContactReplies::history(['accommodation_booking_id' => $id]) : collect(),
            'payments' => $finance ? DB::table('accommodation_payments')->where('booking_id', $id)->latest('id')->get() : collect(),
            'requests' => $reception ? DB::table('accommodation_requests')->where('booking_id', $id)->latest('id')->get() : collect(),
            'rooms' => DB::table('accommodation_nights as n')->join('accommodation_rooms as r', 'r.id', '=', 'n.room_id')
                ->where('n.booking_id', $id)->distinct()->pluck('r.label'),
        ]);
    }

    public function createBooking(Request $request): View
    {
        $this->allow($request, 'manager', 'reception');

        $kind = $request->validate(['kind' => ['nullable', 'in:room,meal,transfer']])['kind'] ?? 'room';

        return view('admin.accommodation.create-booking', [
            'kind' => $kind, 'key' => (string) Str::uuid(),
            'items' => ($kind === 'room' ? $this->bookings->rooms() : $this->bookings->catalog($kind))->orderBy('name')->get(),
        ]);
    }

    public function storeBooking(Request $request): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $kind = $request->validate(['kind' => ['sometimes', 'required', 'in:room,meal,transfer']])['kind'] ?? 'room';
        $today = CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString();
        $rules = match ($kind) {
            'room' => [
                'room_type_id' => ['required', 'integer', 'min:1'],
                'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
                'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
                'rooms' => ['required', 'integer', 'between:1,12'],
            ],
            'transfer' => [
                'service_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
                'service_time' => ['required', 'date_format:H:i'],
                'transfer_id' => ['required', 'integer', 'min:1'],
                'direction' => ['required', 'in:pickup,drop_off'],
                'flight' => ['nullable', 'string', 'max:20'],
                'luggage' => ['nullable', 'integer', 'between:0,60'],
            ],
            'meal' => ['service_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today], 'meal_id' => ['required', 'integer', 'min:1']],
        };
        $data = $request->validate($rules + [
            'key' => ['required', 'uuid'],
            'adults' => ['required', 'integer', 'between:1,60'], 'children' => ['required', 'integer', 'between:0,30'],
            'currency' => ['required', 'in:UGX,USD'], 'name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:254'],
            'phone' => ['required', 'string', AccommodationBooking::PHONE_RULE], 'notes' => ['nullable', 'string', 'max:1500'],
        ]);
        $booking = $this->bookings->reserve($data + ['kind' => $kind], Arr::only($data, ['name', 'email', 'phone', 'notes']),
            Arr::only($data, ['transfer_id', 'meal_id', 'direction', 'flight', 'luggage']), $data['key'], []);

        return to_route('admin.accommodation.booking', $booking->id)->with('status', 'Reservation created.');
    }

    public function replyToBooking(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $booking = DB::table('accommodation_bookings')->where('id', $id)->firstOrFail();
        abort_unless(filter_var(AccommodationBooking::guest($booking)['email'] ?? null, FILTER_VALIDATE_EMAIL), 409);
        ContactReplies::submit($request, ['accommodation_booking_id' => $id]);

        return to_route('admin.accommodation.booking', $id)->with('status', 'Reply queued for delivery.');
    }

    public function bookingStatus(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $data = $request->validate([
            'status' => ['required', 'in:confirmed,checked_in,checked_out,completed,cancelled,no_show'],
            'written_balance_agreement' => ['sometimes', 'accepted'],
        ]);
        $state = $data['status'];
        $staffId = $request->user()->id;
        $this->bookings->expire();
        DB::transaction(function () use ($id, $state, $data, $staffId): void {
            $booking = DB::table('accommodation_bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($booking->status === $state) {
                return;
            }
            $allowed = match ($booking->status) {
                'pending','awaiting_payment' => ['confirmed', 'cancelled'], 'confirmed' => ['checked_in', 'cancelled', 'no_show', 'completed'],
                'checked_in' => ['checked_out'],'checked_out' => ['completed'],default => [],
            };
            $quote = AccommodationBooking::decode($booking->quote);
            $standardStay = $booking->kind === 'room' && isset($quote['balance_due_at']);
            $depositRequired = $standardStay || ! AccommodationBooking::settings()['pay_on_arrival'];
            if (! in_array($state, $allowed, true) || ($state === 'confirmed' && $booking->paid_minor < $booking->deposit_minor && $depositRequired)
                || ($state === 'checked_in' && ($booking->kind !== 'room' || $booking->check_in > CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString()))
                || ($state === 'completed' && $booking->kind === 'room' && $booking->status !== 'checked_out')) {
                throw ValidationException::withMessages(['status' => 'This status change is unavailable for the current reservation.']);
            }
            $updates = ['status' => $state, 'expires_at' => null, 'updated_at' => now()];
            if ($state === 'checked_in' && $standardStay && $booking->paid_minor < $booking->total_minor) {
                if (! isset($data['written_balance_agreement'])) {
                    throw ValidationException::withMessages(['status' => 'Record the outstanding payment or confirm the guest has a written agreement before check-in.']);
                }
                $quote['written_balance_agreement'] = ['verified_at' => now()->toIso8601String(), 'verified_by' => $staffId];
                $updates['quote'] = json_encode($quote, JSON_THROW_ON_ERROR);
            }
            DB::table('accommodation_bookings')->where('id', $id)->update($updates);
            if (in_array($state, ['cancelled', 'no_show', 'checked_out'], true)) {
                DB::table('accommodation_nights')->where('booking_id', $id)
                    ->when($state === 'checked_out', fn ($query) => $query->where('night', '>=', CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString()))->delete();
            }
        }, 3);
        $this->bookings->notice($id, $state);

        return back()->with('status', 'Reservation status updated.');
    }

    public function amendStay(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $request->validate(['guest_agreed' => ['accepted']]);
        $data = $request->validate(['check_in' => ['required', 'date_format:Y-m-d'], 'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in']]);
        $this->bookings->expire();
        DB::transaction(function () use ($data, $id): void {
            $record = DB::table('accommodation_bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            $previous = AccommodationBooking::decode($record->quote);
            if ($record->kind !== 'room' || ! in_array($record->status, ['pending', 'awaiting_payment', 'confirmed'], true)
                || $previous['services'] !== [] || $previous['package'] || $previous['promo']) {
                throw ValidationException::withMessages(['check_in' => 'This stay requires manual coordination before it can be rescheduled.']);
            }
            DB::table('accommodation_room_types')->where('id', $previous['room_type_id'])->lockForUpdate()->firstOrFail();
            DB::table('accommodation_nights')->where('booking_id', $id)->delete();
            $quote = $this->bookings->quote($data + ['kind' => 'room', 'room_type_id' => $previous['room_type_id'], 'rooms' => $previous['rooms'],
                'currency' => $record->currency, 'adults' => $record->adults, 'children' => $record->children], [], lock: true);
            if (($record->paid_minor > 0 || DB::table('accommodation_payments')->where('booking_id', $id)->whereIn('status', ['pending', 'submitting', 'submission_review'])->exists())
                && $quote['total_minor'] !== (int) $record->total_minor) {
                throw ValidationException::withMessages(['check_in' => 'Reconcile payment before rescheduling to a different price.']);
            }
            foreach ($quote['room_ids'] as $room) {
                DB::table('accommodation_nights')->insert(array_map(fn ($night) => ['room_id' => $room, 'night' => $night, 'booking_id' => $id], $quote['nights']));
            }
            DB::table('accommodation_bookings')->where('id', $id)->update($data + [
                'total_minor' => $quote['total_minor'], 'deposit_minor' => $quote['deposit_minor'], 'quote' => json_encode($quote, JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
        }, 3);
        $this->bookings->notice($id, 'reservation_rescheduled', substr(hash('sha256', implode(':', $data)), 0, 16));

        return back()->with('status', 'Stay rescheduled.');
    }

    public function recordPayment(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'finance');
        $data = $request->validate(['reference' => ['required', 'regex:/^[A-Za-z0-9-]{4,40}$/D'], 'amount' => ['required', 'string', 'max:15'],
            'method' => ['required', 'in:cash,bank_transfer,mobile_money,refund']]);
        $this->payments->record($id, $data);

        return back()->with('status', 'Offline transaction recorded.');
    }

    public function reconcilePayment(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'finance');
        $data = $request->validate(['reference' => ['required', 'string', 'max:50'], 'tracking' => ['required', 'uuid']]);
        if (! DB::table('accommodation_payments')->where('booking_id', $id)->where('reference', $data['reference'])->exists()
            || ! $this->payments->verify($data['reference'], $data['tracking'])) {
            throw ValidationException::withMessages(['tracking' => 'The payment could not be verified. Check the provider tracking ID.']);
        }

        return back()->with('status', 'Provider status checked.');
    }

    public function resolveRequest(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'manager', 'reception');
        $data = $request->validate(['status' => ['required', 'in:resolved,declined']]);
        $item = DB::table('accommodation_requests')->where('id', $id)->firstOrFail();
        if (DB::table('accommodation_requests')->where('id', $id)->where('status', 'open')->update($data + ['updated_at' => now()])) {
            $this->bookings->notice($item->booking_id, 'request_'.$data['status'], (string) $id);
        }

        return back()->with('status', 'Guest request updated.');
    }

    public function order(Request $request, int $id): RedirectResponse
    {
        $order = DB::table('accommodation_orders')->where('id', $id)->firstOrFail();
        $transfer = $order->kind === 'transfer';
        $this->allow($request, 'manager', $transfer ? 'transport' : 'meals');
        $states = $transfer ? ['requested', 'confirmed', 'driver_assigned', 'on_the_way', 'picked_up', 'completed', 'cancelled']
            : ['requested', 'confirmed', 'in_preparation', 'served', 'cancelled'];
        $data = $request->validate(['status' => ['required', Rule::in($states)],
            'vehicle_id' => ['nullable', 'integer', Rule::exists('accommodation_catalog', 'id')->where('kind', 'vehicle')],
            'driver_id' => ['nullable', 'integer', Rule::exists('accommodation_catalog', 'id')->where('kind', 'driver')]]);
        DB::transaction(function () use ($order, $data, $transfer): void {
            $record = DB::table('accommodation_bookings')->where('id', $order->booking_id)->lockForUpdate()->firstOrFail();
            if (! in_array($record->status, AccommodationBooking::ACTIVE, true) || ($record->expires_at && $record->expires_at <= now()->toDateTimeString())) {
                throw ValidationException::withMessages(['status' => 'This service belongs to an inactive reservation.']);
            }
            if ($transfer) {
                $vehicle = $data['vehicle_id'] ?? null;
                $driver = $data['driver_id'] ?? null;
                if (in_array($data['status'], ['driver_assigned', 'on_the_way', 'picked_up'], true) && (! $vehicle || ! $driver)) {
                    throw ValidationException::withMessages(['driver_id' => 'Assign an available vehicle and driver.']);
                }
                $resources = DB::table('accommodation_catalog')->whereIn('id', array_filter([$vehicle, $driver]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                if ($vehicle) {
                    $options = AccommodationBooking::decode($resources[$vehicle]->data ?? null);
                    $trip = AccommodationBooking::decode($order->details ? Crypt::decryptString($order->details) : null);
                    if ($record->adults + $record->children > ($options['capacity'] ?? 0) || ($trip['luggage'] ?? 0) > ($options['luggage'] ?? 0)) {
                        throw ValidationException::withMessages(['vehicle_id' => 'This vehicle is too small for the passengers or luggage.']);
                    }
                }
                foreach (['vehicle_id' => $vehicle, 'driver_id' => $driver] as $field => $resource) {
                    if ($resource && $this->bookings->activeOrders()->where('service.'.$field, $resource)->where('service.id', '<>', $order->id)
                        ->where('slot_start', '<', $order->slot_end)->where('slot_end', '>', $order->slot_start)->exists()) {
                        throw ValidationException::withMessages([$field => 'This resource has an overlapping trip.']);
                    }
                }
            }
            DB::table('accommodation_orders')->where('id', $order->id)->update($transfer ? $data : Arr::only($data, ['status']));
        }, 3);
        $this->bookings->notice($order->booking_id, $order->kind.'_'.$data['status'], (string) $id);

        return back()->with('status', 'Service order updated.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $this->allow($request, 'manager', 'content');
        $manager = AccommodationAccess::can($request->user(), 'manager');
        $data = $request->validate([
            'hero_title' => ['required', 'string', 'max:150'], 'hero_intro' => ['required', 'string', 'max:1200'],
            'hero_images' => ['nullable', 'string', 'max:14000'], 'cta_heading' => ['required', 'string', 'max:150'], 'cta_image' => ['nullable', 'string', 'max:2048'],
            'policy' => ['nullable', 'string', 'max:14000'], 'privacy' => ['nullable', 'string', 'max:14000'], 'amenities' => ['nullable', 'string', 'max:2000'],
            'contact_email' => ['nullable', 'email', 'max:254'], 'contact_phone' => ['nullable', 'string', 'regex:/^[+0-9() -]{8,26}$/D'],
            'sections' => ['nullable', 'string', 'max:200'], 'carousel_autoplay' => ['nullable', 'integer', 'between:0,15000'],
        ] + ($manager ? [
            'check_in_time' => ['required', 'date_format:H:i'], 'check_out_time' => ['required', 'date_format:H:i'],
            'currency' => ['required', 'in:UGX,USD'], 'hold_minutes' => ['required', 'integer', 'between:5,1440'],
            'tax_bps' => ['required', 'integer', 'between:0,10000'], 'deposit_bps' => ['required', 'integer', 'between:1,10000'],
            'notice_templates' => ['nullable', 'array', 'max:15'], 'notice_templates.*' => ['nullable', 'string', 'max:140'],
            'notice_staff_email' => ['nullable', 'email', 'max:254'],
            'unpaid_guest_retention_days' => ['nullable', 'integer', 'between:0,3650'],
        ] : []));
        if (filled($data['cta_image'] ?? null) && ! ContentHtml::safeUrl($data['cta_image'])) {
            throw ValidationException::withMessages(['cta_image' => 'Use an image URL or a public image path on this site.']);
        }
        $allowed = ['rooms', 'amenities', 'services', 'packages', 'experiences', 'gallery', 'testimonials', 'faq'];
        $data['sections'] = array_values(array_unique(array_intersect(array_map('trim', explode(',', $data['sections'] ?? '')), $allowed)));
        $data['hero_images'] = $this->imageList($data['hero_images'] ?? null);
        $data['amenities'] = $this->lines($data['amenities'] ?? null);
        $data['animations'] = $request->boolean('animations');
        if ($manager) {
            foreach (['online_payments', 'pay_on_arrival', 'notice_email'] as $option) {
                $data[$option] = $request->boolean($option);
            }
        }
        SiteSetting::updateOrCreate(['key' => 'accommodation'], ['value' => json_encode(array_replace(AccommodationBooking::settings(), $data), JSON_THROW_ON_ERROR)]);

        return back()->with('status', 'Accommodation settings saved.');
    }

    public function staff(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'permissions' => ['nullable', 'array'],
            'permissions.*' => ['distinct', Rule::in(array_keys(AccommodationAccess::PERMISSIONS))]]);
        DB::transaction(function () use ($data): void {
            DB::table('users')->where('id', $data['user_id'])->lockForUpdate()->firstOrFail();
            DB::table('accommodation_staff')->where('user_id', $data['user_id'])->delete();
            foreach ($data['permissions'] ?? [] as $permission) {
                DB::table('accommodation_staff')->insert(['user_id' => $data['user_id'], 'permission' => $permission]);
            }
        });

        return back()->with('status', 'Accommodation grants updated.');
    }

    public function document(Request $request, int $id, string $document, AccommodationDocument $documents): Response
    {
        $this->allow($request, 'manager', 'reception', 'finance');

        return $documents->download(DB::table('accommodation_bookings')->where('id', $id)->firstOrFail(), $document);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->allow($request, 'manager', 'finance');

        return response()->streamDownload(function (): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Transaction', 'Reservation', 'Currency', 'Amount in minor units', 'Method', 'Status', 'Recorded'], escape: '');
            $query = DB::table('accommodation_payments as p')->join('accommodation_bookings as b', 'b.id', '=', 'p.booking_id');
            foreach ($query->select(['p.*', 'b.reference as booking_reference'])->lazyById(500, 'p.id', 'id') as $row) {
                fputcsv($file, [$row->reference, $row->booking_reference, $row->currency, $row->amount_minor, $row->method, $row->status, $row->created_at], escape: '');
            }
            fclose($file);
        }, 'nasenyi-accommodation-transactions.csv', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv']);
    }
}
