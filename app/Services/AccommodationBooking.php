<?php

namespace App\Services;

use App\Jobs\SendAccommodationNotice;
use App\Models\Donation;
use App\Models\SiteSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

class AccommodationBooking
{
    public const ZONE = 'Africa/Kampala';

    public const PHONE_RULE = 'regex:/^\+[0-9][0-9 ()-]{7,22}$/D';

    public const ACTIVE = ['pending', 'awaiting_payment', 'confirmed', 'checked_in'];

    public const ROOM_STATES = ['ready', 'cleaning', 'maintenance', 'out_of_service'];

    public const LABELS = ['room' => 'Room stays', 'transfer' => 'Airport transfers', 'meal' => 'Kosher meals'];

    public const CATALOG = [
        'transfer' => 'Transfer routes', 'vehicle' => 'Vehicles', 'driver' => 'Drivers',
        'meal' => 'Meal packages', 'menu' => 'Dining menu', 'package' => 'Bookable bundles',
        'journey' => 'Travel itineraries', 'quote-transfer' => 'Transport quotations',
        'gallery' => 'Gallery', 'visual' => 'Page and package photos', 'testimonial' => 'Testimonials', 'faq' => 'FAQs',
        'experience' => 'Experiences', 'promo' => 'Promotional codes',
    ];

    public static function settings(): array
    {
        return self::decode(SiteSetting::where('key', 'accommodation')->value('value')) + [
            'currency' => 'USD', 'hold_minutes' => 30, 'deposit_bps' => AccommodationPolicy::DEPOSIT_BPS, 'tax_bps' => 0,
            'pay_on_arrival' => false, 'online_payments' => false, 'check_in_time' => '14:00', 'check_out_time' => '11:00',
            'hero_title' => 'Experience Jewish Hospitality in the Heart of Uganda', 'hero_intro' => 'Welcome to Nasenyi Jewish Community, where Jewish heritage, African culture and genuine hospitality come together.',
            'hero_images' => [], 'cta_heading' => 'Plan your stay at Nasenyi', 'cta_image' => '',
            'policy' => '', 'privacy' => '', 'amenities' => config('hospitality.amenities'), 'contact_email' => 'info@nasenyijewishcommunity.or.ug', 'contact_phone' => '',
            'sections' => ['rooms', 'amenities', 'services', 'packages', 'experiences', 'gallery', 'testimonials', 'faq'],
            'animations' => true, 'carousel_autoplay' => 0, 'notice_email' => true, 'notice_templates' => [],
            'notice_staff_email' => '', 'unpaid_guest_retention_days' => 0,
        ];
    }

    public static function decode(mixed $json): array
    {
        return (array) json_decode((string) $json, true);
    }

    public static function money(int $amount, string $currency): string
    {
        $decimals = Donation::CURRENCY_DECIMALS[$currency] ?? 0;

        return $currency.' '.number_format($amount / (10 ** $decimals), $decimals);
    }

    public static function emailKey(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    public static function date(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, self::ZONE)->startOfDay();
    }

    /** @return list<string> */
    public function nights(string $in, string $out, int $max = 60): array
    {
        $arrival = self::date($in);
        $departure = self::date($out);
        $days = (int) $arrival->diffInDays($departure);
        if ($days < 1 || $days > $max) {
            throw ValidationException::withMessages(['check_out' => "Choose a stay between 1 and {$max} nights."]);
        }

        return array_map(fn (int $offset): string => $arrival->addDays($offset)->toDateString(), range(0, $days - 1));
    }

    public function rooms(): Builder
    {
        return DB::table('accommodation_room_types')->where('published', true);
    }

    public function catalog(string $kind): Builder
    {
        return DB::table('accommodation_catalog')->where('kind', $kind)->where('published', true);
    }

    public function units(int $typeId, array $nights): Builder
    {
        return $this->unallocatedUnits($nights)->where('room.room_type_id', $typeId)->orderBy('room.id');
    }

    public function availableRoomTypes(array $nights): Builder
    {
        return $this->rooms()->whereExists($this->unallocatedUnits($nights)->selectRaw('1')
            ->whereColumn('room.room_type_id', 'accommodation_room_types.id'));
    }

