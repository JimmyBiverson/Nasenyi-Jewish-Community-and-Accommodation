<?php

namespace App\Jobs;

use App\Services\AccommodationBooking;
use App\Services\AccommodationDocument;
use App\Services\AccommodationMail;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendAccommodationNotice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct(public string $eventKey)
    {
        $this->onQueue('accommodation');
    }

    public function uniqueId(): string
    {
        return $this->eventKey;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AccommodationMail $mail, AccommodationDocument $documents): void
    {
        $notice = DB::table('accommodation_notices')->where('event_key', $this->eventKey)->first();
        if (! $notice || $notice->delivery !== 'pending') {
            return;
        }
        $settings = AccommodationBooking::settings();
        $staff = str_ends_with($notice->event_key, ':staff');
        if (($staff && blank($settings['notice_staff_email'])) || (! $staff && ! $settings['notice_email'] && $notice->event !== 'booking_link')) {
            DB::table('accommodation_notices')->where('id', $notice->id)->update(['delivery' => 'disabled']);

            return;
        }
        $booking = DB::table('accommodation_bookings')->where('id', $notice->booking_id)->firstOrFail();
        $label = Str::headline($notice->event);
        $custom = $settings['notice_templates'][$notice->event] ?? null;
        $subject = $custom ?: ($notice->event === 'booking_link' ? 'Access your Nasenyi reservation' : "Nasenyi Accommodation — {$label}");
        $link = $staff ? route('admin.accommodation.booking', $booking->id) : $this->publicUrl(AccommodationBooking::link($booking));
        $recipient = $staff ? $settings['notice_staff_email'] : AccommodationBooking::guest($booking)['email'];
        if (blank($recipient)) {
            DB::table('accommodation_notices')->where('id', $notice->id)->update(['delivery' => 'disabled']);

            return;
        }
        if (! $mail->canDeliver()) {
            return;
        }
        $body = "Reservation {$booking->reference}\nStatus: ".Str::headline($booking->status)."\n\nView reservation: {$link}\n";
        $quote = AccommodationBooking::decode($booking->quote);
        if (! $staff && $booking->check_in) {
            $body .= "\nCheck-in: {$booking->check_in}\nCheck-out: {$booking->check_out}\n";
        }
        if (! $staff && in_array($notice->event, ['confirmed', 'payment_verified', 'arrival_reminder', 'booking_link'], true)
            && AccommodationDocument::canIssueTickets($booking)) {
            if ($booking->check_in) {
                $body .= "\nAccommodation ticket: ".$this->publicUrl(AccommodationDocument::ticketLink($booking))."\n";
            }
            foreach ($documents->tickets($booking) as $ticket) {
                $body .= "\n{$ticket->name} ({$ticket->service_date}) ticket: ".$this->publicUrl(AccommodationDocument::ticketLink($booking, $ticket->id))."\n";
            }
        }
        $orderId = explode(':', $notice->event_key, 3)[2] ?? '';
        if (! $staff && ctype_digit($orderId) && ($notice->event === 'service_added' || Str::startsWith($notice->event, ['meal_', 'transfer_']))) {
            $order = $documents->orders($booking)->where('service.id', $orderId)->first();
            if ($order !== null) {
                $body .= "\n".implode("\n", $documents->serviceDetails($order))."\nService status: ".Str::headline($order->status)."\n";
                if (AccommodationDocument::canIssueTickets($booking) && ! in_array($order->status, ['requested', 'cancelled'], true)) {
                    $body .= 'Service ticket: '.$this->publicUrl(AccommodationDocument::ticketLink($booking, $order->id))."\n";
                }
            }
        }
        if (! $staff && $notice->event === 'reservation_requested' && $booking->status === 'pending') {
            $contact = $settings['contact_email'] ?: 'info@nasenyijewishcommunity.or.ug';
            $required = AccommodationBooking::money($booking->deposit_minor, $booking->currency);
            $body .= "\nTo confirm your reservation, contact {$contact} for official payment instructions. Amount required to confirm: {$required}.\n";
        }
        if (! $staff && in_array($notice->event, ['confirmed', 'payment_verified', 'payment_due'], true) && isset($quote['balance_due_at']) && $booking->paid_minor < $booking->total_minor) {
            $deadline = CarbonImmutable::parse($quote['balance_due_at'])->format('j M Y, g:i A');
            $balance = AccommodationBooking::money($booking->total_minor - $booking->paid_minor, $booking->currency);
            $body .= "\nOutstanding balance: {$balance}. Due by {$deadline} EAT.\n";
        }
        $mail->mailer()->raw($body, fn (Message $message) => $message->to($recipient)->subject($subject));
        DB::table('accommodation_notices')->where('id', $notice->id)->update(['delivery' => 'sent', 'updated_at' => now()]);
    }

    private function publicUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    public function failed(?\Throwable $exception): void
    {
        DB::table('accommodation_notices')->where('event_key', $this->eventKey)->where('delivery', 'pending')
            ->update(['delivery' => 'failed', 'updated_at' => now()]);
    }
}
