<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use stdClass;

class AccommodationDocument
{
    public static function canIssueTickets(stdClass $booking): bool
    {
        return in_array($booking->status, ['confirmed', 'checked_in', 'checked_out', 'completed'], true);
    }

    public function orders(stdClass $booking): Builder
    {
        return DB::table('accommodation_orders as service')
            ->join('accommodation_catalog as item', 'item.id', '=', 'service.item_id')
            ->where('service.booking_id', $booking->id)
            ->whereIn('service.kind', ['meal', 'transfer'])
            ->select('service.*', 'item.name')
            ->orderBy('service.service_date')->orderBy('service.slot_start')->orderBy('service.id');
    }

    public function tickets(stdClass $booking): Collection
    {
        if (! self::canIssueTickets($booking)) {
            return collect();
        }

        return $this->orders($booking)->whereNotIn('service.status', ['requested', 'cancelled'])->get();
    }

    public static function ticketLink(stdClass $booking, ?int $order = null): string
    {
        return URL::temporarySignedRoute('accommodation.ticket', now()->addDays(7),
            ['reference' => $booking->reference, 'ticket' => $order ?? 'stay'], absolute: false);
    }

    public function serviceDetails(stdClass $order): array
    {
        $lines = ['Service: '.$order->name, 'Date: '.$order->service_date.' (EAT)'];
        if ($order->kind === 'meal') {
            return [...$lines, 'Meals reserved: '.$order->quantity];
        }

        if ($order->slot_start) {
            $lines[] = 'Scheduled time: '.CarbonImmutable::parse($order->slot_start, 'UTC')
                ->setTimezone(AccommodationBooking::ZONE)->format('g:i A').' EAT';
        }
        $details = $order->details ? AccommodationBooking::decode(Crypt::decryptString($order->details)) : [];
        foreach (['direction' => 'Journey', 'flight' => 'Flight', 'pickup' => 'Pickup', 'destination' => 'Destination'] as $key => $label) {
            if (filled($details[$key] ?? null)) {
                $lines[] = "{$label}: ".($key === 'direction' ? Str::headline($details[$key]) : $details[$key]);
            }
        }

        return $lines;
    }

    public function ticket(stdClass $booking, string $ticket): Response
    {
        abort_unless(self::canIssueTickets($booking), 404);

        if ($ticket === 'stay') {
            abort_unless($booking->check_in && $booking->check_out, 404);
            $quote = AccommodationBooking::decode($booking->quote);
            $title = 'Accommodation ticket';
            $details = ['Room: '.($quote['room_name'] ?? 'Accommodation'),
                'Check-in: '.$booking->check_in.' '.($quote['check_in_time'] ?? '14:00').' EAT',
                'Check-out: '.$booking->check_out.' '.($quote['check_out_time'] ?? '11:00').' EAT'];
        } else {
            $order = $this->orders($booking)->where('service.id', $ticket)
                ->whereNotIn('service.status', ['requested', 'cancelled'])->firstOrFail();
            $title = $order->kind === 'transfer' ? 'Airport transfer ticket' : 'Meal ticket';
            $details = $this->serviceDetails($order);
        }

        $lines = ['Nasenyi Jewish Community', $title, '', 'Reservation: '.$booking->reference,
            'Guest: '.AccommodationBooking::guest($booking)['name'], ...$details];

        return $this->attachment($this->pdf($lines), 'application/pdf', $booking->reference.'-ticket-'.$ticket.'.pdf');
    }

