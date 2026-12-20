<?php

namespace App\Jobs;

use App\Models\ContactMessage;
use App\Services\AccommodationMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use RuntimeException;

class SendAccommodationEnquiryAcknowledgement implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $enquiryId, public string $topic = 'your accommodation enquiry')
    {
        $this->onQueue('accommodation');
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(AccommodationMail $mail): void
    {
        $enquiry = ContactMessage::where('channel', ContactMessage::ACCOMMODATION)->find($this->enquiryId);
        if ($enquiry === null) {
            return;
        }
        if (! $mail->canDeliver()) {
            throw new RuntimeException('The website mail transport is unavailable.');
        }

        $reference = $enquiry->enquiry_reference;
        $tracker = route('accommodation.manage').'#track-enquiry';
        $body = "We received your request for {$this->topic}.\n\nEnquiry reference: {$reference}\n"
            ."To check for feedback, open {$tracker} and enter this reference and the email address you used.\n\n"
            .'The reservations team will contact you about availability and pricing.';
        $mail->mailer()->raw($body, fn (Message $message) => $message->to($enquiry->email)
            ->subject("Nasenyi Accommodation — {$reference} received"));
    }
}
