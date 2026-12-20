@php
    $confirmed = \App\Services\AccommodationDocument::canIssueTickets($booking);
    $active = in_array($booking->status,\App\Services\AccommodationBooking::ACTIVE,true);
    $balance = max(0,$booking->total_minor-$booking->paid_minor);
    $doc = fn ($type) => \Illuminate\Support\Facades\URL::temporarySignedRoute('accommodation.document',now()->addHour(),['document'=>$type,'reference'=>$booking->reference],absolute:false);
@endphp
<x-accommodation.layout :title="$confirmed?'Booking Confirmation':'Reservation Status'" intro="Review your reservation details and next steps." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.progress',['step'=>5])
        @include('accommodation.errors')
        <section @class(['ac-feedback ac-result','ac-result-confirmed'=>$confirmed])>
            <div aria-hidden="true" class="ac-result-icon">{{ $confirmed?'✓':'·' }}</div>
            <div><h2>{{ $confirmed ? 'Your reservation is confirmed' : (in_array($booking->status,['expired','cancelled','no_show'],true) ? \Illuminate\Support\Str::headline($booking->status).' reservation' : 'Your reservation is pending') }}</h2>
                <p>Booking reference <strong>{{ $booking->reference }}</strong></p></div>
        </section>
        <div class="ac-split ac-confirmation">
            <div class="ac-flow">
                <section class="ac-panel"><h2>Booking summary</h2>
                    <dl class="ac-breakdown"><div><dt>Guest</dt><dd>{{ $details['name'] }}</dd></div><div><dt>Email</dt><dd>{{ $details['email'] }}</dd></div>
                        <div><dt>Reservation status</dt><dd>{{ \Illuminate\Support\Str::headline($booking->status) }}</dd></div>
                        <div><dt>Payment status</dt><dd>{{ \Illuminate\Support\Str::headline($booking->payment_status) }}</dd></div>
                        <div><dt>Guests</dt><dd>{{ $booking->adults }} adults · {{ $booking->children }} children</dd></div>
                        @if($booking->check_in)<div><dt>Check-in</dt><dd>{{ $booking->check_in }} · {{ $quote['check_in_time'] ?? $settings['check_in_time'] }} EAT</dd></div>
                        <div><dt>Check-out</dt><dd>{{ $booking->check_out }} · {{ $quote['check_out_time'] ?? $settings['check_out_time'] }} EAT</dd></div>@endif
                        <div><dt>Amount paid</dt><dd>{{ \App\Services\AccommodationBooking::money($booking->paid_minor,$booking->currency) }}</dd></div>
                        @if($balance && isset($quote['balance_due_at']))<div><dt>Balance due</dt><dd>{{ \Carbon\CarbonImmutable::parse($quote['balance_due_at'])->format('j M Y, g:i A') }} EAT</dd></div>@endif
                        <div class="ac-total"><dt>Outstanding balance</dt><dd>{{ \App\Services\AccommodationBooking::money($balance,$booking->currency) }}</dd></div>
                    </dl>
                </section>
                <section class="ac-panel"><h2>Rooms and services</h2>@include('accommodation.breakdown')
                    @foreach($quote['services'] as $service)<p>{{ $service['date'] }} · {{ $service['name'] }} @if(isset($service['direction'])) · {{ \Illuminate\Support\Str::headline($service['direction']) }} @endif</p>@endforeach
                    @if(($confirmed && $booking->check_in) || $tickets->isNotEmpty())
                        <h3>Download your tickets</h3>
                        <ul>
                            @if($confirmed && $booking->check_in)
                                <li><a href="{{ \App\Services\AccommodationDocument::ticketLink($booking) }}">Accommodation ticket (PDF)</a></li>
                            @endif
                            @foreach($tickets as $ticket)
                                <li><a href="{{ \App\Services\AccommodationDocument::ticketLink($booking, $ticket->id) }}">{{ $ticket->name }} · {{ $ticket->service_date }}@if($ticket->slot_start) · {{ \Carbon\CarbonImmutable::parse($ticket->slot_start, 'UTC')->setTimezone(\App\Services\AccommodationBooking::ZONE)->format('g:i A') }} EAT @endif (PDF)</a></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                @if($confirmed && $active && $booking->kind==='room' && $addOns->flatten()->isNotEmpty())
                    <section class="ac-panel"><h2>Add meals or a transfer</h2>
                        <form method="post" action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.addon.quote') }}" class="ac-form-grid">@csrf
                            <label>Service<select name="item_id" required>
                                @foreach($addOns as $kind=>$items)
                                    @if($items->isNotEmpty())<optgroup label="{{ $kind==='meal'?'Meals':'Airport transfers' }}">
                                        @foreach($items as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
                                    </optgroup>@endif
                                @endforeach
                            </select></label>
                            <label>Date<input type="date" name="service_date" min="{{ now('Africa/Kampala')->toDateString() }}" max="{{ $booking->check_out }}" required></label>
                            <label>Transfer time (EAT)<input type="time" name="transfer_time"></label>
                            <label>Direction for transfers<select name="direction"><option value="pickup">Pickup</option><option value="drop_off">Drop-off</option></select></label>
                            <label>Flight number<input name="flight" maxlength="20"></label>
                            <label>Luggage pieces<input name="luggage" type="number" min="0" max="60"></label>
                            <div class="ac-wide"><button class="ac-button">Review additional service</button></div>
                        </form>
                    </section>
                @endif
                @if($active || $booking->paid_minor > 0)
                    <section class="ac-panel"><h2>Reservation requests</h2>
                        <form method="post" action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.request') }}" class="ac-flow">@csrf
                            <label>Request type<select name="kind">@if($active)<option value="amendment">Modify Reservation</option><option value="services">Add a transfer or meals</option><option value="cancellation">Request Cancellation</option>@endif
                                @if($booking->paid_minor > 0)<option value="refund">Request Refund</option>@endif</select></label>
                            <label>Details<textarea name="details" required maxlength="1500" rows="3"></textarea></label>
                            <button class="ac-button">Send request</button>
                        </form>
                    </section>
                @endif
            </div>
            <aside class="ac-aside">
                <section class="ac-panel"><h2>Manage booking</h2><div class="ac-flow">
                    <a class="ac-button ac-light" href="{{ $doc('invoice') }}">Download invoice</a>
                    @if($booking->paid_minor>0)<a class="ac-button ac-light" href="{{ $doc('receipt') }}">Download payment receipt</a>@endif
                    @if($confirmed && $booking->check_in)<a class="ac-button ac-light" href="{{ $doc('calendar') }}">Add stay to calendar</a>@endif
                    @if($active && $online && $balance)
                        <form method="post" action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.pay') }}" class="ac-flow">@csrf
                            <select name="portion" aria-label="Payment amount">@if($booking->paid_minor<$booking->deposit_minor)<option value="deposit">Pay the deposit</option>@endif<option value="balance">Pay the balance</option></select>
                            <button class="ac-button ac-gold">Continue to Pesapal</button>
                        </form>
                    @endif
                    <a href="{{ route('accommodation.contact') }}">Contact support</a>
                </div></section>
                <section class="ac-panel ac-flow"><h2>Booking policies</h2>
                    @if(isset($details['terms_snapshot']))<a href="{{ $doc('terms') }}" download>Download the terms you accepted</a>@endif
                    <a href="{{ route('accommodation.page','policies') }}">Read the current booking and cancellation terms</a>
                </section>
            </aside>
        </div>
    </div>
</x-accommodation.layout>
