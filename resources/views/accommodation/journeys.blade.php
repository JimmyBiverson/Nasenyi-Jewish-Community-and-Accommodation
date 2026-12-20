<section class="ac-flow">
    @php($journeys = \App\Services\HospitalityPresentation::journeys())
    <div class="ac-showcase-intro">
        <div class="ac-editorial-intro">
            <h2>Beyond the Ordinary Journey</h2>
            <p>Some journeys are remembered for the places visited. Others are remembered for the people met along the way.</p>
            <p>Spend a weekend observing Shabbat, discover Jewish life in eastern Uganda, explore the countryside or dedicate part of your holiday to supporting local initiatives.</p>
            <p>Our travel packages allow you to shape your visit around your interests, schedule and budget. Choose from short weekend escapes, cultural visits, organised excursions and extended stays.</p>
            <p>Standard accommodation is <strong>USD 22 per room per night</strong>. Meals, transportation and other services are itemised separately. Programmes and rates are subject to confirmation.</p>
            <div class="ac-actions">
                @if(isset($journeys['custom-journey']))<a class="ac-button ac-gold" href="{{ route('accommodation.enquiry.show',['kind'=>'package','selection'=>'custom-journey']) }}">Build Your Own Journey</a>@endif
                <a class="ac-button ac-light" href="{{ asset('media/nasenyi-travel-packages.pdf') }}" download>Download travel brochure (PDF)</a>
            </div>
        </div>
        <x-accommodation.photo :photo="$journeys['custom-journey']['photo'] ?? null" />
    </div>
    <div class="ac-grid ac-journey-grid">
        @foreach($journeys as $slug => $journey)
            <article class="ac-panel ac-editorial-card ac-image-card">
                <x-accommodation.photo :photo="$journey['photo'] ?? null" />
                <p class="ac-kicker">{{ $journey['duration'] }}</p>
                <h3>{{ $journey['name'] }}</h3><p>{{ $journey['tagline'] }}</p>
                <p class="ac-price">{{ $journey['price'] }} @unless($slug === 'custom-journey')<small>room only</small>@endunless</p>
                <a class="ac-button ac-light" href="{{ route('accommodation.journey',$slug) }}">View {{ $journey['name'] }}</a>
            </article>
        @endforeach
    </div>
    <section class="ac-panel">
        <h2>Compare packages</h2>
        <table class="ac-editorial-table">
            <thead><tr><th scope="col">Package</th><th scope="col">Duration</th><th scope="col">Ideal for</th></tr></thead>
            <tbody>@foreach($journeys as $slug => $journey)
                <tr><th scope="row"><a href="{{ route('accommodation.journey',$slug) }}">{{ $journey['name'] }}</a></th><td>{{ $journey['duration'] }}</td><td>{{ $journey['audience'] }}</td></tr>
            @endforeach</tbody>
        </table>
    </section>
</section>