    public function download(stdClass $booking, string $type): Response
    {
        if ($type === 'calendar') {
            abort_unless($booking->check_in && $booking->check_out, 404);
            $start = str_replace('-', '', $booking->check_in);
            $end = str_replace('-', '', $booking->check_out);
            $stamp = now('UTC')->format('Ymd\\THis\\Z');
            $calendar = implode("\r\n", ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Nasenyi//Accommodation//EN', 'BEGIN:VEVENT',
                'UID:'.$booking->reference.'@nasenyijewishcommunity.or.ug', 'DTSTAMP:'.$stamp,
                'DTSTART;VALUE=DATE:'.$start, 'DTEND;VALUE=DATE:'.$end, 'SUMMARY:Nasenyi accommodation',
                'END:VEVENT', 'END:VCALENDAR', '']);

            return $this->attachment($calendar, 'text/calendar; charset=utf-8', $booking->reference.'.ics');
        }
        $receipt = $type === 'receipt';
        abort_if($receipt && $booking->paid_minor < 1, 404);
        $quote = AccommodationBooking::decode($booking->quote);
        $guest = AccommodationBooking::guest($booking);
        $lines = ['Nasenyi Jewish Community', $receipt ? 'Accommodation payment receipt' : 'Accommodation booking invoice',
            '', 'Reservation: '.$booking->reference, 'Guest: '.$guest['name'], 'Status: '.str_replace('_', ' ', $booking->status)];
        if ($booking->check_in) {
            $lines[] = 'Stay: '.$booking->check_in.' to '.$booking->check_out;
            $lines[] = ($quote['room_name'] ?? 'Accommodation').'  x '.($quote['rooms'] ?? 0);
        }
        $lines[] = '';
        foreach ($quote['services'] ?? [] as $line) {
            $lines[] = $line['date'].'  '.$line['name'].'  '.AccommodationBooking::money($line['amount_minor'], $booking->currency);
        }
        $lines[] = 'Reservation total: '.AccommodationBooking::money($booking->total_minor, $booking->currency);
        $lines[] = 'Confirmed net payments: '.AccommodationBooking::money($booking->paid_minor, $booking->currency);
        $lines[] = 'Balance: '.AccommodationBooking::money(max(0, $booking->total_minor - $booking->paid_minor), $booking->currency);
        if ($booking->paid_minor < $booking->total_minor && isset($quote['balance_due_at'])) {
            $lines[] = 'Balance deadline: '.CarbonImmutable::parse($quote['balance_due_at'])->format('j M Y, g:i A').' EAT';
        }
        if ($receipt) {
            $lines[] = '';
            foreach (DB::table('accommodation_payments')->where('booking_id', $booking->id)->whereIn('status', ['paid', 'refunded'])->orderBy('id')->get() as $payment) {
                $lines[] = $payment->reference.'  '.$payment->status.'  '.AccommodationBooking::money($payment->amount_minor, $payment->currency);
            }
        }

        return $this->attachment($this->pdf($lines), 'application/pdf', $booking->reference.'-'.$type.'.pdf');
    }

    public function policy(string $terms): Response
    {
        $policy = str_replace(["\r\n", "\t"], ["\n", '    |    '], $terms);
        $policy = preg_replace('/\n{2,}(?!\d+\. |Additional accommodation terms)(?=\S)/', "\n", $policy);
        $lines = explode("\n", $policy);
        array_splice($lines, 2, 0, ['Version: '.AccommodationPolicy::version($terms), '']);

        return $this->attachment($this->pdf($lines), 'application/pdf', 'nasenyi-booking-policy.pdf');
    }

    private function attachment(string $content, string $mime, string $name): Response
    {
        return response($content, headers: ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function pdf(array $lines): string
    {
        $lines = collect($lines)->flatMap(fn (string $line) => explode("\n", wordwrap(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $line), 87, "\n")))->all();
        $pages = array_chunk($lines, 42);
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'];
        $children = [];
        foreach ($pages as $index => $page) {
            $pageId = $index * 2 + 4;
            $streamId = $pageId + 1;
            $children[] = $pageId.' 0 R';
            $stream = "BT /F1 11 Tf 16 TL 48 785 Td\n";
            foreach ($page as $line) {
                $ascii = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $line) : false;
                $text = $ascii === false ? preg_replace('/[^\x20-\x7E]/', '?', $line) : $ascii;
                $stream .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text).") Tj T*\n";
            }
            $stream .= 'ET';
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$streamId} 0 R >>";
            $objects[$streamId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $children).'] /Count '.count($children).' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $offset = strlen($pdf);

        return $pdf."xref\n0 ".(count($objects) + 1)."\n{$xref}trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$offset}\n%%EOF\n";
    }
}