    public function roomTypesAvailableNow(): Builder
    {
        return $this->rooms()->whereExists($this->unitsAvailableNow()->selectRaw('1')
            ->whereColumn('room.room_type_id', 'accommodation_room_types.id'));
    }

    public function unitsAvailableNow(): Builder
    {
        return $this->operationalUnits()
            ->whereNotExists($this->allocationsInUseNow()->selectRaw('1')->whereColumn('allocation.room_id', 'room.id'));
    }

    public function allocationsInUseNow(): Builder
    {
        $now = CarbonImmutable::now(self::ZONE);
        $today = $now->toDateString();
        $beforeCheckout = $now->format('H:i') < AccommodationPolicy::CHECK_OUT;

        return DB::table('accommodation_nights as allocation')
            ->leftJoin('accommodation_bookings as booking', 'booking.id', '=', 'allocation.booking_id')
            ->where(fn (Builder $date) => $date->where('allocation.night', $today)
                ->when($beforeCheckout, fn (Builder $before) => $before->orWhere(fn (Builder $departing) => $departing
                    ->where('allocation.night', $now->subDay()->toDateString())
                    ->where('booking.check_out', $today)->whereIn('booking.status', ['confirmed', 'checked_in']))))
            ->where($this->blocksAvailability(...));
    }

    private function unallocatedUnits(array $nights): Builder
    {
        return $this->operationalUnits()->whereNotExists(function (Builder $query) use ($nights): void {
            $query->selectRaw('1')->from('accommodation_nights as allocation')
                ->leftJoin('accommodation_bookings as booking', 'booking.id', '=', 'allocation.booking_id')
                ->whereColumn('allocation.room_id', 'room.id')->whereIn('allocation.night', $nights)
                ->where($this->blocksAvailability(...));
        });
    }

    private function operationalUnits(): Builder
    {
        return DB::table('accommodation_rooms as room')->whereIn('room.status', ['ready', 'cleaning']);
    }

    private function blocksAvailability(Builder $query): void
    {
        $query->whereNull('allocation.booking_id')
            ->orWhere(fn (Builder $active) => $active->whereIn('booking.status', self::ACTIVE)
                ->where(fn (Builder $hold) => $hold->whereNull('booking.expires_at')->orWhere('booking.expires_at', '>', now())));
    }

    public function canStay(stdClass $type, array $request, array $nights): bool
    {
        $size = count($nights);
        $rooms = (int) $request['rooms'];
        $guests = (int) $request['adults'] + (int) ($request['children'] ?? 0);

        return ! HospitalityPresentation::sample($type->slug) && $rooms <= $request['adults'] && $guests <= $type->capacity * $rooms
            && $size >= $type->min_nights && $size <= $type->max_nights
            && self::date($nights[0])->gte(CarbonImmutable::today(self::ZONE)->addDays($type->advance_days));
    }

    /** @return array<string, int> */
    public function nightlyRates(stdClass $type, array $nights, string $currency): array
    {
        $prices = self::decode($type->prices);
        if (! isset($prices[$currency])) {
            return [];
        }
        $rules = DB::table('accommodation_rates')->where('room_type_id', $type->id)
            ->where('starts_on', '<=', end($nights))->where('ends_on', '>=', $nights[0])
            ->orderByDesc('priority')->orderByDesc('id')->get();

        return collect($nights)->mapWithKeys(function (string $night) use ($currency, $prices, $rules): array {
            foreach ($rules as $rule) {
                $override = self::decode($rule->prices)[$currency] ?? null;
                if ($override !== null && $rule->starts_on <= $night && $rule->ends_on >= $night
                    && (! $rule->weekends_only || self::date($night)->isWeekend())) {
                    return [$night => (int) $override];
                }
            }

            return [$night => (int) $prices[$currency]];
        })->all();
    }

