<?php

namespace App\Jobs;

use App\Models\ContactMessage;
use App\Services\AccommodationBooking;
use App\Services\AccommodationMail;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SendContactReply implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $uniqueFor = 3600;

    public function __construct(public int $replyId)
    {
        $this->onQueue('website-alerts');
    }

    public function uniqueId(): string
    {
        return (string) $this->replyId;
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AccommodationMail $mail): void
    {
        $record = DB::table('contact_replies')->where('id', $this->replyId);
        $reply = $record->first();
        if ($reply === null || $reply->delivery === 'sent') {
            return;
        }
        if (! $mail->canDeliver()) {
            throw new RuntimeException('The website mail transport is unavailable.');
        }

        if ($reply->accommodation_booking_id !== null) {
            $booking = DB::table('accommodation_bookings')->find($reply->accommodation_booking_id);
            if ($booking === null) {
                return;
            }
            $recipient = AccommodationBooking::guest($booking)['email'] ?? null;
            $sender = AccommodationMail::ACCOMMODATION_SENDER;
            $subject = "{$sender} — Reservation {$booking->reference}";
        } else {
            $contact = ContactMessage::find($reply->contact_message_id);
            if ($contact === null) {
                return;
            }
            $recipient = $contact->email;
            $accommodation = $contact->channel === ContactMessage::ACCOMMODATION;
            $sender = $accommodation ? AccommodationMail::ACCOMMODATION_SENDER : AccommodationMail::COMMUNITY_SENDER;
            $subject = $accommodation ? "{$sender} — Enquiry {$contact->enquiry_reference}" : "{$sender} — Website message #{$contact->id}";
        }

        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->failed(null);

            return;
        }
        $mail->mailer($sender)->raw(Crypt::decryptString($reply->body), fn (Message $message) => $message
            ->to($recipient)->subject($subject));
        $record->update(['delivery' => 'sent', 'updated_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('contact_replies')->where('id', $this->replyId)->where('delivery', '!=', 'sent')
            ->update(['delivery' => 'failed', 'updated_at' => now()]);
    }
}
