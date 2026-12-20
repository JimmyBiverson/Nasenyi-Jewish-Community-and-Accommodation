<?php

use App\Jobs\SendAccommodationNotice;
use App\Jobs\SendVisitorNotifications;
use App\Services\AccommodationBooking;
use App\Services\ContactReplies;
use App\Services\PesapalClient;
use App\Services\VisitorMetrics;
use App\Services\WebsiteAlerts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(WebsiteAlerts::retryPending(...))->name('website-alert-email')->everyMinute()->withoutOverlapping();
Schedule::call(ContactReplies::retryPending(...))->name('contact-reply-email')->everyMinute()->withoutOverlapping()
    ->when(fn (): bool => Schema::hasTable('contact_replies'));

Schedule::job(new SendVisitorNotifications)->everyMinute()->when(
    fn (): bool => VisitorMetrics::settings()['email']
        && DB::table('visitor_notification_logs')->where('kind', 'email')->where('delivery', 'pending')->exists()
);

Schedule::call(function (): void {
    $cutoff = now()->subDays(VisitorMetrics::settings()['retention_days']);
    DB::table('visitor_sessions')->where('last_seen', '<', $cutoff)->select('id')
        ->chunkById(500, fn ($rows) => DB::table('visitor_sessions')->whereIn('id', $rows->pluck('id'))->where('last_seen', '<', $cutoff)->delete());
    DB::table('analytics_visitors')->where('last_seen', '<', $cutoff)->delete();
})->name('visitor-analytics-retention')->daily()->withoutOverlapping();

Artisan::command('accommodation:register-ipn', function (PesapalClient $client): void {
    $this->info($client->registerIpn('accommodation.ipn'));
})->purpose('Register the separate public accommodation IPN with Pesapal');

Schedule::call(function (): void {
    app(AccommodationBooking::class)->expire();
    DB::table('accommodation_notices')->where('delivery', 'pending')->where('created_at', '<', now()->subMinutes(2))
        ->orderBy('id')->limit(50)->pluck('event_key')->each(fn ($key) => SendAccommodationNotice::dispatch($key));
})->name('accommodation-holds-and-notices')->everyMinute()->withoutOverlapping()
    ->when(fn (): bool => Schema::hasTable('accommodation_bookings'));

Schedule::call(function (): void {
    $today = now(AccommodationBooking::ZONE)->addDay()->toDateString();
    $service = app(AccommodationBooking::class);
    $service->anonymizeUnpaidGuests();
    $fourDaysAway = now(AccommodationBooking::ZONE)->addDays(4)->toDateString();
    DB::table('accommodation_bookings')->whereIn('check_in', [$today, $fourDaysAway])->where('status', 'confirmed')
        ->whereColumn('paid_minor', '<', 'total_minor')->select('id', 'check_in', 'quote')->lazyById(100)
        ->each(function ($row) use ($service, $today, $fourDaysAway): void {
            $quote = AccommodationBooking::decode($row->quote);
            if ($row->check_in === (isset($quote['balance_due_at']) ? $fourDaysAway : $today)) {
                $service->notice($row->id, 'payment_due', $row->check_in);
            }
        });
    foreach (['check_in' => 'arrival_reminder', 'check_out' => 'departure_reminder'] as $field => $event) {
        DB::table('accommodation_bookings')->whereIn('status', ['confirmed', 'checked_in'])->where($field, $today)
            ->select('id')->lazyById(100)->each(fn ($row) => $service->notice($row->id, $event, $today));
    }
    $service->activeOrders()->where('service.service_date', $today)->where('service.status', '!=', 'requested')
        ->whereIn('booking.status', ['confirmed', 'checked_in'])->orderBy('service.id')
        ->get(['service.id', 'service.booking_id', 'service.kind'])->each(
            fn ($row) => $service->notice($row->booking_id, $row->kind.'_reminder', (string) $row->id)
        );
})->name('accommodation-reminders')->dailyAt('09:00')->timezone(AccommodationBooking::ZONE)->withoutOverlapping()
    ->when(fn (): bool => Schema::hasTable('accommodation_bookings'));
