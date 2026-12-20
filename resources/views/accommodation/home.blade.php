@php($settings = \App\Services\AccommodationBooking::settings())
<x-accommodation.layout :title="$settings['hero_title']" :intro="$settings['hero_intro']" :slides="$settings['hero_images']" :settings="$settings" :hero-home="true">
    <div class="ac-wrap ac-float-search">@include('accommodation.search')</div>
    <section class="ac-wrap ac-section ac-editorial-intro" id="stay">
        <p class="ac-kicker"><span lang="he" dir="rtl">ברוכים הבאים</span> — Welcome</p>
        <h2>Jewish Hospitality in the Heart of Uganda</h2>
        <p>Our accommodation experience is inspired by the Jewish tradition of Hachnasat Orchim — welcoming guests with warmth, dignity and kindness.</p>
        <p>Whether you are visiting for religious observance, cultural exploration, volunteering, research, business or leisure, we invite you to experience the beauty of our community and the richness of Jewish life in Uganda.</p>
        <p>Discover our traditions, enjoy our hospitality and create meaningful memories in a welcoming environment.</p>
        <p><strong>Come as a guest. Leave as family.</strong></p>
    </section>
    <div>
    @foreach($settings['sections'] as $section)
        @if($section === 'rooms')
            <section class="ac-wrap ac-section ac-feature" data-ac-reveal>
                <div class="ac-feature-copy"><p class="ac-kicker">Our accommodation</p><h2>Your Home Away from Home</h2><p>Surrounded by the peaceful rural landscape of Nasenyi, our accommodation offers a place for individual travellers, couples, families and organised groups to rest and reconnect.</p><p>Standard accommodation is <strong>USD 22 per room per night</strong>. Meals and transportation can be arranged separately.</p><a class="ac-button ac-light" href="{{ route('accommodation.rooms') }}">View rooms and suites</a></div>
                @if($featured->isEmpty())
                    <div class="ac-panel"><h3>Planning a visit?</h3><p>Room availability will appear here as rooms are published.</p><a class="ac-button" href="{{ route('accommodation.contact') }}">Contact the accommodation team</a></div>
                @else
                    @component('accommodation.carousel',['label'=>'featured rooms','columns'=>3,'autoplay'=>$settings['carousel_autoplay']])
                        @foreach($featured as $room)<div class="swiper-slide">@include('accommodation.room-card')</div>@endforeach
                    @endcomponent
                @endif
            </section>
        @elseif($section === 'amenities' && $settings['amenities'])
            <section class="ac-band" data-ac-reveal><div class="ac-wrap"><h2>During your stay</h2><div class="ac-tile-grid">@foreach($settings['amenities'] as $amenity)<span>{{ $amenity }}</span>@endforeach</div></div></section>
        @elseif($section === 'services')
            <section class="ac-wrap ac-section ac-service-pair" aria-label="Additional services" data-ac-reveal>
                @foreach(['transfer'=>['Airport pickup and transfers','airport-transfers','Explore airport transfers'],'meal'=>['Kosher meals','kosher-meals','Explore meal options']] as $kind=>[$name,$slug,$action])
                    @php($service = $collections[$kind]->first())
                    <article class="ac-panel ac-service-preview">
                        @php($servicePhoto = $service?->image ?: (\App\Services\HospitalityPresentation::photo('hero-'.$slug)['image'] ?? null))
                        @if($servicePhoto)<img src="{{ $servicePhoto }}" alt="" loading="lazy">@endif
                        <div><p class="ac-kicker">{{ $kind === 'transfer' ? 'Transportation' : 'Dining' }}</p><h2>{{ $name }}</h2>
                            @if($service)<p>{{ \Illuminate\Support\Str::limit($service->description,175) }}</p>@endif
                            <a class="ac-button ac-gold" href="{{ route('accommodation.page',$slug) }}">{{ $action }}</a>
                        </div>
                    </article>
                @endforeach
            </section>
        @elseif(in_array($section,['packages','experiences','gallery','testimonials','faq'],true))
            @php($kind = match($section) { 'packages'=>'package','experiences'=>'experience','testimonials'=>'testimonial',default=>$section })
            @if($kind === 'package')
                <section class="ac-wrap ac-section ac-feature" data-ac-reveal>
                    <div class="ac-feature-copy"><p class="ac-kicker">Travel packages</p><h2>Beyond the Ordinary Journey</h2><p>Spend a Shabbat weekend, explore eastern Uganda or plan a longer visit.</p><a class="ac-button ac-light" href="{{ route('accommodation.page','packages') }}">Compare travel packages</a></div>
                    <div class="ac-grid">@foreach(array_slice(\App\Services\HospitalityPresentation::journeys(), 0, 2, true) as $slug=>$journey)<article class="ac-panel ac-editorial-card ac-image-card"><x-accommodation.photo :photo="$journey['photo'] ?? null" /><h3>{{ $journey['name'] }}</h3><p>{{ $journey['duration'] }}</p><a href="{{ route('accommodation.journey',$slug) }}">View itinerary</a></article>@endforeach</div>
                </section>
            @endif
            @if($collections[$kind]->isNotEmpty())
                <section class="ac-wrap ac-section" data-ac-reveal>
                    <div class="ac-section-heading"><h2>{{ match($kind) { 'package'=>'Hospitality packages','experience'=>'Community experiences','testimonial'=>'Guest testimonials','faq'=>'Frequently asked questions',default=>'Accommodation gallery' } }}</h2></div>
                    @if($kind === 'faq')
                        <div class="ac-faq">@foreach($collections[$kind] as $item)<details class="ac-panel"><summary>{{ $item->name }}</summary><p>{{ $item->description }}</p></details>@endforeach</div>
                    @else
                        @component('accommodation.carousel',['label'=>$section,'columns'=>3,'autoplay'=>$settings['carousel_autoplay']])
                            @foreach($collections[$kind] as $item)<div class="swiper-slide">@include('accommodation.item-card')</div>@endforeach
                        @endcomponent
                    @endif
                </section>
            @endif
        @endif
    @endforeach
    </div>
    <section class="ac-wrap ac-section ac-service-pair">
        <article class="ac-panel"><h2>Stay Connected to Your Traditions</h2><p>We recognise the importance of maintaining Jewish traditions while travelling.</p><p>Guests visiting Nasenyi may enquire about Shabbat arrangements, Jewish dietary requirements, synagogue services, religious learning and festival celebrations.</p><p>We encourage guests with specific religious or personal requirements to communicate with our accommodation team before arrival so that appropriate arrangements can be made.</p></article>
        <article class="ac-panel"><h2>More Than Just a Place to Stay</h2><p>At Nasenyi, accommodation is an invitation to experience community, heritage and belonging.</p><p>From peaceful mornings to meaningful conversations and shared traditions, we hope your stay becomes a memorable part of your journey.</p><p>We look forward to welcoming you.</p></article>
    </section>
    @include('accommodation.cta')
</x-accommodation.layout>
