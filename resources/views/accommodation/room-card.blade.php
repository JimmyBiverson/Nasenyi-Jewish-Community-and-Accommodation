@php
    $sample = \App\Services\HospitalityPresentation::sample($room->slug);
    $photos = \App\Services\AccommodationBooking::decode($room->images);
    $prices = \App\Services\AccommodationBooking::decode($room->prices);
    $currency = $search['currency'] ?? 'USD';
    if (!isset($prices[$currency]) && $prices) $currency = array_key_first($prices);
    $price = $room->display_price ?? $prices[$currency] ?? null;
    $params = ($dated ?? false) ? \Illuminate\Support\Arr::only($search,['check_in','check_out','adults','children','rooms','currency']) : [];
    $roomUrl = route('accommodation.room', $room->slug);
@endphp
<article class="ac-card ac-room-card">
    <a class="ac-card-photo" href="{{ $roomUrl }}" aria-label="View {{ $room->name }}">
        @if($photos)<img src="{{ \App\Support\PublicImage::rendition($photos[0], 800, 640) }}" alt="{{ $room->name }}" loading="lazy" decoding="async" width="560" height="315">@else<span class="ac-photo-placeholder">Nasenyi<br>Accommodation</span>@endif
        @if($sample)<span class="ac-tag">Illustrative room</span>@elseif($room->featured)<span class="ac-tag">Featured room</span>@endif
    </a>
    <div class="ac-card-body">
        <div class="ac-room-meta"><span>{{ $room->category ?: 'Rooms and suites' }}</span>@if($dated ?? false)<span class="ac-available">Available for your dates</span>@endif</div>
        <h3>{{ $room->name }}</h3>
        <p>{{ \Illuminate\Support\Str::limit($room->description, 145) }}</p>
        <div class="ac-card-amenities"><span>Up to {{ $room->capacity }} guests</span>@foreach(array_slice(\App\Services\AccommodationBooking::decode($room->amenities),0,2) as $item)<span>{{ $item }}</span>@endforeach</div>
        @if($price !== null)<p class="ac-price">{{ \App\Services\AccommodationBooking::money($price,$currency) }} <small>{{ ($dated ?? false) ? 'average per night' : 'per night' }}</small></p>@endif
        <div class="ac-actions"><a class="ac-button ac-light" href="{{ $roomUrl }}">View details</a>
            @if($sample)<a class="ac-button" href="{{ route('accommodation.contact') }}">Ask about rooms</a>
            @elseif($params)
                <form method="post" action="{{ route('accommodation.advance') }}">
                    @csrf
                    @foreach(['step'=>1, 'kind'=>'room', 'room_type_id'=>$room->id] + $params as $name=>$value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="ac-button">Book room</button>
                </form>
            @else<a class="ac-button" href="{{ $roomUrl }}#room-booking">Check dates</a>@endif
        </div>
    </div>
</article>
