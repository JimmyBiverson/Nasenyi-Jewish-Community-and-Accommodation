<?php

namespace Tests\Feature;

use App\Jobs\SendAccommodationNotice;
use App\Mail\ContactFormMessage;
use App\Models\ContactMessage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AccommodationBooking;
use App\Services\AccommodationDocument;
use App\Services\AccommodationMail;
use App\Services\AccommodationPayments;
use App\Services\AccommodationPolicy;
use App\Services\WebsiteAlerts;
use Carbon\CarbonImmutable;
use Database\Seeders\AccommodationTestInventorySeeder;
use Database\Seeders\HospitalityShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccommodationTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_search_and_checkout_use_real_inventory_and_hide_guest_details_behind_a_signature(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        Queue::fake([SendAccommodationNotice::class]);
        $this->settings(['pay_on_arrival' => true]);
        $type = $this->room(2);
        $stay = $this->stay($type);

        $this->get(route('accommodation.rooms', $stay))->assertStatus(303)->assertRedirectToRoute('accommodation.rooms');
        $this->get(route('accommodation.rooms'))->assertOk()->assertSee('Available for your dates');
        $this->get(route('accommodation.room', 'garden-stay'))->assertOk()->assertSee('Check availability and book');
        $this->post(route('accommodation.advance'), $stay + ['step' => 1])->assertRedirect();
        $this->post(route('accommodation.advance'), $this->guest() + ['step' => 2])->assertRedirect();
        $this->post(route('accommodation.advance'), ['step' => 3])->assertRedirect(route('accommodation.review'));
        $this->get(route('accommodation.review'))->assertOk()->assertSee('USD 160.00')->assertDontSee('Card number');
        $redirect = $this->post(route('accommodation.reserve'), ['payment' => 'arrival', 'terms' => '1', 'terms_version' => session('accommodation.checkout.terms_version'), 'total_minor' => 1])->assertRedirect();
        $booking = DB::table('accommodation_bookings')->first();
        self::assertSame(16000, (int) $booking->total_minor);
        self::assertNotSame($this->guest()['name'], $booking->guest);
        $guest = AccommodationBooking::guest($booking);
        self::assertSame(AccommodationPolicy::version($guest['terms_snapshot']), $guest['terms_version']);
        self::assertSame(16000, (int) $booking->deposit_minor);
        $this->assertDatabaseCount('accommodation_nights', 4);
        Queue::assertPushed(SendAccommodationNotice::class, fn ($job) => $job->eventKey === $booking->id.':reservation_requested:');

        $this->get($redirect->headers->get('Location'))->assertOk()->assertSee('Your reservation is pending')->assertSee($this->guest()['name']);
        $this->get(route('accommodation.confirmation', ['reference' => $booking->reference]))->assertForbidden();
        $invoice = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'invoice', 'reference' => $booking->reference], absolute: false);
        $this->get($invoice)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-1.4', false);
        $receipt = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'receipt', 'reference' => $booking->reference], absolute: false);
        $this->get($receipt)->assertNotFound();
        SiteSetting::where('key', 'accommodation')->update(['value' => json_encode(['policy' => 'Future bookings only.'])]);
        $terms = URL::temporarySignedRoute('accommodation.document', now()->addHour(), ['document' => 'terms', 'reference' => $booking->reference], absolute: false);
        $this->get($terms)->assertOk()->assertSee($guest['terms_version'])->assertDontSee('Future bookings only.');
        $this->get(route('accommodation.policy.download'))->assertOk()->assertSee('Future bookings only.');
        $this->post(route('accommodation.reserve'), ['payment' => 'arrival', 'terms' => '1'])->assertRedirect();
        $this->assertDatabaseCount('accommodation_bookings', 1);
        $this->get(route('accommodation.rooms'))->assertOk()->assertSee('No rooms available for these dates');
    }

    public function test_overlapping_holds_are_refused_departure_is_not_occupied_and_expiry_releases_rooms(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['hold_minutes' => 10]);
        $type = $this->room();
        $service = app(AccommodationBooking::class);
        $stay = $this->stay($type, ['rooms' => 1]);
        $one = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        try {
            $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
            self::fail('Overlapping reservation was accepted.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('check_in', $error->errors());
        }
        $adjacent = $service->reserve(array_replace($stay, ['check_in' => '2026-12-15', 'check_out' => '2026-12-16']), $this->guest(), [], (string) Str::uuid(), []);
        $this->assertDatabaseHas('accommodation_nights', ['booking_id' => $adjacent->id, 'night' => '2026-12-15']);
        $this->travel(11)->minutes();
        $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $one->id, 'status' => 'expired']);
        $this->assertDatabaseMissing('accommodation_nights', ['booking_id' => $one->id]);
    }

    public function test_room_search_preserves_filters_without_exposing_them_in_the_url(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00', AccommodationBooking::ZONE));
        $garden = $this->room(1, ['category' => 'Garden', 'amenities' => json_encode(['Private bathroom'])]);
        $this->room(2, [
            'slug' => 'family-main', 'name' => 'Family main', 'category' => 'Family', 'capacity' => 4,
            'amenities' => json_encode(['Complimentary Wi-Fi']), 'prices' => json_encode(['USD' => 7500, 'UGX' => 290000]), 'featured' => false,
        ]);
        $this->room(1, [
            'slug' => 'study-cottage', 'name' => 'Study cottage', 'category' => 'Study',
            'prices' => json_encode(['USD' => 3500]), 'featured' => false,
        ]);
        DB::table('accommodation_rates')->insert([
            'room_type_id' => $garden, 'name' => 'December rate', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-17',
            'prices' => json_encode(['USD' => 4025]),
        ]);
        $dates = ['check_in' => '2026-12-16', 'check_out' => '2026-12-17', 'adults' => 2, 'children' => 0, 'rooms' => 1, 'currency' => 'USD'];
        $this->get(route('accommodation.rooms', $dates + ['sort' => 'featured', 'view' => 'list', 'email' => 'private@example.test']))
            ->assertStatus(303)->assertRedirectToRoute('accommodation.rooms');
        $this->get(route('accommodation.rooms'))->assertOk()->assertSee('3 room types')
            ->assertSee('USD 40.25')->assertSee('2026-12-16 to 2026-12-17')->assertDontSee('private@example.test');

        $filter = route('accommodation.rooms.filter');
        $results = route('accommodation.rooms');
        $this->post($filter, $dates + ['category' => 'Garden', 'amenity' => 'Private bathroom', 'min_price' => '40.25', 'max_price' => '40.25', 'view' => 'grid'])
            ->assertStatus(303)->assertRedirect($results)->assertSessionHasNoErrors();
        $this->get($results)->assertOk()->assertSee('Garden stay')->assertDontSee('Family main')->assertDontSee('Study cottage')
            ->assertSee('ac-room-list ac-grid', false)->assertSee('name="check_in" value="2026-12-16"', false);
        $this->post($filter, $dates + ['category' => 'Garden', 'amenity' => 'Complimentary Wi-Fi'])->assertSessionHasNoErrors();
        $this->get($results)->assertSee('No rooms available for these dates');

        $this->post($filter, $dates + ['sort' => 'price_low'])->assertSessionHasNoErrors();
        $this->get($results)->assertSeeInOrder(['Study cottage', 'Garden stay', 'Family main']);
        $this->post($filter, $dates + ['sort' => 'price_high'])->assertSessionHasNoErrors();
        $this->get($results)->assertSeeInOrder(['Family main', 'Garden stay', 'Study cottage']);
        $this->post($filter, array_replace($dates, ['currency' => 'UGX', 'children' => 2, 'rooms' => 2]) + [
            'price_currency' => 'USD', 'min_price' => '40.25', 'max_price' => '75.25',
        ])->assertSessionHasNoErrors();
        $this->get($results)->assertSee('Family main')->assertSee('UGX 290,000')->assertDontSee('Garden stay')->assertDontSee('Study cottage');
        $this->post($filter, array_replace($dates, ['adults' => 1, 'children' => 3]))->assertSessionHasNoErrors();
        $this->get($results)->assertSee('Family main')->assertDontSee('Garden stay');

        $this->post($filter, $dates + ['min_price' => 90, 'max_price' => 40])->assertRedirect($results)->assertSessionHasErrors('max_price');
        $this->post($filter, array_replace($dates, ['check_out' => '2027-03-01']))->assertRedirect($results)->assertSessionHasErrors('check_out');
        $this->get($results.'?page[]=2')->assertRedirect($results);
        $this->get($results.'?page=99')->assertRedirect($results);
        $this->post(route('accommodation.rooms.reset'))->assertRedirect($results);
        $this->get($results)->assertSee('3 room types');
    }

    public function test_seeded_test_rooms_are_editable_and_keep_admin_changes_when_seeded_again(): void
    {
        $this->seed(AccommodationTestInventorySeeder::class);
        $this->assertDatabaseCount('accommodation_rooms', 4);
        $this->get(route('accommodation.rooms'))->assertOk()
            ->assertSee('Test Garden Room')->assertSee('Test Twin Room')->assertSee('Test Family Suite');

        $unit = DB::table('accommodation_rooms')->where('label', 'TEST-G01')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.accommodation.section', ['section' => 'inventory', 'edit' => $unit->id]))
            ->assertOk()->assertSee($unit->label);
        $data = ['id' => $unit->id, 'room_type_id' => $unit->room_type_id, 'label' => $unit->label];
        $this->post(route('admin.accommodation.save', 'inventory'), $data + ['status' => 'maintenance'])->assertSessionHasNoErrors();

        $this->seed(AccommodationTestInventorySeeder::class);
        $this->assertDatabaseCount('accommodation_rooms', 4);
        $this->assertDatabaseHas('accommodation_rooms', ['id' => $unit->id, 'status' => 'maintenance']);
        $this->get(route('accommodation.rooms'))->assertDontSee('Test Garden Room');
        $this->post(route('admin.accommodation.save', 'inventory'), $data + ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->get(route('accommodation.rooms'))->assertSee('Test Garden Room');
    }

    public function test_server_verifies_pesapal_amount_and_records_deposit_only_once(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['online_payments' => true]);
        config(['pesapal.environment' => 'sandbox', 'pesapal.consumer_key' => 'sandbox-key', 'pesapal.consumer_secret' => 'sandbox-secret',
            'pesapal.accommodation_notification_id' => (string) Str::uuid(), 'pesapal.public_url' => 'https://staging.example.org', 'pesapal.currencies' => ['USD']]);
        $booking = app(AccommodationBooking::class)->reserve($this->stay($this->room(), ['rooms' => 1, 'check_in' => '2026-12-15', 'check_out' => '2026-12-17']), $this->guest(), [], (string) Str::uuid(), []);
        $tracking = (string) Str::uuid();
        Http::preventStrayRequests();
        $base = 'https://cybqa.pesapal.com/pesapalv3/api';
        $confirmedAmount = 24.01;
        Http::fake([
            $base.'/Auth/RequestToken' => Http::response(['token' => 'sandbox-token', 'status' => 200]),
            $base.'/Transactions/SubmitOrderRequest' => fn ($request) => Http::response([
                'merchant_reference' => $request['id'], 'order_tracking_id' => $tracking, 'redirect_url' => 'https://cybqa.pesapal.com/checkout/example', 'status' => 200,
            ]),
            $base.'/Transactions/GetTransactionStatus*' => function () use (&$confirmedAmount) {
                $payment = DB::table('accommodation_payments')->first();

                return Http::response(['merchant_reference' => $payment->reference, 'currency' => 'USD', 'amount' => $confirmedAmount, 'status_code' => 1, 'status' => 200]);
            },
        ]);
        $payments = app(AccommodationPayments::class);
        self::assertSame('https://cybqa.pesapal.com/checkout/example', $payments->start($booking, 'deposit'));
        $attempt = DB::table('accommodation_payments')->first();
        self::assertSame(2400, (int) $attempt->amount_minor);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/SubmitOrderRequest')
            && $request['id'] === $attempt->reference && str_ends_with($request['callback_url'], '/accommodation/booking/callback'));
        self::assertNull($payments->verify($attempt->reference, $tracking));
        $this->assertDatabaseHas('accommodation_bookings', ['status' => 'awaiting_payment', 'paid_minor' => 0]);
        $confirmedAmount = 24;
        $query = ['OrderMerchantReference' => $attempt->reference, 'OrderTrackingId' => $tracking];
        $this->getJson(route('accommodation.ipn', $query))->assertOk();
        $this->getJson(route('accommodation.ipn', $query))->assertOk();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'paid_minor' => 2400, 'payment_status' => 'partial', 'status' => 'confirmed', 'expires_at' => null]);
        $this->assertDatabaseCount('accommodation_payments', 1);
        $this->assertDatabaseCount('donations', 0);
        $this->get(route('accommodation.callback', $query))->assertRedirect(route('accommodation.manage'));
    }

    public function test_standalone_meals_enforce_capacity_and_transport_staff_cannot_open_guest_or_finance_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $meal = $this->item('meal', ['capacity' => 3, 'prices' => ['USD' => 1000]]);
        $service = app(AccommodationBooking::class);
        $data = ['kind' => 'meal', 'currency' => 'USD', 'service_date' => '2026-12-15', 'adults' => 2, 'children' => 0];
        $booking = $service->reserve($data, $this->guest(), ['meal_id' => $meal], (string) Str::uuid(), []);
        try {
            $service->reserve($data, $this->guest(), ['meal_id' => $meal], (string) Str::uuid(), []);
            self::fail('Meal inventory exceeded the configured capacity.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('meal_id', $error->errors());
        }
        $transport = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $transport->id, 'permission' => 'transport']);
        $this->actingAs($transport)->get(route('admin.accommodation.section', 'transfers'))->assertOk();
        $this->get(route('admin.accommodation.section', 'meal-orders'))->assertForbidden();
        $this->get(route('admin.accommodation.section', 'finance'))->assertForbidden();
        $this->get(route('admin.accommodation.booking', $booking->id))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.accommodation.dashboard'))->assertOk()->assertSee('Room occupancy');
        $this->get(route('admin.accommodation.section', 'meal-orders'))->assertOk()->assertSee('Available meal');
        $this->get(route('admin.accommodation.section', 'settings'))->assertOk();
    }

    public function test_admin_blocks_inventory_and_records_payments_and_refunds_in_accommodation_only(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['pay_on_arrival' => true]);
        $type = $this->room();
        $room = DB::table('accommodation_rooms')->value('id');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $path = route('admin.accommodation.block', $room);
        $dates = ['start' => '2026-12-13', 'end' => '2026-12-15', 'reason' => 'Maintenance'];
        $stay = $this->stay($type, ['rooms' => 1]);
        $this->post($path, $dates + ['action' => 'block'])->assertSessionHasNoErrors();
        $this->followingRedirects()->get(route('accommodation.rooms', $stay))->assertOk()->assertSee('No rooms available for these dates');
        $this->post($path, $dates + ['action' => 'release'])->assertSessionHasNoErrors();
        $booking = app(AccommodationBooking::class)->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $this->get(route('admin.accommodation.booking', $booking->id))->assertOk();
        $payment = route('admin.accommodation.payment', $booking->id);
        $this->post($payment, ['reference' => 'CASH-101', 'amount' => '80', 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post($payment, ['reference' => 'RETURN-101', 'amount' => '10.25', 'method' => 'refund'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'paid_minor' => 6975, 'status' => 'confirmed', 'payment_status' => 'partial']);
        $this->assertDatabaseCount('donations', 0);
        $this->get(route('admin.accommodation.export'))->assertOk()->assertDownload('nasenyi-accommodation-transactions.csv');
    }

    public function test_guest_adds_meals_after_confirming_a_signed_quote(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $service = app(AccommodationBooking::class);
        $booking = $service->reserve($this->stay($this->room(), ['rooms' => 1]), $this->guest(), [], (string) Str::uuid(), []);
        DB::table('accommodation_bookings')->where('id', $booking->id)->update(['status' => 'confirmed', 'expires_at' => null]);
        $meal = $this->item('meal', ['capacity' => 7, 'prices' => ['USD' => 1200]]);
        $selection = ['item_id' => $meal, 'service_date' => '2026-12-14'];
        $this->post(route('accommodation.addon.quote', ['reference' => $booking->reference]), $selection)->assertForbidden();
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon.quote'), $selection)->assertOk()->assertSee('USD 24.00');
        $key = session('accommodation.additional.key');
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon'), ['key' => $key, 'total' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'total_minor' => 10400]);
        $this->assertDatabaseHas('accommodation_orders', ['booking_id' => $booking->id, 'item_id' => $meal, 'quantity' => 2]);
        $this->post(AccommodationBooking::link($booking, 'accommodation.addon'), ['key' => $key])->assertSessionHasErrors('service');
        $this->assertDatabaseCount('accommodation_orders', 1);
    }

    public function test_vehicle_and_driver_cannot_be_allocated_to_overlapping_transfers(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings();
        $service = app(AccommodationBooking::class);
        $data = ['kind' => 'transfer', 'currency' => 'USD', 'service_date' => '2026-12-15', 'service_time' => '12:00', 'adults' => 2];
        $route = $this->item('transfer', ['prices' => ['USD' => 5000], 'capacity' => 4, 'luggage' => 4, 'concurrent' => 2, 'slot_minutes' => 90]);
        $vehicle = $this->item('vehicle', ['capacity' => 4, 'luggage' => 4]);
        $driver = $this->item('driver', []);
        foreach (['first@example.test', 'second@example.test'] as $email) {
            $service->reserve($data, ['email' => $email] + $this->guest(), ['transfer_id' => $route], (string) Str::uuid(), []);
        }
        $orders = DB::table('accommodation_orders')->orderBy('id')->pluck('id');
        $staff = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $staff->id, 'permission' => 'transport']);
        $assignment = ['status' => 'driver_assigned', 'driver_id' => $driver, 'vehicle_id' => $vehicle];
        $this->actingAs($staff)->patch(route('admin.accommodation.order', $orders[0]), $assignment)->assertSessionHasNoErrors();
        $this->patch(route('admin.accommodation.order', $orders[1]), $assignment)->assertSessionHasErrors('vehicle_id');
        $this->assertDatabaseHas('accommodation_orders', ['id' => $orders[0], 'driver_id' => $driver, 'vehicle_id' => $vehicle]);
        $this->assertDatabaseHas('accommodation_orders', ['id' => $orders[1], 'driver_id' => null, 'vehicle_id' => null]);
    }

    public function test_guests_receive_signed_tickets_for_confirmed_stays_meals_and_both_transfer_legs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00', AccommodationBooking::ZONE));
        $this->settings(['notice_email' => true, 'pay_on_arrival' => true]);
        $stay = $this->stay($this->room(), ['rooms' => 1, 'check_in' => '2026-12-15', 'check_out' => '2026-12-17']);
        $meal = $this->item('meal', ['capacity' => 8, 'prices' => ['USD' => 1200]]);
        $transfer = $this->item('transfer', ['capacity' => 4, 'luggage' => 4, 'concurrent' => 1, 'prices' => ['USD' => 5000]]);
        $booking = app(AccommodationBooking::class)->reserve($stay, $this->guest(), [
            'meal_id' => $meal, 'transfer_id' => $transfer, 'direction' => 'return',
            'transfer_time' => '12:00', 'return_date' => $stay['check_out'], 'return_time' => '11:00', 'flight' => 'QA 481',
        ], (string) Str::uuid(), [], offline: true);
        $orders = DB::table('accommodation_orders')->where('booking_id', $booking->id)->orderBy('id')->get();
        self::assertCount(4, $orders);
        $legs = $orders->where('kind', 'transfer')->values();
        $stayTicket = AccommodationDocument::ticketLink($booking);
        $transferTicket = AccommodationDocument::ticketLink($booking, $legs[0]->id);
        $this->get($stayTicket)->assertNotFound();
        $this->get($transferTicket)->assertNotFound();
        $this->get(route('accommodation.ticket', ['ticket' => $legs[0]->id, 'reference' => $booking->reference]))->assertForbidden();

        app(AccommodationPayments::class)->record($booking->id, [
            'amount' => number_format($booking->deposit_minor / 100, 2, '.', ''), 'method' => 'cash', 'reference' => 'QA ticket deposit',
        ]);
        $this->get($stayTicket)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('Accommodation ticket');
        $this->get($transferTicket)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach ($orders as $order) {
            $this->patch(route('admin.accommodation.order', $order->id), ['status' => 'confirmed'])->assertSessionHasNoErrors();
            $this->get(AccommodationDocument::ticketLink($booking, $order->id))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee($order->kind === 'transfer' ? 'Airport transfer ticket' : 'Meal ticket');
        }
        $this->get($transferTicket)->assertSee('12:00 PM')->assertSee('QA 481');
        $this->get(AccommodationDocument::ticketLink($booking, $legs[1]->id))->assertSee('Drop Off')->assertSee('11:00 AM');
        $this->get(AccommodationBooking::link($booking))->assertOk()->assertSee('Download your tickets');
        $this->post(route('accommodation.enquiry.store', ['kind' => 'package', 'selection' => 'custom-journey']), $this->guest() + [
            'arrival' => $stay['check_in'], 'guests' => 2, 'duration' => 3,
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $emails = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage())
            ->filter(fn ($email) => collect($email->getTo())->contains(fn ($address) => $address->getAddress() === $this->guest()['email']))
            ->map(fn ($email) => $email->getTextBody());
        self::assertTrue($emails->contains(fn ($body) => str_contains($body, 'Amount required to confirm')));
        self::assertTrue($emails->contains(fn ($body) => str_contains($body, 'Accommodation ticket:')));
        self::assertTrue($emails->contains(fn ($body) => str_contains($body, 'Scheduled time: 12:00 PM EAT') && str_contains($body, 'Service ticket:')));
        self::assertTrue($emails->contains(fn ($body) => str_contains($body, 'Meals reserved: 2') && str_contains($body, 'Service ticket:')));
        self::assertTrue($emails->contains(fn ($body) => str_contains($body, 'The reservations team will contact you about availability and pricing.')));

        $this->patch(route('admin.accommodation.order', $legs[0]->id), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->get($transferTicket)->assertNotFound();
        $this->get(AccommodationDocument::ticketLink($booking, $legs[1]->id))->assertOk();
        $this->travel(8)->days();
        $this->get($stayTicket)->assertForbidden();
    }

    public function test_retention_removes_guest_data_only_from_old_unpaid_reservations_without_transactions(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());
        $this->settings(['unpaid_guest_retention_days' => 30]);
        $service = app(AccommodationBooking::class);
        $stay = $this->stay($this->room(2), ['rooms' => 1]);
        $abandoned = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        $hasPaymentRecord = $service->reserve($stay, $this->guest(), [], (string) Str::uuid(), []);
        DB::table('accommodation_bookings')->whereIn('id', [$abandoned->id, $hasPaymentRecord->id])
            ->update(['status' => 'cancelled', 'updated_at' => now()->subDays(31)]);
        DB::table('accommodation_payments')->insert(['booking_id' => $hasPaymentRecord->id, 'reference' => 'retain-failed',
            'method' => 'pesapal', 'status' => 'failed', 'currency' => 'USD', 'amount_minor' => 8000]);

        $service->anonymizeUnpaidGuests();
        $redacted = DB::table('accommodation_bookings')->find($abandoned->id);
        $retained = DB::table('accommodation_bookings')->find($hasPaymentRecord->id);
        self::assertSame('', AccommodationBooking::guest($redacted)['email']);
        self::assertSame($this->guest()['email'], AccommodationBooking::guest($retained)['email']);
        self::assertSame($redacted->reference, $abandoned->reference);
    }

    public function test_supplied_hospitality_content_and_quotation_flow_are_public(): void
    {
        Mail::fake();
        $this->get(route('accommodation.page', 'policies'))->assertOk()
            ->assertSee('21. Acceptance of Terms')->assertSee('50%')->assertSee('Download Booking Policy');
        $this->get(route('accommodation.privacy'))->assertOk()->assertSee('Information we collect');
        $this->get(route('accommodation.page', 'airport-transfers'))->assertOk()->assertSee('Book Round-Trip Transfer');
        $this->get(route('accommodation.page', 'kosher-meals'))->assertOk()->assertSee('nasenyi-dining-menu.pdf');
        $this->get(route('accommodation.page', 'packages'))->assertOk()->assertSee('Compare packages')->assertSee('USD 88');
        $this->get(route('accommodation.journey', 'jewish-festivals'))->assertOk()->assertSee('Sukkot');
        $this->get(route('accommodation.enquiry.show', ['kind' => 'package', 'selection' => 'custom-journey']))->assertOk()->assertSee('Select your preferred services');
        $this->get(route('accommodation.page', 'gallery'))->assertOk()->assertSee('People &amp; Culture', false);

        $data = ['name' => 'Journey Guest', 'email' => 'journey@example.test', 'phone' => '+256700000001',
            'arrival' => now('Africa/Kampala')->addWeek()->toDateString(), 'guests' => 2, 'duration' => 7];
        $route = route('accommodation.enquiry.store', ['kind' => 'package', 'selection' => 'custom-journey']);
        foreach (range(1, 6) as $attempt) {
            $this->post(route('accommodation.advance'), ['step' => 1])->assertSessionHasErrors('kind');
        }
        $this->post($route, $data + ['services' => ['Unknown option']])->assertSessionHasErrors('services.0');
        $this->post($route, $data + ['services' => ['Accommodation', 'Breakfast']])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertDatabaseHas('contact_messages', ['email' => 'journey@example.test']);
        self::assertStringContainsString('Accommodation, Breakfast', DB::table('contact_messages')->value('message'));
        Mail::assertSent(ContactFormMessage::class,
            fn ($mail) => $mail->hasTo('info@nasenyijewishcommunity.or.ug'));
    }

    public function test_staff_need_the_deposit_to_confirm_and_payment_or_an_agreement_to_check_in(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00', AccommodationBooking::ZONE));
        $this->settings(['pay_on_arrival' => true]);
        $staff = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $staff->id, 'permission' => 'reception']);
        $stay = $this->stay($this->room(), ['rooms' => 1, 'check_in' => '2026-12-15', 'check_out' => '2026-12-16']);
        $booking = app(AccommodationBooking::class)->reserve($stay, $this->guest(), [], (string) Str::uuid(), [], offline: true);
        $statusRoute = route('admin.accommodation.booking.status', $booking->id);

        $this->actingAs($staff)->patch($statusRoute, ['status' => 'confirmed'])->assertSessionHasErrors('status');
        app(AccommodationPayments::class)->record($booking->id, ['amount' => '12.00', 'method' => 'cash', 'reference' => 'test-deposit']);
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'status' => 'confirmed', 'paid_minor' => 1200]);

        $this->travelTo(AccommodationPolicy::arrival($stay['check_in']));
        $this->patch($statusRoute, ['status' => 'checked_in'])->assertSessionHasErrors('status');
        $this->patch($statusRoute, ['status' => 'checked_in', 'written_balance_agreement' => '1'])->assertSessionHasNoErrors();
        $saved = DB::table('accommodation_bookings')->find($booking->id);
        self::assertSame('checked_in', $saved->status);
        self::assertSame($staff->id, AccommodationBooking::decode($saved->quote)['written_balance_agreement']['verified_by']);
    }

    public function test_staff_can_edit_programmes_menu_and_photos_and_see_enquiries_in_notifications(): void
    {
        Mail::fake();
        $this->seed(HospitalityShowcaseSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $existing = DB::table('accommodation_catalog')->where('slug', 'shabbat-weekend')->where('kind', 'journey')->first();

        $this->post(route('admin.accommodation.save', 'journey'), [
            'id' => $existing->id, 'name' => 'Shabbat and community weekend', 'slug' => 'shabbat-weekend', 'description' => 'A weekend with the community.',
            'duration' => '3 days / 2 nights', 'display_rate' => 'USD 44', 'programme_text' => 'Friday | Guest welcome',
            'image' => '/media/headers/community.webp', 'published' => '1',
        ])->assertSessionHasNoErrors();
        $this->get(route('accommodation.journey', 'shabbat-weekend'))->assertOk()
            ->assertSee('Shabbat and community weekend')->assertSee('Guest welcome')->assertSee('/media/headers/community.webp');

        $this->post(route('admin.accommodation.save', 'menu'), [
            'name' => 'Garden plate', 'slug' => 'garden-plate', 'description' => 'Seasonal vegetables.',
            'category' => 'Ugandan kitchen', 'menu_item' => '1', 'price_ugx' => '12000', 'published' => '1',
            'image' => '/media/hospitality/salad.webp',
        ])->assertSessionHasNoErrors();
        $this->get(route('accommodation.page', 'kosher-meals'))->assertOk()->assertSee('Garden plate')->assertSee('12,000')->assertSee('salad.webp');

        $parameters = ['kind' => 'transfer', 'selection' => 'round-trip'];
        $input = ['name' => 'Test Guest', 'email' => 'visitor@example.test', 'phone' => '+256700000001', 'guests' => 2, 'origin' => 'Entebbe', 'destination' => 'Nasenyi',
            'arrival' => now(AccommodationBooking::ZONE)->addWeek()->toDateString()];
        $this->post(route('accommodation.enquiry.store', $parameters), $input)->assertSessionHasErrors('return_date');
        $this->post(route('accommodation.enquiry.store', $parameters), $input + [
            'return_date' => now(AccommodationBooking::ZONE)->addDays(9)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.notifications'))->assertOk()->assertDontSee('Round-Trip Transfers');
        $this->getJson(route('admin.notifications.pulse'))->assertJsonPath('unread', 0);
        $this->getJson(route('admin.accommodation.enquiries.pulse'))->assertJsonPath('unread', 1)
            ->assertJsonPath('website.0.label', 'New quotation · Round-Trip Transfers');
        $this->get(route('admin.accommodation.dashboard'))->assertOk()->assertSee('New quotation');
        $message = DB::table('contact_messages')->where('email', 'visitor@example.test')->value('id');
        $this->patch(route('admin.accommodation.enquiries.update', $message))->assertRedirect();
        $this->getJson(route('admin.accommodation.enquiries.pulse'))->assertJsonPath('unread', 0);
        Mail::assertSent(ContactFormMessage::class, fn ($mail) => $mail->hasTo(WebsiteAlerts::INBOX));
    }

    public function test_public_inboxes_share_smtp_and_keep_notifications_and_replies_in_their_own_channels(): void
    {
        app(AccommodationMail::class)->save([
            'smtp_host' => 'smtp.example.test', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
            'smtp_username' => WebsiteAlerts::INBOX, 'smtp_from' => WebsiteAlerts::INBOX, 'smtp_password' => 'test-only',
        ]);
        $transport = Mail::mailer('array');
        Mail::shouldReceive('build')->times(5)->withArgs(fn (array $config): bool => $config['host'] === 'smtp.example.test')
            ->andReturn($transport);

        $this->post(route('site.contact.store'), [
            'first_name' => 'Community', 'last_name' => 'Visitor', 'email' => 'website@example.test', 'message' => 'A question about community programmes.',
        ])->assertRedirectToRoute('site.contact');
        $contactUrl = route('accommodation.enquiry.store', ['kind' => 'contact', 'selection' => 'general']);
        $this->get(route('accommodation.contact'))->assertOk()->assertSee($contactUrl)->assertDontSee('Open the community contact form');
        $enquiry = ['name' => 'Accommodation Guest', 'email' => 'stay@example.test', 'subject' => 'Room availability', 'details' => 'Do you have a room this weekend?'];
        $this->post($contactUrl, $enquiry)->assertSessionHasErrors('phone');
        $this->post($contactUrl, $enquiry + ['phone' => '+256700000001'])->assertRedirectToRoute('accommodation.contact');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $website = ContactMessage::where('channel', 'website')->firstOrFail();
        $stay = ContactMessage::where('channel', 'accommodation')->firstOrFail();
        self::assertSame('+256700000001', $stay->phone);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.inbox.index'))->assertOk()->assertSee($website->name)->assertDontSee($stay->name);
        $this->get(route('admin.accommodation.enquiries.index'))->assertOk()->assertSee($stay->name)->assertDontSee($website->name);
        $this->get(route('admin.inbox.show', $stay))->assertNotFound();
        $this->get(route('admin.accommodation.enquiries.show', $website))->assertNotFound();
        $this->get(route('admin.accommodation.dashboard'))->assertSee('Accommodation enquiry · Room availability');
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('aria-label="Accommodation notifications"', false)
            ->assertSee('aria-live="polite">1</span>', false)
            ->assertSee('#accommodation-notifications', false);
        $this->getJson(route('admin.accommodation.enquiries.pulse'))->assertJsonPath('unread', 1)
            ->assertJsonPath('website.0.url', route('admin.accommodation.enquiries.show', $stay, absolute: false));
        $this->post(route('admin.accommodation.notifications.read'))->assertRedirectToRoute('admin.accommodation.dashboard');
        $this->getJson(route('admin.accommodation.enquiries.pulse'))->assertJsonPath('unread', 0);
        $this->assertDatabaseHas('contact_messages', ['id' => $website->id, 'read_at' => null]);

        foreach (['admin.inbox' => $website, 'admin.accommodation.enquiries' => $stay] as $inbox => $message) {
            $data = ['reply_key' => (string) Str::uuid(), 'reply' => 'Thank you. We are happy to help.'];
            $this->post(route($inbox.'.reply', $message), $data)->assertRedirectToRoute($inbox.'.show', $message);
            $this->post(route($inbox.'.reply', $message), $data)->assertRedirectToRoute($inbox.'.show', $message);
            $this->get(route($inbox.'.show', $message))->assertSee($data['reply'])->assertSee('Sent');
        }
        $this->assertDatabaseCount('contact_replies', 2);

        $emails = $transport->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage());
        $staffEmails = $emails->filter(fn ($email) => $email->getTo()[0]->getAddress() === WebsiteAlerts::INBOX);
        self::assertCount(2, $staffEmails);
        self::assertSame('Nasenyi Jewish Community', $staffEmails->first()->getFrom()[0]->getName());
        self::assertSame('Nasenyi Accommodation', $staffEmails->last()->getFrom()[0]->getName());
        $replies = $emails->filter(fn ($email) => $email->getTextBody() === 'Thank you. We are happy to help.')->values();
        self::assertSame(['website@example.test', 'stay@example.test'], $replies->map(fn ($email) => $email->getTo()[0]->getAddress())->all());
        self::assertSame(['Nasenyi Jewish Community', 'Nasenyi Accommodation'], $replies->map(fn ($email) => $email->getFrom()[0]->getName())->all());

        $reception = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $reception->id, 'permission' => 'reception']);
        $this->actingAs($reception)->get(route('admin.accommodation.enquiries.show', $stay))->assertOk();
        $this->get(route('admin.accommodation.enquiries.index'))->assertSee('aria-label="Accommodation notifications"', false);
        $this->get(route('admin.inbox.index'))->assertForbidden();
    }

    public function test_private_transfer_and_shabbat_enquiries_can_be_tracked_and_replied_to(): void
    {
        $arrival = now(AccommodationBooking::ZONE)->addWeek()->toDateString();
        $examples = [
            ['transfer', 'private', 'transfer@example.test', ['origin' => 'Entebbe', 'destination' => 'Nasenyi', 'time' => '14:30']],
            ['package', 'shabbat-weekend', 'shabbat@example.test', ['duration' => 3, 'services' => ['Accommodation']]],
        ];

        foreach ($examples as [$kind, $selection, $email, $extra]) {
            $parameters = compact('kind', 'selection');
            $this->get(route('accommodation.enquiry.show', $parameters))->assertOk()->assertSee('Send enquiry');
            $response = $this->post(route('accommodation.enquiry.store', $parameters), $extra + [
                'email' => $email, 'arrival' => $arrival, 'guests' => 2, 'details' => "Guest request for {$selection}.",
            ] + $this->guest());
            $enquiry = ContactMessage::where('email', $email)->firstOrFail();
            $response->assertRedirectToRoute('accommodation.enquiry.show', $parameters)->assertSessionHas('enquiry_reference', $enquiry->enquiry_reference);
            self::assertMatchesRegularExpression('/^ENQ-[A-F0-9]{24}$/', $enquiry->enquiry_reference);
            $this->get(route('accommodation.enquiry.show', $parameters))->assertSee($enquiry->enquiry_reference);
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('accommodation_bookings', 0);
        $first = ContactMessage::where('email', 'transfer@example.test')->firstOrFail();
        $second = ContactMessage::where('email', 'shabbat@example.test')->firstOrFail();
        $track = route('accommodation.enquiry.track');
        $access = route('accommodation.enquiry.access');
        $manage = route('accommodation.manage').'#track-enquiry';
        $this->get($track)->assertRedirect($manage);
        $this->post($access, ['enquiry_reference' => $first->enquiry_reference, 'enquiry_email' => $second->email])
            ->assertRedirect($manage)->assertSessionHasErrors('enquiry_reference');
        $this->get($track)->assertRedirect($manage);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.accommodation.enquiries.find'), ['enquiry_reference' => $first->enquiry_reference])
            ->assertRedirectToRoute('admin.accommodation.enquiries.show', $first);
        $this->get(route('admin.accommodation.enquiries.show', $first))->assertOk()->assertSee($first->enquiry_reference)->assertSee('Nasenyi');
        $this->post(route('admin.accommodation.enquiries.reference', $first))->assertSessionHas('status', 'Enquiry reference email queued for delivery.');
        $this->post(route('admin.accommodation.enquiries.reply', $first), [
            'reply_key' => (string) Str::uuid(), 'reply' => 'We can arrange a driver for your visit.',
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.logout'))->assertRedirect();

        $this->post($access, ['enquiry_reference' => strtolower($first->enquiry_reference), 'enquiry_email' => $first->email])
            ->assertStatus(303)->assertRedirect($track);
        $this->get($track)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee($first->enquiry_reference)
            ->assertSee('Guest request for private.')->assertSee('We can arrange a driver for your visit.')->assertDontSee($second->enquiry_reference);
        $this->post(route('accommodation.enquiry.close'))->assertRedirect($manage);
        $this->get($track)->assertRedirect($manage);
        $this->post($access, ['enquiry_reference' => $second->enquiry_reference, 'enquiry_email' => $second->email])->assertRedirect($track);
        $this->get($track)->assertSee('Awaiting reply')->assertSee('Guest request for shabbat-weekend.')->assertDontSee('We can arrange a driver');
        $this->travel(31)->minutes();
        $this->get($track)->assertRedirect($manage);

        $emails = Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($message) => $message->getOriginalMessage());
        self::assertCount(2, $emails->filter(fn ($email) => $email->getTo()[0]->getAddress() === WebsiteAlerts::INBOX));
        self::assertCount(2, $emails->filter(fn ($email) => $email->getTo()[0]->getAddress() === $first->email
            && str_contains((string) $email->getTextBody(), 'Enquiry reference: '.$first->enquiry_reference)));
        self::assertTrue($emails->contains(fn ($email) => $email->getTo()[0]->getAddress() === $second->email
            && str_contains((string) $email->getTextBody(), $second->enquiry_reference)));
        self::assertTrue($emails->contains(fn ($email) => $email->getSubject() === 'Nasenyi Accommodation — Enquiry '.$first->enquiry_reference
            && $email->getTextBody() === 'We can arrange a driver for your visit.'));
    }

    public function test_staff_reservations_hide_occupied_rooms_and_release_them_at_checkout(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00', AccommodationBooking::ZONE));
        $this->settings();
        $room = $this->room();
        $stay = $this->stay($room, ['rooms' => 1, 'check_in' => '2026-12-11', 'check_out' => '2026-12-13']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.accommodation.booking.store'), $stay + $this->guest() + ['key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $booking = DB::table('accommodation_bookings')->firstOrFail();
        app(AccommodationPayments::class)->record($booking->id, ['amount' => '80', 'method' => 'cash', 'reference' => 'test-room-payment']);
        $this->assertDatabaseHas('accommodation_bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->getJson(route('admin.accommodation.enquiries.pulse'))->assertJsonPath('website.0.url', route('admin.accommodation.booking', $booking->id, absolute: false));

        $this->get(route('accommodation.home'))->assertOk()->assertDontSee('Garden stay');
        $this->followingRedirects()->get(route('accommodation.rooms', $stay))->assertOk()->assertSee('No rooms available for these dates')->assertDontSee('Garden stay');
        $this->get(route('accommodation.booking', $stay))->assertOk()->assertDontSee('Garden stay');
        $this->get(route('admin.accommodation.section', 'inventory'))->assertOk()->assertSee('Reserved')->assertSee($booking->reference);
        $this->get(route('admin.accommodation.booking', $booking->id))->assertSee($this->guest()['email']);
        $this->post(route('admin.accommodation.booking.reply', $booking->id), ['reply_key' => (string) Str::uuid(), 'reply' => 'Your stay is confirmed.'])
            ->assertRedirectToRoute('admin.accommodation.booking', $booking->id);
        $this->assertDatabaseHas('contact_replies', ['accommodation_booking_id' => $booking->id, 'delivery' => 'sent']);

        $next = array_replace($stay, ['check_in' => '2026-12-13', 'check_out' => '2026-12-14']);
        $this->followingRedirects()->get(route('accommodation.rooms', $next))->assertOk()->assertSee('Garden stay');
        $this->travelTo(CarbonImmutable::parse('2026-12-13 10:59', AccommodationBooking::ZONE));
        $this->get(route('accommodation.home'))->assertOk()->assertDontSee('Garden stay');
        $this->get(route('admin.accommodation.section', 'inventory'))->assertOk()->assertSee($booking->reference);
        $this->travelTo(CarbonImmutable::parse('2026-12-13 11:00', AccommodationBooking::ZONE));
        $this->get(route('accommodation.home'))->assertOk()->assertSee('Garden stay');
        $this->get(route('admin.accommodation.section', 'inventory'))->assertOk()->assertSee('Available today')->assertDontSee($booking->reference);
        $this->assertDatabaseHas('accommodation_nights', ['booking_id' => $booking->id, 'night' => '2026-12-11']);
    }

    public function test_staff_can_reserve_meals_and_airport_transfers_with_guest_details(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00', AccommodationBooking::ZONE));
        $this->settings();
        $staff = User::factory()->create();
        DB::table('accommodation_staff')->insert(['user_id' => $staff->id, 'permission' => 'reception']);
        $this->actingAs($staff);

        foreach (['meal', 'transfer'] as $kind) {
            $id = $this->item($kind, ['capacity' => 8, 'luggage' => 4, 'concurrent' => 1, 'prices' => ['USD' => 2000]]);
            $reservation = $this->guest() + [
                'key' => (string) Str::uuid(), 'kind' => $kind, 'currency' => 'USD', 'service_date' => '2026-12-15',
                'adults' => 2, 'children' => 0, $kind.'_id' => $id, 'direction' => 'pickup', 'service_time' => '15:00',
            ];
            $this->post(route('admin.accommodation.booking.store'), array_replace($reservation, ['phone' => null]))->assertSessionHasErrors('phone');
            $this->post(route('admin.accommodation.booking.store'), $reservation)->assertSessionHasNoErrors();
            $record = DB::table('accommodation_bookings')->where('kind', $kind)->firstOrFail();
            self::assertSame($this->guest()['email'], AccommodationBooking::guest($record)['email']);
            $this->assertDatabaseHas('accommodation_orders', ['booking_id' => $record->id, 'kind' => $kind, 'item_id' => $id]);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_refund_entitlement_uses_east_africa_check_in_and_inclusive_deadlines(): void
    {
        $booking = (object) ['status' => 'confirmed', 'check_in' => '2026-12-20',
            'quote' => json_encode(['balance_due_at' => '2026-12-17T14:00:00+03:00', 'check_in_time' => '14:00'])];
        $checkIn = AccommodationPolicy::arrival($booking->check_in);
        self::assertSame(100, AccommodationPolicy::refundPercent($booking, $checkIn->subDays(7)));
        self::assertSame(50, AccommodationPolicy::refundPercent($booking, $checkIn->subDays(7)->addSecond()));
        self::assertSame(50, AccommodationPolicy::refundPercent($booking, $checkIn->subHours(72)));
        self::assertSame(0, AccommodationPolicy::refundPercent($booking, $checkIn->subHours(72)->addSecond()));
    }

    private function settings(array $values = []): void
    {
        SiteSetting::factory()->create(['key' => 'accommodation', 'value' => json_encode($values + ['notice_email' => false])]);
    }

    private function room(int $units = 1, array $overrides = []): int
    {
        $id = DB::table('accommodation_room_types')->insertGetId($overrides + [
            'slug' => 'garden-stay', 'name' => 'Garden stay', 'description' => 'A published test room.', 'capacity' => 2,
            'prices' => json_encode(['USD' => 4000, 'UGX' => 150000]), 'published' => true, 'featured' => true,
        ]);
        foreach (range(1, $units) as $unit) {
            DB::table('accommodation_rooms')->insert(['room_type_id' => $id, 'label' => ($overrides['slug'] ?? 'G').'-'.$unit, 'status' => 'ready']);
        }

        return $id;
    }

    private function item(string $kind, array $options): int
    {
        return DB::table('accommodation_catalog')->insertGetId([
            'kind' => $kind, 'slug' => 'available-'.$kind, 'name' => 'Available '.$kind, 'description' => 'A published test service.',
            'data' => json_encode($options), 'published' => true,
        ]);
    }

    private function stay(int $room, array $overrides = []): array
    {
        return $overrides + ['kind' => 'room', 'room_type_id' => $room, 'currency' => 'USD', 'rooms' => 2, 'adults' => 2, 'children' => 0,
            'check_in' => '2026-12-13', 'check_out' => '2026-12-15'];
    }

    private function guest(): array
    {
        return ['name' => 'Test Guest', 'email' => 'test-guest@example.test', 'phone' => '+256700000001'];
    }
}
