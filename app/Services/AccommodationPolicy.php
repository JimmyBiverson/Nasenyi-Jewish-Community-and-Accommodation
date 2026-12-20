<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use stdClass;

class AccommodationPolicy
{
    public const DEPOSIT_BPS = 3000;

    public const CHECK_IN = '14:00';

    public const CHECK_OUT = '11:00';

    public static function current(array $settings): string
    {
        $terms = trim(file_get_contents(resource_path('views/accommodation/booking-terms.txt')));
        $additional = trim((string) $settings['policy']);

        return $additional === '' ? $terms : $terms."\n\nAdditional accommodation terms\n\n".$additional;
    }

    public static function version(string $terms): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $terms));
    }

    public static function arrival(string $date, string $time = self::CHECK_IN): CarbonImmutable
    {
        return CarbonImmutable::parse("$date $time", AccommodationBooking::ZONE);
    }

    public static function refundPercent(stdClass $booking, CarbonImmutable $notice): ?int
    {
        $quote = AccommodationBooking::decode($booking->quote);
        if (! isset($quote['balance_due_at']) || ! $booking->check_in) {
            return null;
        }

        $arrival = self::arrival($booking->check_in, $quote['check_in_time']);

        return match (true) {
            $booking->status === 'no_show' => 0,
            $notice <= $arrival->subDays(7) => 100,
            $notice <= $arrival->subHours(72) => 50,
            default => 0,
        };
    }
}
