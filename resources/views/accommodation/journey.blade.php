@php($visual = $journey['photo'] ?? null)
<x-accommodation.layout :title="$journey['name']" :intro="$journey['tagline']" :image="$visual['image'] ?? null">
    <div class="ac-wrap ac-section ac-split">
        <div class="ac-flow">
            <section class="ac-panel">
                <x-accommodation.photo :photo="$visual" ratio="wide" />
                <p class="ac-kicker">{{ $journey['duration'] }}</p>
                <h2>{{ $journey['tagline'] }}</h2>
                <p>{{ $journey['intro'] }}</p>
            </section>
            @if($journey['programme'])
                <section class="ac-panel">
                    <h2>{{ match($slug) {'community-impact'=>'Focus areas','uganda-discovery'=>'Suggested excursions','jewish-festivals'=>'Festival programme highlights','extended-stay'=>'Room-only rates',default=>'Sample itinerary'} }}</h2>
                    <dl class="ac-programme">@foreach($journey['programme'] as $label => $item)
                        <div><dt>{{ $label }}</dt><dd>{{ $item }}</dd></div>
                    @endforeach</dl>
                </section>
            @endif
            <section class="ac-panel">
                <h2>What’s included</h2><p>{{ $journey['included'] }}</p>
                <h3>Charged separately</h3><p>{{ $journey['excluded'] }}</p>
            </section>
        </div>
        <aside class="ac-aside"><section class="ac-panel ac-flow">
            <h2>Plan this visit</h2>
            <p class="ac-price">{{ $journey['price'] }} @unless($slug === 'custom-journey')<small>room only</small>@endunless</p>
            <p>Our team will confirm the dates, availability and any additional charges in writing.</p>
            <a class="ac-button ac-gold" href="{{ route('accommodation.enquiry.show',['kind'=>'package','selection'=>$slug]) }}">{{ match($slug) {'custom-journey'=>'Design Your Own Journey','community-impact'=>'Apply to Volunteer','jewish-festivals'=>'Register Your Interest','extended-stay'=>'Enquire About Extended Stays',default=>'Request a Quotation'} }}</a>
            @if($slug !== 'custom-journey')<a class="ac-button ac-light" href="{{ route('accommodation.rooms') }}#availability">Check Room Availability</a>@endif
            <a href="{{ route('accommodation.page','packages') }}">Compare travel packages</a>
        </section></aside>
    </div>
</x-accommodation.layout>
