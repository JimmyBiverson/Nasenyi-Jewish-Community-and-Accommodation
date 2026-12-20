@props(['title', 'intro' => '', 'image' => null, 'slides' => [], 'private' => false, 'noindex' => false, 'heroHome' => false, 'settings' => null])
@php
    $settings ??= \App\Services\AccommodationBooking::settings();
    $visualSlot = match (true) {
        $heroHome => 'home',
        request()->routeIs('accommodation.rooms') => 'rooms',
        request()->routeIs('accommodation.privacy') => 'privacy',
        request()->routeIs('accommodation.page') => request()->route('page'),
        default => null,
    };
    $heroPhoto = !$private && $visualSlot && !$slides ? \App\Services\HospitalityPresentation::photo('hero-'.$visualSlot) : null;
    $heroImages = array_values(array_filter($slides ?: [$heroPhoto['image'] ?? $image ?? '/media/community/hero-dji0916.webp']));
    $sections = ['airport-transfers' => 'Airport transfers', 'kosher-meals' => 'Kosher meals', 'packages' => 'Packages', 'gallery' => 'Gallery', 'policies' => 'Booking policies'];
@endphp
<x-site-layout :title="$title" :description="$intro ?: 'Accommodation, airport transfers and meals with the Nasenyi Jewish Community.'" :image="$heroImages[0]" :noindex="$private || $noindex">
    @if(!$private && $heroHome)
        <script type="application/ld+json">{!! \Illuminate\Support\Js::encode([
            '@context'=>'https://schema.org','@type'=>'LodgingBusiness','name'=>$settings['hero_title'],
            'url'=>route('accommodation.home'),'description'=>$settings['hero_intro'],'image'=>url($heroImages[0]),
            'address'=>['@type'=>'PostalAddress','addressLocality'=>'Nasenyi','addressRegion'=>'Budaka District','addressCountry'=>'UG'],
        ] + array_filter(['email'=>$settings['contact_email'],'telephone'=>$settings['contact_phone']])) !!}</script>
    @endif
    <div class="ac-site" @if($private) data-accommodation-private @endif @unless($private || !$settings['animations']) data-ac-motion @endunless>
        <div class="ac-nav">
            <div class="ac-wrap ac-nav-inner">
                <a class="ac-nav-brand" href="{{ route('accommodation.home') }}">Nasenyi Accommodation</a>
                <nav aria-label="Accommodation">
                    <a href="{{ route('accommodation.rooms') }}" @if(request()->routeIs('accommodation.rooms','accommodation.room')) aria-current="page" @endif>Rooms</a>
                    @foreach($sections as $url=>$name)
                        <a href="{{ route('accommodation.page', $url) }}" @if(request()->route('page') === $url) aria-current="page" @endif>{{ $name }}</a>
                    @endforeach
                    <a href="{{ route('accommodation.manage') }}">My booking</a>
                </nav>
                <a href="{{ route('accommodation.rooms') }}#availability" class="ac-button ac-gold ac-nav-cta">Book your stay</a>
            </div>
        </div>
        <section @class(['ac-banner', 'ac-banner-large' => $heroHome]) @if(count($heroImages) > 1) data-hero data-hero-interval="8500" @endif>
            <div class="ac-banner-media" aria-hidden="true">
                @foreach($heroImages as $photo)
                    @php($banner = \App\Support\PublicImage::banner($photo))
                    <picture>
                        @if($banner['narrow'])
                            <source media="(max-width: 720px)" {{ $loop->first ? 'srcset' : 'data-slide-srcset' }}="{{ $banner['narrow'] }}">
                        @endif
                        <img {{ $loop->first ? 'src' : 'data-slide-src' }}="{{ $banner['source'] }}" alt="" decoding="async"
                            @class(['is-active' => $loop->first]) data-slide @if($loop->first) fetchpriority="high" @endif>
                    </picture>
                @endforeach
            </div>
            <div class="ac-wrap ac-banner-copy">
                <p class="ac-kicker">{{ $heroHome ? 'Nasenyi Jewish Community' : 'Nasenyi Accommodation' }}</p>
                <h1>{{ $title }}</h1>
                @if($intro)<p class="ac-intro">{{ $intro }}</p>@endif
                @if(!$slides && filled($heroPhoto['credit'] ?? null))<a class="ac-banner-credit" href="{{ $heroPhoto['credit'] }}" target="_blank" rel="noopener noreferrer">Illustrative photo</a>@endif
                @if($heroHome)
                    <div class="ac-actions"><a class="ac-button ac-gold" href="#availability">Book your stay</a><a class="ac-button ac-outline" href="#stay">Explore accommodation</a></div>
                    <div class="ac-highlights"><span>Rooms and suites</span><span>Kosher meal options</span><span>Airport transfers</span><span>Community experiences</span></div>
                @endif
            </div>
            @if(count($heroImages) > 1)
                <div class="ac-hero-controls" data-hero-controls hidden>
                    <button type="button" data-slide-prev aria-label="Previous photo">‹</button>
                    @foreach($heroImages as $photo)<button type="button" data-slide-to="{{ $loop->index }}" aria-label="Show photo {{ $loop->iteration }}" aria-pressed="{{ $loop->first ? 'true':'false' }}">●</button>@endforeach
                    <button type="button" data-slide-pause aria-label="Pause slideshow">Ⅱ</button><button type="button" data-slide-next aria-label="Next photo">›</button>
                </div>
            @endif
        </section>
        {{ $slot }}
        <div class="ac-links">
            <div class="ac-wrap"><strong>Nasenyi Accommodation</strong><nav aria-label="Accommodation assistance">
                <a href="{{ route('accommodation.page','policies') }}">Booking policies</a><a href="{{ route('accommodation.page','faqs') }}">FAQs</a>
                <a href="{{ route('accommodation.contact') }}">Contact</a><a href="{{ route('accommodation.manage') }}">Manage my booking</a>
            </nav></div>
        </div>
    </div>
</x-site-layout>
