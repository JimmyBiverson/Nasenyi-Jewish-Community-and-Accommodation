<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Services\AccommodationBooking;
use App\Services\AccommodationDocument;
use App\Services\AccommodationPayments;
use App\Services\AccommodationPolicy;
use App\Services\HospitalityPresentation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use stdClass;
use Throwable;

class AccommodationController
{
    private const ROOM_FILTERS = [
        'check_in', 'check_out', 'adults', 'children', 'rooms', 'currency', 'room_type_id',
        'category', 'amenity', 'min_price', 'max_price', 'sort', 'view',
    ];

    public function __construct(private AccommodationBooking $bookings, private AccommodationPayments $payments) {}

    public function home(): View
    {
        $featured = $this->bookings->roomTypesAvailableNow()->orderByDesc('featured')->orderBy('name')->limit(9)->get();
        if ($featured->isEmpty() && ! DB::table('accommodation_rooms')->exists()) {
            $featured = $this->bookings->rooms()->whereIn('slug', HospitalityPresentation::ROOM_PREVIEWS)->orderBy('name')->get();
        }

        return view('accommodation.home', [
            'featured' => $featured,
            'collections' => collect(['transfer', 'meal', 'package', 'gallery', 'testimonial', 'experience', 'faq'])->mapWithKeys(
                fn (string $kind) => [$kind => $this->bookings->catalog($kind)->orderBy('id')->limit(12)->get()]
            ),
            'search' => $this->searchDefaults(),
        ]);
    }

