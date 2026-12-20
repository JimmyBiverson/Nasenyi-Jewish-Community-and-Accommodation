<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;
use Throwable;

class AccommodationPayments
{
    public function __construct(private PesapalClient $client, private AccommodationBooking $bookings) {}

    public function available(?string $currency = null): bool
    {
        return AccommodationBooking::settings()['online_payments'] && $this->client->accommodationConfigured()
            && ($currency === null || in_array($currency, $this->client->currencies(), true));
    }

    public function start(stdClass $booking, string $portion): string
    {
        if (! $this->available($booking->currency)) {
            throw ValidationException::withMessages(['payment' => 'Online payment is currently unavailable.']);
        }

        $this->bookings->expire();
        $payment = DB::transaction(function () use ($booking, $portion): stdClass {
            $fresh = DB::table('accommodation_bookings')->where('id', $booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($fresh->status, ['pending', 'awaiting_payment', 'confirmed', 'checked_in'], true)
                || ($fresh->expires_at && $fresh->expires_at <= now()->toDateTimeString())) {
                throw ValidationException::withMessages(['payment' => 'This reservation can no longer accept online payment.']);
            }
            $existing = DB::table('accommodation_payments')->where('booking_id', $booking->id)
                ->whereIn('status', ['submitting', 'pending', 'submission_review'])->first();
            if ($existing) {
                if ($existing->status !== 'pending' || ! $existing->checkout_url) {
                    throw ValidationException::withMessages(['payment' => 'A payment is being checked. Contact the accommodation team if it remains pending.']);
                }

                return $existing;
            }
            $due = $portion === 'deposit' && $fresh->paid_minor < $fresh->deposit_minor ? $fresh->deposit_minor : $fresh->total_minor;
            $amount = $due - $fresh->paid_minor;
            if ($amount < 1) {
                throw ValidationException::withMessages(['payment' => 'This reservation has no outstanding payment.']);
            }
            $id = DB::table('accommodation_payments')->insertGetId([
                'booking_id' => $fresh->id, 'reference' => 'ACM-'.Str::uuid(), 'method' => 'pesapal', 'status' => 'submitting',
                'currency' => $fresh->currency, 'amount_minor' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('accommodation_payments')->find($id);
        }, 3);
        if ($payment->checkout_url) {
            return $payment->checkout_url;
        }
        try {
            $response = $this->client->startAccommodation($payment->reference, $payment->currency, $payment->amount_minor,
                AccommodationBooking::guest($booking), AccommodationBooking::link($booking));
            DB::table('accommodation_payments')->where('id', $payment->id)->where('status', 'submitting')->update([
                'tracking_id' => $response['trackingId'], 'checkout_url' => $response['checkoutUrl'],
                'status' => 'pending', 'updated_at' => now(),
            ]);

            return $response['checkoutUrl'];
        } catch (Throwable $exception) {
            DB::table('accommodation_payments')->where('id', $payment->id)->where('status', 'submitting')
                ->update(['status' => 'submission_review', 'updated_at' => now()]);
            report(new RuntimeException('Accommodation payment submission requires reconciliation.'));

            throw ValidationException::withMessages(['payment' => 'The provider could not start checkout. The team can reconcile the payment from your reservation.']);
        }
    }

    public function verify(string $reference, string $tracking): ?stdClass
    {
        if (! Str::isUuid($tracking) || ! preg_match('/^ACM-[0-9a-f-]{36}$/D', $reference)) {
            return null;
        }

        $attempt = DB::table('accommodation_payments')->where('reference', $reference)->where('method', 'pesapal')->first();
        if (! $attempt || ($attempt->tracking_id && $attempt->tracking_id !== strtolower($tracking))) {
            return null;
        }
        $data = $this->client->transaction($tracking);
        if (($data['merchant_reference'] ?? null) !== $attempt->reference || ($data['currency'] ?? null) !== $attempt->currency
            || Donation::minorUnits($data['amount'] ?? '', $attempt->currency) !== (int) $attempt->amount_minor) {
            return null;
        }
        $state = match ((string) ($data['status_code'] ?? '')) {
            '1' => 'paid', '2' => 'failed', '3' => 'reversed', default => null,
        };
        $event = DB::transaction(function () use ($attempt, $tracking, $data, $state): ?string {
            $booking = DB::table('accommodation_bookings')->where('id', $attempt->booking_id)->lockForUpdate()->firstOrFail();
            $payment = DB::table('accommodation_payments')->where('id', $attempt->id)->lockForUpdate()->firstOrFail();
            if (! $state || $payment->status === $state || $payment->status === 'reversed' || ($payment->status === 'paid' && $state !== 'reversed')) {
                return null;
            }
            DB::table('accommodation_payments')->where('id', $payment->id)->update([
                'status' => $state, 'tracking_id' => strtolower($tracking),
                'confirmation' => Str::limit((string) ($data['confirmation_code'] ?? ''), 150, ''), 'updated_at' => now(),
            ]);
            $this->recalculate($booking);

            return match ($state) {
                'paid' => 'payment_verified', 'failed' => 'payment_failed', default => 'payment_reversed'
            };
        }, 3);
        if ($event) {
            $this->bookings->notice($attempt->booking_id, $event, (string) $attempt->id);
        }

        return DB::table('accommodation_bookings')->find($attempt->booking_id);
    }

    public function record(int $bookingId, array $data): void
    {
        $payment = DB::transaction(function () use ($bookingId, $data): ?int {
            $booking = DB::table('accommodation_bookings')->where('id', $bookingId)->lockForUpdate()->firstOrFail();
            $reference = 'OFF-'.strtoupper($data['reference']);
            if (DB::table('accommodation_payments')->where('booking_id', $bookingId)->where('reference', $reference)->exists()) {
                return null;
            }
            if (DB::table('accommodation_payments')->where('reference', $reference)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This payment reference has already been recorded.']);
            }
            $amount = Donation::minorUnits($data['amount'], $booking->currency);
            $refund = $data['method'] === 'refund';
            $limit = $refund ? $booking->paid_minor : $booking->total_minor - $booking->paid_minor;
            if ($amount === null || $amount < 1 || $amount > $limit) {
                throw ValidationException::withMessages(['amount' => 'Enter a valid amount within the available balance.']);
            }
            if (! $refund && DB::table('accommodation_payments')->where('booking_id', $bookingId)
                ->whereIn('status', ['pending', 'submitting', 'submission_review'])->exists()) {
                throw ValidationException::withMessages(['amount' => 'Reconcile the open online payment before recording another payment.']);
            }
            $id = DB::table('accommodation_payments')->insertGetId([
                'booking_id' => $bookingId, 'reference' => $reference, 'method' => $data['method'],
                'status' => $refund ? 'refunded' : 'paid', 'currency' => $booking->currency,
                'amount_minor' => $amount, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recalculate($booking);

            return $id;
        }, 3);
        if ($payment) {
            $this->bookings->notice($bookingId, $data['method'] === 'refund' ? 'refund_recorded' : 'payment_verified', (string) $payment);
        }
    }

    private function recalculate(stdClass $booking): void
    {
        $payments = DB::table('accommodation_payments')->where('booking_id', $booking->id);
        $net = max(0, (clone $payments)->where('status', 'paid')->sum('amount_minor')
            - (clone $payments)->where('status', 'refunded')->sum('amount_minor'));
        $active = in_array($booking->status, AccommodationBooking::ACTIVE, true)
            && (! $booking->expires_at || $booking->expires_at > now()->toDateTimeString());
        $status = $net >= $booking->total_minor ? 'paid' : ($net > 0 ? 'partial' : 'unpaid');
        if ($net > 0 && ! $active && in_array($booking->status, ['expired', 'cancelled', 'pending', 'awaiting_payment', 'no_show'], true)) {
            $status = 'review';
        }
        $updates = ['paid_minor' => $net, 'payment_status' => $status, 'updated_at' => now()];
        if ($active && $net >= $booking->deposit_minor && in_array($booking->status, ['pending', 'awaiting_payment'], true)) {
            $updates += ['status' => 'confirmed', 'expires_at' => null];
        }
        DB::table('accommodation_bookings')->where('id', $booking->id)->update($updates);
    }
}