    public function expire(): void
    {
        $ids = DB::table('accommodation_bookings')->whereIn('status', ['pending', 'awaiting_payment'])
            ->where('expires_at', '<=', now())->orderBy('id')->limit(100)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id): void {
                $query = DB::table('accommodation_bookings')->where('id', $id)
                    ->whereIn('status', ['pending', 'awaiting_payment'])->where('expires_at', '<=', now());
                if ($query->lockForUpdate()->first()) {
                    $query->update(['status' => 'expired', 'updated_at' => now()]);
                    DB::table('accommodation_nights')->where('booking_id', $id)->delete();
                }
            }, 3);
        }
    }

    public function quote(array $stay, array $extras, bool $lock = false): array
    {
        $settings = self::settings();
        $currency = $stay['currency'];
        $rooms = (int) ($stay['rooms'] ?? 0);
        $guests = (int) $stay['adults'] + (int) ($stay['children'] ?? 0);
        $dates = $stay['kind'] === 'room' ? $this->nights($stay['check_in'], $stay['check_out']) : [];
        $allocation = collect();
        $rateLines = [];
        $type = null;

        if ($dates !== []) {
            $type = $this->rooms()->where('id', $stay['room_type_id'])->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
            if (! $type || ! $this->canStay($type, $stay, $dates)) {
                throw ValidationException::withMessages(['check_in' => 'Choose a room, dates and guest count that meet the stay requirements.']);
            }
            $allocation = $this->units($type->id, $dates)->limit($rooms)->when($lock, fn (Builder $query) => $query->lockForUpdate())->pluck('room.id');
            $rateLines = $this->nightlyRates($type, $dates, $currency);
            if ($allocation->count() !== $rooms || $rateLines === []) {
                throw ValidationException::withMessages(['check_in' => 'This room is unavailable for these dates or currency.']);
            }
        }

        $catalogIds = collect([$extras['meal_id'] ?? null, $extras['transfer_id'] ?? null, $stay['package_id'] ?? null])
            ->filter()->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $items = DB::table('accommodation_catalog')->whereIn('id', $catalogIds)->where('published', true)
            ->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate())->get()->keyBy('id');
        if ($items->count() !== $catalogIds->count()) {
            throw ValidationException::withMessages(['services' => 'A selected service is no longer available.']);
        }

        $services = [];
        if ($meal = $items->get($extras['meal_id'] ?? 0)) {
            $days = $dates === [] ? [$stay['service_date']] : $dates;
            $this->validateMeal($meal, $days, $guests, $lock);
            foreach ($days as $day) {
                $services[] = $this->order($meal, 'meal', $day, $guests, $currency);
            }
        }
        if ($transfer = $items->get($extras['transfer_id'] ?? 0)) {
            $trip = $this->transferOrder($transfer, $extras, $stay, $guests, $currency, false, $lock);
            $services[] = $trip;
            if (($extras['direction'] ?? null) === 'return') {
                $return = $this->transferOrder($transfer, $extras, $stay, $guests, $currency, true, $lock);
                if ($trip['slot_end'] > $return['slot_start']) {
                    throw ValidationException::withMessages(['return_time' => 'Choose a return time after the outbound scheduling window.']);
                }
                $services[] = $return;
            }
        }
        if (($stay['kind'] === 'meal' && ! isset($meal)) || ($stay['kind'] === 'transfer' && ! isset($transfer))) {
            throw ValidationException::withMessages(['services' => 'Select an available service.']);
        }

        $roomTotal = array_sum($rateLines) * $rooms;
        $serviceTotal = array_sum(array_column($services, 'amount_minor'));
        $subtotal = $roomTotal + $serviceTotal;
        $discount = 0;
        $package = $items->get($stay['package_id'] ?? 0);
        if ($package) {
            $options = self::decode($package->data);
            if ($package->kind !== 'package' || $stay['kind'] !== 'room'
                || (! empty($options['room_type_id']) && (int) $options['room_type_id'] !== (int) $type->id)
                || (! empty($options['starts_on']) && $stay['check_in'] < $options['starts_on'])
                || (! empty($options['ends_on']) && $stay['check_out'] > $options['ends_on'])
                || (! empty($options['meal_id']) && (int) $options['meal_id'] !== (int) ($extras['meal_id'] ?? 0))
                || (! empty($options['transfer_id']) && (int) $options['transfer_id'] !== (int) ($extras['transfer_id'] ?? 0))) {
                throw ValidationException::withMessages(['services' => 'The selected package does not apply to these dates or services.']);
            }
            $discount = self::basisPoints($subtotal, (int) ($options['discount_bps'] ?? 0));
        }
        $promo = null;
        if (filled($extras['promo'] ?? null)) {
            $promo = $this->catalog('promo')->where('slug', Str::lower(trim($extras['promo'])))->first();
            $options = self::decode($promo->data ?? null);
            $today = CarbonImmutable::today(self::ZONE)->toDateString();
            if (! $promo || $today < ($options['starts_on'] ?? $today) || $today > ($options['ends_on'] ?? $today)) {
                throw ValidationException::withMessages(['promo' => 'This promotional code is unavailable.']);
            }
            $discount += self::basisPoints($subtotal - $discount, (int) ($options['discount_bps'] ?? 0));
        }

        $tax = self::basisPoints($subtotal - $discount, (int) $settings['tax_bps']);
        $total = $subtotal - $discount + $tax;

        $balanceDue = $stay['kind'] === 'room' ? AccommodationPolicy::arrival($stay['check_in'])->subHours(72) : null;
        $depositRate = $balanceDue === null ? (int) $settings['deposit_bps']
            : (now()->greaterThanOrEqualTo($balanceDue) ? 10000 : AccommodationPolicy::DEPOSIT_BPS);

        return ['room_name' => $type->name ?? null, 'room_type_id' => $type->id ?? null,
            'room_ids' => $allocation->all(), 'nights' => $dates, 'rates' => $rateLines,
            'rooms' => $rooms, 'room_minor' => $roomTotal, 'service_minor' => $serviceTotal,
            'services' => $services, 'package' => $package->name ?? null, 'promo' => $promo->slug ?? null,
            'discount_minor' => $discount, 'tax_minor' => $tax, 'total_minor' => $total,
            'deposit_minor' => $total === 0 ? 0 : max(1, self::basisPoints($total, $depositRate)),
            'balance_due_at' => $balanceDue?->toIso8601String(),
            'check_in_time' => $balanceDue ? AccommodationPolicy::CHECK_IN : null,
            'check_out_time' => $balanceDue ? AccommodationPolicy::CHECK_OUT : null,
            'pay_on_arrival' => $settings['pay_on_arrival'], 'currency' => $currency];
    }

    private function validateMeal(stdClass $item, array $days, int $quantity, bool $lock): void
    {
        $details = self::decode($item->data);
        $now = CarbonImmutable::now(self::ZONE);
        if ($item->kind !== 'meal') {
            throw ValidationException::withMessages(['meal_id' => 'Select a valid meal package.']);
        }
        foreach ($days as $day) {
            $serving = CarbonImmutable::parse($day.' '.($details['time'] ?? '12:00'), self::ZONE);
            $capacity = (int) ($details['capacity'] ?? 0);
            $orders = $this->activeOrders()->where('item_id', $item->id)->where('service_date', $day);
            $reserved = $lock ? $orders->lockForUpdate()->get(['service.quantity'])->sum('quantity') : $orders->sum('quantity');
            if ($quantity + $reserved > $capacity || $now->addHours((int) ($details['lead_hours'] ?? 0))->gte($serving)
                || $day < ($details['starts_on'] ?? $day) || $day > ($details['ends_on'] ?? $day)
                || (! empty($details['weekdays']) && ! in_array($serving->dayOfWeekIso, $details['weekdays'], true))) {
                throw ValidationException::withMessages(['meal_id' => 'The meal package has reached capacity or is unavailable at the selected date or ordering time.']);
            }
        }
    }

    private function transferOrder(stdClass $item, array $extras, array $stay, int $guests, string $currency, bool $return, bool $lock): array
    {
        $day = $return ? ($extras['return_date'] ?? '') : ($extras['transfer_date'] ?? $stay['service_date'] ?? $stay['check_in'] ?? '');
        $time = $return ? ($extras['return_time'] ?? '') : ($extras['transfer_time'] ?? $stay['service_time'] ?? '');
        $details = self::decode($item->data);
        $luggage = (int) ($extras['luggage'] ?? 0);
        $start = $day && $time ? CarbonImmutable::parse($day.' '.$time, self::ZONE) : null;
        if ($item->kind !== 'transfer' || ! $start || $start->lte(CarbonImmutable::now(self::ZONE))
            || $guests > (int) ($details['capacity'] ?? 0) || $luggage > (int) ($details['luggage'] ?? 0)
            || $day < ($details['starts_on'] ?? $day) || $day > ($details['ends_on'] ?? $day)
            || ($return && $start->lte(CarbonImmutable::parse(($extras['transfer_date'] ?? $stay['service_date'] ?? $stay['check_in']).' '.($extras['transfer_time'] ?? $stay['service_time']), self::ZONE)))) {
            throw ValidationException::withMessages(['transfer_id' => 'Select a future transfer time and a route that can accommodate your group and luggage.']);
        }
        $slot = $start->setTimezone(config('app.timezone'));
        $end = $slot->addMinutes((int) ($details['slot_minutes'] ?? 120));
        $orders = $this->activeOrders()->where('item_id', $item->id)->where('slot_start', '<', $end)->where('slot_end', '>', $slot);
        $busy = $lock ? $orders->lockForUpdate()->get(['service.id'])->count() : $orders->count();
        if ($busy >= (int) ($details['concurrent'] ?? 1)) {
            throw ValidationException::withMessages(['transfer_id' => 'This transfer slot is already booked. Choose another time.']);
        }

        return $this->order($item, 'transfer', $day, 1, $currency) + [
            'slot_start' => $slot->toDateTimeString(), 'slot_end' => $end->toDateTimeString(),
            'direction' => $return || ($extras['direction'] ?? null) === 'drop_off' ? 'drop_off' : 'pickup',
        ];
    }

    private function order(stdClass $item, string $kind, string $day, int $quantity, string $currency): array
    {
        $price = self::decode($item->data)['prices'][$currency] ?? null;
        if ($price === null) {
            throw ValidationException::withMessages(['currency' => 'The selected currency is unavailable for a service.']);
        }

        return ['id' => $item->id, 'name' => $item->name, 'kind' => $kind, 'date' => $day,
            'quantity' => $quantity, 'amount_minor' => (int) $price * $quantity];
    }

    public function activeOrders(): Builder
    {
        return DB::table('accommodation_orders as service')->join('accommodation_bookings as booking', 'booking.id', '=', 'service.booking_id')
            ->whereIn('booking.status', self::ACTIVE)->where('service.status', '!=', 'cancelled')
            ->where(fn (Builder $query) => $query->whereNull('booking.expires_at')->orWhere('booking.expires_at', '>', now()));
    }

    public static function basisPoints(int $amount, int $bps): int
    {
        return intdiv($amount * $bps + 5000, 10000);
    }

    public function reserve(array $stay, array $guest, array $extras, string $requestKey, array $review, bool $offline = false): stdClass
    {
        $existing = DB::table('accommodation_bookings')->where('request_key', $requestKey)->first();
        if ($existing) {
            return $existing;
        }
        $this->expire();
        try {
            $booking = DB::transaction(function () use ($stay, $guest, $extras, $requestKey, $review, $offline): stdClass {
                $quote = $this->quote($stay, $extras, lock: true);
                if ($review !== [] && ($review['total_minor'] !== $quote['total_minor'] || $review['deposit_minor'] !== $quote['deposit_minor'])) {
                    throw ValidationException::withMessages(['check_in' => 'The price changed. Review the updated quote before submitting again.']);
                }
                if ($offline && ! $quote['pay_on_arrival']) {
                    throw ValidationException::withMessages(['payment' => 'Offline payment instructions are unavailable.']);
                }
                $expires = now()->addMinutes((int) self::settings()['hold_minutes']);
                $id = DB::table('accommodation_bookings')->insertGetId([
                    'reference' => 'NAS-'.strtoupper(bin2hex(random_bytes(12))), 'request_key' => $requestKey,
                    'kind' => $stay['kind'], 'status' => $quote['total_minor'] === 0 ? 'confirmed' : ($offline ? 'pending' : 'awaiting_payment'),
                    'payment_status' => $quote['total_minor'] === 0 ? 'not_required' : 'unpaid',
                    'check_in' => $stay['check_in'] ?? null, 'check_out' => $stay['check_out'] ?? null,
                    'expires_at' => $quote['total_minor'] === 0 ? null : $expires, 'adults' => $stay['adults'], 'children' => $stay['children'] ?? 0,
                    'currency' => $quote['currency'], 'total_minor' => $quote['total_minor'], 'deposit_minor' => $quote['deposit_minor'],
                    'guest_email_key' => self::emailKey($guest['email']),
                    'guest' => Crypt::encryptString(json_encode($guest, JSON_THROW_ON_ERROR)),
                    'quote' => json_encode($quote, JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $nights = [];
                foreach ($quote['room_ids'] as $room) {
                    foreach ($quote['nights'] as $night) {
                        $nights[] = ['room_id' => $room, 'night' => $night, 'booking_id' => $id];
                    }
                }
                foreach (array_chunk($nights, 200) as $batch) {
                    DB::table('accommodation_nights')->insert($batch);
                }
                foreach ($quote['services'] as $line) {
                    $this->insertOrder($id, $line, $extras);
                }

                return DB::table('accommodation_bookings')->find($id);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $reservation = DB::table('accommodation_bookings')->where('request_key', $requestKey)->first();
            if ($reservation) {
                return $reservation;
            }

            throw ValidationException::withMessages(['check_in' => 'Inventory changed while you were booking. Please check availability again.']);
        }
        $this->notice($booking->id, $booking->status === 'confirmed' ? 'confirmed' : 'reservation_requested');

        return $booking;
    }

    public function additionalQuote(stdClass $booking, array $selection, bool $lock = false): array
    {
        if ($booking->kind !== 'room' || ! in_array($booking->status, ['confirmed', 'checked_in'], true)
            || $selection['service_date'] < $booking->check_in || $selection['service_date'] > $booking->check_out) {
            throw ValidationException::withMessages(['service_date' => 'Choose a date within an active, confirmed stay.']);
        }
        $item = DB::table('accommodation_catalog')->where('id', $selection['item_id'])
            ->where('published', true)->whereIn('kind', ['meal', 'transfer'])->first();
        if (! $item) {
            throw ValidationException::withMessages(['item_id' => 'Choose a published transfer or meal option.']);
        }

        return $this->quote([
            'kind' => $item->kind, 'currency' => $booking->currency, 'adults' => $booking->adults, 'children' => $booking->children,
            'service_date' => $selection['service_date'],
        ], $selection + [$item->kind.'_id' => $item->id], $lock);
    }

    public function addService(int $id, array $selection, int $reviewTotal): void
    {
        $order = DB::transaction(function () use ($id, $selection, $reviewTotal): int {
            $booking = DB::table('accommodation_bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            if (DB::table('accommodation_payments')->where('booking_id', $id)
                ->whereIn('status', ['submitting', 'pending', 'submission_review'])->exists()) {
                throw ValidationException::withMessages(['service' => 'Complete or reconcile the current payment before adding services.']);
            }
            $addition = $this->additionalQuote($booking, $selection, lock: true);
            if ($addition['total_minor'] !== $reviewTotal) {
                throw ValidationException::withMessages(['service' => 'The service price changed. Review the new quote before submitting.']);
            }
            $line = $addition['services'][0];
            $duplicate = DB::table('accommodation_orders')->where('booking_id', $id)->where('item_id', $line['id'])
                ->where('status', '!=', 'cancelled')->where('service_date', $line['date'])
                ->when(isset($line['slot_start']), fn ($query) => $query->where('slot_start', $line['slot_start']))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['service' => 'This service is already on your reservation for the same date and time.']);
            }
            $order = $this->insertOrder($id, $line, $selection);
            $quote = self::decode($booking->quote);
            $quote['services'][] = $line;
            foreach (['service_minor', 'tax_minor', 'total_minor'] as $field) {
                $quote[$field] += $addition[$field];
            }
            $status = $booking->paid_minor >= $quote['total_minor'] ? 'paid' : ($booking->paid_minor > 0 ? 'partial' : 'unpaid');
            DB::table('accommodation_bookings')->where('id', $id)->update([
                'quote' => json_encode($quote, JSON_THROW_ON_ERROR), 'total_minor' => $quote['total_minor'], 'payment_status' => $status, 'updated_at' => now(),
            ]);

            return $order;
        }, 3);
        $this->notice($id, 'service_added', (string) $order);
    }

    private function insertOrder(int $booking, array $line, array $extras): int
    {
        $details = null;
        if ($line['kind'] === 'transfer') {
            $vehicle = isset($extras['vehicle_preference'])
                ? $this->catalog('vehicle')->where('id', $extras['vehicle_preference'])->value('name') : null;
            $details = Crypt::encryptString(json_encode([
                'direction' => $line['direction'], 'flight' => $extras['flight'] ?? null, 'airline' => $extras['airline'] ?? null,
                'luggage' => $extras['luggage'] ?? 0, 'preference' => $vehicle, 'pickup' => $extras['pickup'] ?? null, 'destination' => $extras['destination'] ?? null,
            ], JSON_THROW_ON_ERROR));
        }

        return DB::table('accommodation_orders')->insertGetId([
            'booking_id' => $booking, 'item_id' => $line['id'], 'kind' => $line['kind'], 'service_date' => $line['date'], 'quantity' => $line['quantity'],
            'slot_start' => $line['slot_start'] ?? null, 'slot_end' => $line['slot_end'] ?? null, 'details' => $details,
        ]);
    }

    public static function guest(stdClass $booking): array
    {
        return self::decode(Crypt::decryptString($booking->guest));
    }

    public static function link(stdClass $booking, string $route = 'accommodation.confirmation'): string
    {
        return URL::temporarySignedRoute($route, now()->addDays(7), ['reference' => $booking->reference], absolute: false);
    }

    public function notice(int $booking, string $event, string $suffix = ''): void
    {
        $key = $booking.':'.$event.':'.$suffix;
        if (in_array($event, [
            'reservation_requested', 'confirmed', 'payment_verified', 'payment_failed', 'payment_reversed', 'refund_recorded',
            'change_requested', 'request_resolved', 'reservation_rescheduled', 'cancelled', 'service_added', 'booking_link',
            'checked_in', 'checked_out', 'completed', 'no_show', 'payment_due', 'arrival_reminder', 'departure_reminder',
            'transfer_reminder', 'meal_reminder',
        ], true)) {
            WebsiteAlerts::record('booking', $booking, "$event:$suffix", Str::headline($event));
        }
        try {
            if (DB::table('accommodation_notices')->insertOrIgnore([
                'booking_id' => $booking, 'event' => $event, 'event_key' => $key,
                'created_at' => now(), 'updated_at' => now(),
            ])) {
                SendAccommodationNotice::dispatch($key);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function anonymizeUnpaidGuests(): void
    {
        $retention = (int) self::settings()['unpaid_guest_retention_days'];
        if ($retention < 1) {
            return;
        }
        $cutoff = now()->subDays($retention);
        $eligible = fn () => DB::table('accommodation_bookings as booking')
            ->whereIn('booking.status', ['expired', 'cancelled'])->where('booking.paid_minor', 0)
            ->where('booking.updated_at', '<', $cutoff)->where('booking.guest_email_key', 'not like', 'redacted:%')
            ->whereNotExists(fn (Builder $query) => $query->from('accommodation_payments')->selectRaw('1')
                ->whereColumn('accommodation_payments.booking_id', 'booking.id'));
        foreach ($eligible()->orderBy('booking.id')->limit(100)->pluck('booking.id') as $id) {
            DB::transaction(function () use ($eligible, $id): void {
                if (! $eligible()->where('booking.id', $id)->lockForUpdate()->first()) {
                    return;
                }
                DB::table('accommodation_bookings')->where('id', $id)->update([
                    'guest_email_key' => 'redacted:'.bin2hex(random_bytes(27)),
                    'guest' => Crypt::encryptString(json_encode(['name' => 'Guest data removed', 'email' => ''], JSON_THROW_ON_ERROR)),
                ]);
                DB::table('accommodation_orders')->where('booking_id', $id)->update(['details' => null]);
                DB::table('accommodation_requests')->where('booking_id', $id)->update(['details' => Crypt::encryptString('Guest data removed.')]);
                DB::table('accommodation_notices')->where('booking_id', $id)->where('delivery', 'pending')->update(['delivery' => 'disabled']);
            }, 3);
        }
    }
}