    public function rooms(Request $request): Response|RedirectResponse
    {
        if (array_diff(array_keys($request->query()), ['page']) !== []) {
            $legacyFilters = Arr::only($request->query(), self::ROOM_FILTERS);

            return $legacyFilters === [] ? to_route('accommodation.rooms') : $this->saveRoomSearch($request, $legacyFilters);
        }
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($page === false) {
            return to_route('accommodation.rooms');
        }
        $preferences = $this->roomSearchPreferences($request);
        $dated = isset($preferences['check_in'], $preferences['check_out']);
        $search = $preferences + $this->searchDefaults();
        $nights = $dated ? $this->bookings->nights($search['check_in'], $search['check_out']) : [];
        $currency = $search['currency'];
        $multiplier = 10 ** Donation::CURRENCY_DECIMALS[$currency];
        $minimum = isset($search['min_price']) ? (int) round($search['min_price'] * $multiplier) : 0;
        $maximum = isset($search['max_price']) ? (int) round($search['max_price'] * $multiplier) : PHP_INT_MAX;
        $roomTypes = $dated ? $this->bookings->availableRoomTypes($nights) : $this->bookings->roomTypesAvailableNow();
        $available = $roomTypes->whereNotIn('slug', HospitalityPresentation::ROOM_PREVIEWS)->orderByDesc('featured')->orderBy('name')
            ->when($search['room_type_id'] ?? null, fn ($query, $type) => $query->where('id', $type))
            ->when($search['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($search['amenity'] ?? null, fn ($query, $amenity) => $query->whereJsonContains('amenities', $amenity))
            ->get()->filter(function (stdClass $room) use ($currency, $search, $nights, $minimum, $maximum): bool {
                $price = AccommodationBooking::decode($room->prices)[$currency] ?? null;
                $unitCount = $nights === []
                    ? $this->bookings->unitsAvailableNow()->where('room.room_type_id', $room->id)->count()
                    : $this->bookings->units($room->id, $nights)->count();
                if ($price === null || $unitCount < $search['rooms']
                    || $room->capacity * $search['rooms'] < $search['adults'] + $search['children']) {
                    return false;
                }
                if ($nights !== []) {
                    if (! $this->bookings->canStay($room, $search, $nights)) {
                        return false;
                    }
                    $rates = $this->bookings->nightlyRates($room, $nights, $currency);
                    $price = intdiv(array_sum($rates), count($nights));
                }
                $room->display_price = $price;

                return $price >= $minimum && $price <= $maximum;
            });
        $available = match ($search['sort'] ?? null) {
            'price_low' => $available->sortBy('display_price'), 'price_high' => $available->sortByDesc('display_price'), default => $available,
        };
        $lastPage = max(1, (int) ceil($available->count() / 9));
        if ($page > $lastPage) {
            return to_route('accommodation.rooms', $lastPage > 1 ? ['page' => $lastPage] : []);
        }
        $roomPage = new LengthAwarePaginator($available->forPage($page, 9)->values(), $available->count(), 9, $page, ['path' => $request->url()]);
        $catalog = $this->bookings->rooms()->whereNotIn('slug', HospitalityPresentation::ROOM_PREVIEWS)->get(['category', 'amenities']);

        return response()->view('accommodation.rooms', [
            'search' => $search, 'dated' => $dated, 'rooms' => $roomPage,
            'featured' => ($search['sort'] ?? 'featured') === 'featured' ? $available->where('featured', true)->take(9) : collect(),
            'categories' => $catalog->pluck('category')->filter()->unique()->sort()->values(),
            'amenities' => $catalog->pluck('amenities')->flatMap(fn ($json) => AccommodationBooking::decode($json))->unique()->sort()->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function filterRooms(Request $request): RedirectResponse
    {
        $input = $request->only(self::ROOM_FILTERS);
        if ($request->filled('price_currency') && ($input['currency'] ?? null) !== $request->input('price_currency')) {
            unset($input['min_price'], $input['max_price']);
        }

        return $this->saveRoomSearch($request, $input);
    }

    public function resetRoomSearch(Request $request): RedirectResponse
    {
        $request->session()->forget('accommodation.room_search');

        return to_route('accommodation.rooms', status: 303);
    }

    private function roomSearchPreferences(Request $request): array
    {
        $filters = $request->session()->get('accommodation.room_search', []);
        if (isset($filters['check_in']) && $filters['check_in'] < CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString()) {
            unset($filters['check_in'], $filters['check_out']);
            $request->session()->put('accommodation.room_search', $filters);
        }

        return $filters;
    }

    private function saveRoomSearch(Request $request, array $input): RedirectResponse
    {
        $currency = $input['currency'] ?? $this->searchDefaults()['currency'];
        $precision = $currency === 'UGX' ? 0 : 2;
        $priceRules = ['nullable', 'numeric', 'decimal:0,'.$precision, 'min:0', 'max:999999999'];
        $rules = Arr::only($this->stayRules(false), ['check_in', 'check_out', 'adults', 'children', 'rooms', 'currency', 'room_type_id']) + [
            'category' => ['nullable', 'string', 'max:100'], 'amenity' => ['nullable', 'string', 'max:100'],
            'min_price' => $priceRules,
            'max_price' => [...$priceRules, Rule::when(filled($input['min_price'] ?? null), ['gte:min_price'])],
            'sort' => ['nullable', 'in:price_low,price_high,featured'], 'view' => ['nullable', 'in:list,grid'],
        ];

        try {
            $filters = array_filter(validator($input, $rules)->validate(), fn ($value) => $value !== null && $value !== '');
            $party = $filters + $this->searchDefaults();
            if (isset($filters['check_in'], $filters['check_out'])) {
                $this->bookings->nights($filters['check_in'], $filters['check_out']);
            }
            if ($party['rooms'] > $party['adults']) {
                throw ValidationException::withMessages(['rooms' => 'Include at least one adult for each room.']);
            }
        } catch (ValidationException $exception) {
            $old = array_filter(Arr::only($input, array_keys($rules)), is_scalar(...));

            return to_route('accommodation.rooms', status: 303)->withErrors($exception->errors())->withInput($old);
        }

        $request->session()->put('accommodation.room_search', $filters);

        return to_route('accommodation.rooms', status: 303);
    }

    public function room(Request $request, string $slug): View
    {
        $room = $this->bookings->rooms()->where('slug', $slug)->firstOrFail();
        $preferences = Arr::only($this->roomSearchPreferences($request), ['check_in', 'check_out', 'adults', 'children', 'rooms', 'currency']);
        $search = $request->validate($this->stayRules(false)) + $preferences + $this->searchDefaults();
        $calendarStart = CarbonImmutable::today(AccommodationBooking::ZONE);
        $month = $request->query('month');
        if (is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month)) {
            $calendarStart = AccommodationBooking::date($month.'-01');
        }
        $first = $calendarStart->startOfMonth();
        $calendar = [];
        $active = DB::table('accommodation_nights as allocation')
            ->join('accommodation_rooms as room', 'room.id', '=', 'allocation.room_id')
            ->leftJoin('accommodation_bookings as booking', 'booking.id', '=', 'allocation.booking_id')
            ->where('room.room_type_id', $room->id)->whereIn('room.status', ['ready', 'cleaning'])
            ->whereBetween('allocation.night', [$first->toDateString(), $first->endOfMonth()->toDateString()])
            ->where(fn ($query) => $query->whereNull('allocation.booking_id')
                ->orWhere(fn ($active) => $active->whereIn('booking.status', AccommodationBooking::ACTIVE)
                    ->where(fn ($hold) => $hold->whereNull('booking.expires_at')->orWhere('booking.expires_at', '>', now()))))
            ->groupBy('allocation.night')->selectRaw('allocation.night, count(*) as count')->pluck('count', 'night');
        $capacity = DB::table('accommodation_rooms')->where('room_type_id', $room->id)->whereIn('status', ['ready', 'cleaning'])->count();
        for ($i = 1; $i <= $first->daysInMonth; $i++) {
            $day = $first->setDay($i);
            $calendar[$i] = $day->gte(CarbonImmutable::today(AccommodationBooking::ZONE)->addDays($room->advance_days))
                && $capacity > ($active[$day->toDateString()] ?? 0);
        }

        return view('accommodation.room', [
            'room' => $room, 'search' => ['room_type_id' => $room->id] + $search, 'calendar' => $calendar, 'month' => $first,
            'related' => $this->bookings->roomTypesAvailableNow()
                ->where('id', '<>', $room->id)->orderByDesc('featured')->limit(6)->get(),
            'rates' => DB::table('accommodation_rates')->where('room_type_id', $room->id)->where('ends_on', '>=', $first->toDateString())->orderBy('starts_on')->get(),
        ]);
    }

    public function page(Request $request, string $page): View
    {
        if ($page === 'policies') {
            $settings = AccommodationBooking::settings();

            return view('accommodation.policies', ['terms' => AccommodationPolicy::current($settings), 'settings' => $settings]);
        }
        [$title, $kind] = match ($page) {
            'airport-transfers' => ['Airport Pickup & Transfers', 'transfer'], 'kosher-meals' => ['Kosher Meals', 'meal'],
            'packages' => ['Hospitality Packages', 'package'], 'gallery' => ['Nasenyi in Pictures', 'gallery'],
            'policies' => ['Booking Policies', null], 'faqs' => ['Frequently Asked Questions', 'faq'],
        };

        $category = $request->query('category');
        $category = in_array($category, config('hospitality.gallery_categories'), true) ? $category : null;
        $items = $kind ? $this->bookings->catalog($kind)->orderBy('id')->get() : collect();
        if ($kind === 'gallery' && $category !== null) {
            $items = $items->filter(fn (stdClass $item): bool => strcasecmp((string) (AccommodationBooking::decode($item->data)['category'] ?? ''), $category) === 0);
        }

        return view('accommodation.page', [
            'page' => $page, 'title' => $title, 'kind' => $kind, 'category' => $category,
            'items' => $items,
            'highlights' => in_array($kind, ['transfer', 'meal'], true) ? $this->bookings->catalog($kind === 'transfer' ? 'vehicle' : 'menu')->orderBy('id')->get() : collect(),
        ]);
    }

    public function journey(string $slug): View
    {
        $journey = HospitalityPresentation::journeys()[$slug] ?? abort(404);

        return view('accommodation.journey', compact('slug', 'journey'));
    }

    public function package(string $slug): View
    {
        return view('accommodation.package', ['package' => $this->bookings->catalog('package')->where('slug', $slug)->firstOrFail()]);
    }

    public function booking(Request $request): Response
    {
        $step = min(3, max(1, $request->integer('step', 1)));
        $draft = $request->session()->get('accommodation.checkout', []);
        if ($step > 1 && ! isset($draft['stay'])) {
            $step = 1;
        }
        if ($step === 3 && ! isset($draft['guest'])) {
            $step = 2;
        }
        $stay = $draft['stay'] ?? $request->only(['kind', 'room_type_id', 'package_id', 'check_in', 'check_out', 'currency', 'adults', 'children', 'rooms', 'service_date', 'service_time']) + $this->searchDefaults();
        $kind = $stay['kind'] ?? 'room';
        $package = filled($stay['package_id'] ?? null) ? $this->bookings->catalog('package')->where('id', $stay['package_id'])->first() : null;
        $rooms = collect();
        if ($kind === 'room' && $step === 1) {
            $dates = validator($stay, [
                'check_in' => ['required', 'date_format:Y-m-d'], 'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            ]);
            if ($dates->passes()) {
                try {
                    $nights = $this->bookings->nights($stay['check_in'], $stay['check_out']);
                    $rooms = $this->bookings->availableRoomTypes($nights)->orderBy('name')->get()
                        ->reject(fn (stdClass $room): bool => HospitalityPresentation::sample($room->slug));
                } catch (ValidationException) {
                    // Visitors can choose a valid stay from the availability search.
                }
            }
        }

        return $this->privateView('accommodation.booking', [
            'step' => $step, 'stay' => $stay, 'kind' => $kind, 'guest' => $draft['guest'] ?? [],
            'extras' => ($draft['extras'] ?? []) + $request->only(['meal_id', 'transfer_id']),
            'rooms' => $rooms,
            'meals' => $this->bookings->catalog('meal')->orderBy('name')->get(),
            'transfers' => $this->bookings->catalog('transfer')->orderBy('name')->get(),
            'vehicles' => $this->bookings->catalog('vehicle')->orderBy('name')->get(),
            'package' => $package, 'settings' => AccommodationBooking::settings(),
        ]);
    }

    public function advance(Request $request): RedirectResponse
    {
        $step = (int) $request->validate(['step' => ['required', 'integer', 'between:1,3']])['step'];
        $draft = $request->session()->get('accommodation.checkout', []);
        if ($step === 1) {
            $input = $request->validate(['kind' => ['required', 'in:room,meal,transfer']] + $this->stayRules(true));
            $draft['stay'] = $input;
            unset($draft['extras'], $draft['review']);
            if ($input['kind'] === 'room') {
                $type = $this->bookings->rooms()->where('id', $input['room_type_id'])->first();
                $nights = $this->bookings->nights($input['check_in'], $input['check_out']);
                if (! $type || ! $this->bookings->canStay($type, $input, $nights) || $this->bookings->units($type->id, $nights)->count() < $input['rooms']) {
                    throw ValidationException::withMessages(['check_in' => 'This room is unavailable for the selected stay.']);
                }
            }
            $draft['selections'] = $request->validate(['meal_id' => ['nullable', 'integer', 'min:1'], 'transfer_id' => ['nullable', 'integer', 'min:1']]);
        } elseif (! isset($draft['stay'])) {
            return to_route('accommodation.booking');
        } elseif ($step === 2) {
            $draft['guest'] = $request->validate($this->guestRules());
            unset($draft['review']);
        } else {
            if (! isset($draft['guest'])) {
                return to_route('accommodation.booking', ['step' => 2]);
            }
            $extras = $request->validate($this->extraRules());
            $draft['extras'] = $extras;
            $draft['review'] = $this->bookings->quote($draft['stay'], $extras);
        }
        $draft['request_key'] ??= (string) Str::uuid();
        $request->session()->put('accommodation.checkout', $draft);

        return $step === 3 ? to_route('accommodation.review') : to_route('accommodation.booking', ['step' => $step + 1] + ($draft['selections'] ?? []));
    }

    public function review(Request $request): Response|RedirectResponse
    {
        $draft = $request->session()->get('accommodation.checkout', []);
        if (! isset($draft['stay'], $draft['guest'], $draft['extras'])) {
            return to_route('accommodation.booking');
        }
        $settings = AccommodationBooking::settings();
        $draft['review'] = $this->bookings->quote($draft['stay'], $draft['extras']);
        $draft['terms_version'] = AccommodationPolicy::version(AccommodationPolicy::current($settings));
        $request->session()->put('accommodation.checkout', $draft);

        return $this->privateView('accommodation.review', [
            'draft' => $draft, 'settings' => $settings,
            'online' => $this->payments->available($draft['stay']['currency']),
        ]);
    }

    public function reserve(Request $request): RedirectResponse
    {
        $selected = $request->validate(['terms' => ['accepted'], 'payment' => ['required', 'in:online,online_full,arrival,complimentary']]);
        $draft = $request->session()->get('accommodation.checkout', []);
        if (! isset($draft['stay'], $draft['guest'], $draft['extras'], $draft['review'])) {
            $last = $request->session()->get('accommodation.latest');
            $booking = $last ? DB::table('accommodation_bookings')->where('reference', $last)->first() : null;

            return $booking ? redirect()->to(AccommodationBooking::link($booking)) : to_route('accommodation.booking');
        }
        $method = $selected['payment'];
        $online = in_array($method, ['online', 'online_full'], true);
        if (($online && ! $this->payments->available($draft['stay']['currency']))
            || ($method === 'complimentary' && $draft['review']['total_minor'] !== 0)) {
            throw ValidationException::withMessages(['payment' => 'The selected payment option is unavailable.']);
        }

        $terms = AccommodationPolicy::current(AccommodationBooking::settings());
        if (($draft['terms_version'] ?? null) !== AccommodationPolicy::version($terms)
            || $request->input('terms_version') !== $draft['terms_version']) {
            return to_route('accommodation.review')->withErrors(['terms' => 'The booking terms changed. Please review and accept the current version.']);
        }

        $booking = $this->bookings->reserve($draft['stay'], $draft['guest'] + [
            'terms_accepted_at' => now()->toIso8601String(),
            'terms_version' => $draft['terms_version'],
            'terms_snapshot' => $terms,
        ], $draft['extras'], $draft['request_key'], $draft['review'], $method === 'arrival');
        $request->session()->forget('accommodation.checkout');
        $request->session()->put('accommodation.latest', $booking->reference);
        if ($online) {
            try {
                return redirect()->away($this->payments->start($booking, $method === 'online_full' ? 'balance' : 'deposit'));
            } catch (ValidationException $exception) {
                return redirect()->to(AccommodationBooking::link($booking))->withErrors($exception->errors());
            }
        }

        return redirect()->to(AccommodationBooking::link($booking));
    }

    public function confirmation(Request $request, AccommodationDocument $documents): Response
    {
        $this->bookings->expire();
        $booking = $this->signedBooking($request);

        return $this->privateView('accommodation.confirmation', [
            'booking' => $booking, 'details' => AccommodationBooking::guest($booking),
            'quote' => AccommodationBooking::decode($booking->quote), 'online' => $this->payments->available($booking->currency),
            'settings' => AccommodationBooking::settings(),
            'tickets' => $documents->tickets($booking),
            'addOns' => collect(['meal', 'transfer'])->mapWithKeys(fn ($kind) => [$kind => $this->bookings->catalog($kind)->orderBy('name')->get(['id', 'name', 'data'])]),
        ]);
    }

    public function previewAddOn(Request $request): Response
    {
        $booking = $this->signedBooking($request);
        $selection = $request->validate([
            'item_id' => ['required', 'integer', 'min:1'], 'service_date' => ['required', 'date_format:Y-m-d'],
            'transfer_time' => ['nullable', 'date_format:H:i'], 'direction' => ['nullable', 'in:pickup,drop_off'],
            'luggage' => ['nullable', 'integer', 'between:0,60'], 'flight' => ['nullable', 'string', 'max:20'],
        ]);
        $quote = $this->bookings->additionalQuote($booking, $selection);
        $key = (string) Str::uuid();
        $request->session()->put('accommodation.additional', ['key' => $key, 'reference' => $booking->reference, 'selection' => $selection, 'total' => $quote['total_minor']]);

        return $this->privateView('accommodation.add-on', ['booking' => $booking, 'key' => $key, 'quote' => $quote]);
    }

    public function addOn(Request $request): RedirectResponse
    {
        $booking = $this->signedBooking($request);
        $data = $request->validate(['key' => ['required', 'uuid']]);
        $preview = $request->session()->get('accommodation.additional');
        if (! $preview || $preview['reference'] !== $booking->reference || $preview['key'] !== $data['key']) {
            return redirect()->to(AccommodationBooking::link($booking))->withErrors(['service' => 'Review the new service before confirming it.']);
        }
        try {
            $this->bookings->addService($booking->id, $preview['selection'], $preview['total']);
        } catch (ValidationException $exception) {
            return redirect()->to(AccommodationBooking::link($booking))->withErrors($exception->errors());
        }
        $request->session()->forget('accommodation.additional');

        return redirect()->to(AccommodationBooking::link($booking))->with('status', 'Service added to your reservation.');
    }

    public function pay(Request $request): RedirectResponse
    {
        $booking = $this->signedBooking($request);
        $data = $request->validate(['portion' => ['required', 'in:deposit,balance']]);

        return redirect()->away($this->payments->start($booking, $data['portion']));
    }

    public function callback(Request $request): RedirectResponse
    {
        $booking = $this->verify($request);
        if ($booking && $request->session()->get('accommodation.latest') === $booking->reference) {
            return redirect()->to(AccommodationBooking::link($booking));
        }

        return to_route('accommodation.manage')->with('status', 'Use the secure link from your booking email to review the reservation.');
    }

    public function ipn(Request $request): JsonResponse
    {
        $booking = $this->verify($request);

        return response()->json([
            'orderNotificationType' => 'IPNCHANGE',
            'orderTrackingId' => $request->string('OrderTrackingId')->limit(36, '')->toString(),
            'orderMerchantReference' => $request->string('OrderMerchantReference')->limit(50, '')->toString(),
            'status' => $booking ? 200 : 503,
        ], $booking ? 200 : 503);
    }

    private function verify(Request $request): ?stdClass
    {
        try {
            return $this->payments->verify(
                $request->string('OrderMerchantReference')->limit(50, '')->toString(),
                $request->string('OrderTrackingId')->limit(36, '')->toString(),
            );
        } catch (Throwable) {
            return null;
        }
    }

    public function policyDocument(AccommodationDocument $documents): Response
    {
        return $documents->policy(AccommodationPolicy::current(AccommodationBooking::settings()));
    }

    public function privacy(): View
    {
        return view('accommodation.privacy', ['settings' => AccommodationBooking::settings()]);
    }

    public function manage(): Response
    {
        return $this->privateView('accommodation.manage', []);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:44'], 'email' => ['required', 'email', 'max:254']]);
        $booking = DB::table('accommodation_bookings')->where('reference', Str::upper(trim($data['reference'])))
            ->where('guest_email_key', AccommodationBooking::emailKey($data['email']))->first();
        if ($booking) {
            $this->bookings->notice($booking->id, 'booking_link', (string) intdiv(now()->timestamp, 300));
        }

        return back()->with('status', 'If the email and reference match, we will send a secure booking link.');
    }

    public function requestChange(Request $request): RedirectResponse
    {
        $booking = $this->signedBooking($request);
        $data = $request->validate(['kind' => ['required', 'in:amendment,cancellation,services,refund'], 'details' => ['required', 'string', 'max:1500']]);
        abort_unless($data['kind'] === 'refund' ? $booking->paid_minor > 0 : in_array($booking->status, AccommodationBooking::ACTIVE, true), 409);
        $id = DB::table('accommodation_requests')->insertGetId([
            'booking_id' => $booking->id, 'kind' => $data['kind'],
            'details' => Crypt::encryptString($data['details']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->bookings->notice($booking->id, 'change_requested', (string) $id);

        return redirect()->to(AccommodationBooking::link($booking))->with('status', 'Your request was sent to the accommodation team.');
    }

    public function document(Request $request, string $document, AccommodationDocument $documents): Response
    {
        $booking = $this->signedBooking($request);
        if ($document === 'terms') {
            $terms = AccommodationBooking::guest($booking)['terms_snapshot'] ?? null;
            abort_if($terms === null, 404);

            return $documents->policy($terms);
        }

        return $documents->download($booking, $document);
    }

    public function ticket(Request $request, string $ticket, AccommodationDocument $documents): Response
    {
        return $documents->ticket($this->signedBooking($request), $ticket);
    }

    private function signedBooking(Request $request): stdClass
    {
        return DB::table('accommodation_bookings')->where('reference', $request->string('reference')->limit(44, '')->toString())->firstOrFail();
    }

    private function privateView(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function searchDefaults(): array
    {
        $today = CarbonImmutable::today(AccommodationBooking::ZONE);

        return ['check_in' => $today->addDay()->toDateString(), 'check_out' => $today->addDays(2)->toDateString(),
            'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => AccommodationBooking::settings()['currency']];
    }

    private function stayRules(bool $booking): array
    {
        $today = CarbonImmutable::today(AccommodationBooking::ZONE)->toDateString();

        return [
            'check_in' => [$booking ? 'required_if:kind,room' : 'required_with:check_out', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'check_out' => [$booking ? 'required_if:kind,room' : 'required_with:check_in', 'nullable', 'date_format:Y-m-d', 'after:check_in'],
            'room_type_id' => ['required_if:kind,room', 'nullable', 'integer', 'min:1'],
            'package_id' => ['nullable', 'integer', 'min:1'],
            'adults' => [$booking ? 'required' : 'sometimes', 'integer', 'between:1,60'],
            'children' => ['nullable', 'integer', 'between:0,30'],
            'rooms' => ['required_if:kind,room', 'nullable', 'integer', 'between:1,12'],
            'currency' => [$booking ? 'required' : 'sometimes', Rule::in(array_keys(Donation::CURRENCY_DECIMALS))],
            'service_date' => ['required_if:kind,transfer,meal', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'service_time' => ['required_if:kind,transfer', 'nullable', 'date_format:H:i'],
        ];
    }

    private function guestRules(): array
    {
        return ['name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:254'],
            'phone' => ['required', 'string', AccommodationBooking::PHONE_RULE], 'country' => ['nullable', 'string', 'max:100'],
            'arrival' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:1500'],
            'dietary' => ['nullable', 'string', 'max:600']];
    }

    private function extraRules(): array
    {
        return ['meal_id' => ['nullable', 'integer', 'min:1'], 'transfer_id' => ['nullable', 'integer', 'min:1'],
            'transfer_date' => ['nullable', 'date_format:Y-m-d'], 'transfer_time' => ['nullable', 'date_format:H:i'],
            'direction' => ['nullable', 'in:pickup,drop_off,return'], 'return_date' => ['required_if:direction,return', 'nullable', 'date_format:Y-m-d'],
            'return_time' => ['required_if:direction,return', 'nullable', 'date_format:H:i'], 'luggage' => ['nullable', 'integer', 'between:0,60'],
            'vehicle_preference' => ['nullable', 'integer', 'min:1', Rule::exists('accommodation_catalog', 'id')->where('kind', 'vehicle')->where('published', true)],
            'flight' => ['nullable', 'string', 'max:20'], 'airline' => ['nullable', 'string', 'max:100'],
            'pickup' => ['nullable', 'string', 'max:150'], 'destination' => ['nullable', 'string', 'max:150'],
            'promo' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/D']];
    }
}
