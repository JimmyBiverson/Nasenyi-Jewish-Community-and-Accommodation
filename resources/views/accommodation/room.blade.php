@php
    $settings = \App\Services\AccommodationBooking::settings();
    $sample = \App\Services\HospitalityPresentation::sample($room->slug);
    $photos = \App\Services\AccommodationBooking::decode($room->images);
    $prices = \App\Services\AccommodationBooking::decode($room->prices);
    $currency = isset($prices[$search['currency']]) ? $search['currency'] : (array_key_first($prices) ?? $search['currency']);
    $search['currency'] = $currency;
@endphp
<x-accommodation.layout :title="$room->name" :intro="\Illuminate\Support\Str::limit($room->description, 150)" :image="$photos[0] ?? null" :settings="$settings"
    :noindex="!\App\Services\HospitalityPresentation::indexableRoom($room->slug)">
    <div class="ac-wrap ac-section">
        <nav aria-label="Breadcrumb" class="ac-breadcrumb"><a href="{{ route('accommodation.home') }}">Accommodation</a><span>›</span><a href="{{ route('accommodation.rooms') }}">Rooms</a><span>›</span><span>{{ $room->name }}</span></nav>
        <div class="ac-split">
            <div class="ac-flow">
                @if($photos)
                    <div class="ac-gallery" data-ac-gallery>
                        <a href="{{ $photos[0] }}" data-ac-full><img src="{{ \App\Support\PublicImage::rendition($photos[0], 800) }}" alt="{{ $room->name }}" width="900" height="520" decoding="async" loading="lazy" data-ac-photo></a>
                        @if(count($photos)>1)
                            <div class="ac-thumbnails">@foreach($photos as $photo)<button type="button" data-ac-thumb="{{ $photo }}" aria-pressed="{{ $loop->first?'true':'false' }}" aria-label="Show photo {{ $loop->iteration }}"><img src="{{ $photo }}" alt="" loading="lazy" width="105" height="70"></button>@endforeach</div>
                        @endif
                        <dialog class="ac-dialog" aria-label="{{ $room->name }} photograph"><form method="dialog"><button class="ac-button">Close</button></form><img alt="{{ $room->name }}"></dialog>
                    </div>
                @else <div class="ac-card-photo ac-photo-placeholder" aria-hidden="true">Nasenyi Accommodation</div> @endif
                <div class="ac-tile-grid"><span>Up to {{ $room->capacity }} guests</span>@if($room->beds)<span>{{ $room->beds }}</span>@endif @if($room->size)<span>{{ $room->size }} m²</span>@endif</div>
                <section class="ac-panel"><h2>Room description</h2><p class="ac-prose">{{ $room->description }}</p></section>
                <section class="ac-panel"><h2>Room features and amenities</h2><div class="ac-tile-grid">@forelse(\App\Services\AccommodationBooking::decode($room->amenities) as $amenity)<span>{{ $amenity }}</span>@empty<p>Ask the accommodation team about room facilities.</p>@endforelse</div></section>
                <section class="ac-panel"><h2>Stay information</h2><p>Check-in from {{ \App\Services\AccommodationPolicy::CHECK_IN }} EAT. Check-out by {{ \App\Services\AccommodationPolicy::CHECK_OUT }} EAT.</p>
                    <p>Stay length from {{ $room->min_nights }} to {{ $room->max_nights }} nights.</p><a href="{{ route('accommodation.page','policies') }}">Read booking policies</a></section>
                @if($rates->isNotEmpty())<section class="ac-panel"><h2>Seasonal rates</h2><ul>@foreach($rates as $rate)<li>{{ $rate->name }} · {{ $rate->starts_on }} to {{ $rate->ends_on }} @if($rate->weekends_only) · Weekends @endif</li>@endforeach</ul></section>@endif
            </div>
            <aside class="ac-aside ac-sticky" id="room-booking">
                <section class="ac-panel">
                    @if($sample)
                        <h2>Room preview</h2>
                        <p>This example uses illustrative photography. Contact the accommodation team for actual rooms, stay details and availability.</p>
                        <a class="ac-button ac-gold" href="{{ route('accommodation.contact') }}">Ask about availability</a>
                    @else
                    @if(isset($prices[$currency]))<p class="ac-price">{{ \App\Services\AccommodationBooking::money($prices[$currency],$currency) }} <small>base nightly rate</small></p>@endif
                    <h2>Check availability and book</h2>
                    <div class="ac-calendar-title"><a href="{{ route('accommodation.room',['slug'=>$room->slug,'month'=>$month->subMonth()->format('Y-m')]) }}" aria-label="Previous month">‹</a><strong>{{ $month->format('F Y') }}</strong><a href="{{ route('accommodation.room',['slug'=>$room->slug,'month'=>$month->addMonth()->format('Y-m')]) }}" aria-label="Next month">›</a></div>
                    <div class="ac-calendar" aria-label="Nightly availability">
                        @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $label)<small>{{ $label }}</small>@endforeach
                        @for($i=1;$i<$month->dayOfWeekIso;$i++)<span aria-hidden="true"></span>@endfor
                        @foreach($calendar as $number=>$available)<span @class(['ac-free'=>$available,'ac-full'=>!$available]) aria-label="{{ $number }} {{ $available?'available':'unavailable' }}">{{ $number }}</span>@endforeach
                    </div>
                    <p class="ac-muted">Green dates have a room available. Final availability depends on your stay and party size.</p>
                    @include('accommodation.errors')
                    @include('accommodation.search',['bookRoom'=>true,'formId'=>'room-availability','searchTitle'=>'Your stay','searchButton'=>'Continue to booking'])
                    @endif
                </section>
            </aside>
        </div>
        @if($related->isNotEmpty())<section class="ac-section"><h2>Explore other rooms</h2>
            @component('accommodation.carousel',['label'=>'related rooms']) @foreach($related as $room)<div class="swiper-slide">@include('accommodation.room-card')</div>@endforeach @endcomponent
        </section>@endif
        <div class="ac-service-pair ac-section"><section class="ac-panel"><h2>Kosher meal options</h2><a href="{{ route('accommodation.page','kosher-meals') }}">Explore meals</a></section><section class="ac-panel"><h2>Airport pickup</h2><a href="{{ route('accommodation.page','airport-transfers') }}">Find a transfer</a></section></div>
    </div>
    <div class="ac-mobile-book"><a class="ac-button ac-gold" href="#room-booking">{{ $sample ? 'Ask about availability' : 'Check dates and book' }}</a></div>
    @include('accommodation.cta')
</x-accommodation.layout>
