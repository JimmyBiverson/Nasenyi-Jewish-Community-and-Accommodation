@php($currency = $quote['currency'])
<dl class="ac-breakdown">
    @if($quote['room_name'])<div><dt>{{ $quote['room_name'] }} · {{ $quote['rooms'] }} room(s) × {{ count($quote['nights']) }} night(s)</dt><dd>{{ \App\Services\AccommodationBooking::money($quote['room_minor'],$currency) }}</dd></div>@endif
    @foreach(collect($quote['services'])->groupBy('name') as $service=>$lines)
        <div><dt>{{ $service }} × {{ $lines->sum('quantity') }}</dt><dd>{{ \App\Services\AccommodationBooking::money($lines->sum('amount_minor'),$currency) }}</dd></div>
    @endforeach
    @if($quote['discount_minor'])<div><dt>Discount</dt><dd>−{{ \App\Services\AccommodationBooking::money($quote['discount_minor'],$currency) }}</dd></div>@endif
    @if($quote['tax_minor'])<div><dt>Taxes and fees</dt><dd>{{ \App\Services\AccommodationBooking::money($quote['tax_minor'],$currency) }}</dd></div>@endif
    <div class="ac-total"><dt>Total</dt><dd>{{ \App\Services\AccommodationBooking::money($quote['total_minor'],$currency) }}</dd></div>
    @if($quote['deposit_minor']<$quote['total_minor'])<div><dt>Deposit</dt><dd>{{ \App\Services\AccommodationBooking::money($quote['deposit_minor'],$currency) }}</dd></div>@endif
</dl>
