<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#092A73">
    <title>{{ $siteTitle }}</title>
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="robots" content="{{ $noindex || ! \App\Support\SiteSeo::canIndex() ? 'noindex,nofollow' : 'index,follow' }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="icon" href="{{ $favicon }}" type="{{ $faviconType }}">
    <link rel="apple-touch-icon" href="{{ url($logo) }}">
    @if(parse_url($social['url'], PHP_URL_PATH) === '/media/brand/nasenyi-share-logo-a66aaae.png')
        @php
            $social = \App\Support\SocialImage::make('/media/brand/icon-512.png', $siteName);
        @endphp
    @endif
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:type" content="{{ $kind }}">
    <meta property="og:title" content="{{ $siteTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:logo" content="{{ url($logo) }}">
    <meta property="og:image" content="{{ $social['url'] }}">
    @if($social['secureUrl'])
        <meta property="og:image:secure_url" content="{{ $social['secureUrl'] }}">
    @endif
    <meta property="og:image:type" content="{{ $social['type'] }}">
    @if($social['width'] && $social['height'])
        <meta property="og:image:width" content="{{ $social['width'] }}">
        <meta property="og:image:height" content="{{ $social['height'] }}">
    @endif
    <meta property="og:image:alt" content="{{ $social['alt'] }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $siteTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $social['url'] }}">
    <meta name="twitter:image:alt" content="{{ $social['alt'] }}">
    <script type="application/ld+json">{!! Illuminate\Support\Js::encode($organization) !!}</script>
    @foreach($structuredData as $schema)
        <script type="application/ld+json">{!! Illuminate\Support\Js::encode($schema) !!}</script>
    @endforeach
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if(request()->routeIs('accommodation.*'))
        @vite(['resources/css/accommodation.css', 'resources/js/accommodation.js'])
    @endif
    @fonts
    @vite('resources/css/site-editorial.css')
</head>
<body @if(request()->is('about-us', 'public/about-us')) data-story-page="about" @endif style="--post-image-ratio: {{ str_replace(':', ' / ', $blogImageRatio) }}; --post-image-fit: {{ $blogImageFit }}">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <div class="scroll-progress" data-scroll-progress aria-hidden="true"></div>
    <header class="site-header" data-header>
        <div class="wrapper header-inner">
            <a class="site-brand" href="{{ route('site.home') }}" aria-label="{{ $siteName }} home">
                <img src="{{ $displayLogo }}" alt="" width="52" height="52" decoding="async">
                <span><strong>{{ $brandPrimary }}</strong><small>{{ $brandSecondary }}</small></span>
            </a>
            <a class="button button-gold mobile-donate" href="{{ route('donations.show') }}">Donate</a>
            <button class="menu-button" type="button" aria-controls="main-navigation" aria-expanded="false" data-menu-toggle hidden>
                <span class="menu-icon" aria-hidden="true"></span> Menu
            </button>
            <div class="navigation-panel" data-menu-panel>
                <div class="navigation-clip">
                    <nav id="main-navigation" class="primary-nav" aria-label="Main navigation">
                @if($available->has('about-us'))
                    <a href="{{ route('site.page', 'about-us') }}" @if(request()->is('about-us')) aria-current="page" @endif>About</a>
                @endif
                @if(count($communityLinks))
                    <details class="nav-dropdown" data-nav-dropdown>
                        <summary>Community <span aria-hidden="true">▾</span></summary>
                        <div class="nav-links">
                            @foreach($communityLinks as $slug => $label)
                                <a href="{{ route('site.page', $slug) }}" @if(request()->is($slug)) aria-current="page" @endif>{{ $label }}</a>
                            @endforeach
                            <a href="{{ route('site.events') }}" @if(request()->is('events*')) aria-current="page" @endif>Events</a>
                        </div>
                    </details>
                @endif
                <details class="nav-dropdown" data-nav-dropdown>
                    <summary>Accommodation <span aria-hidden="true">▾</span></summary>
                    <div class="nav-links">
                        <a href="{{ route('accommodation.home') }}">Overview</a>
                        <a href="{{ route('accommodation.rooms') }}">Rooms and suites</a>
                        @foreach(['airport-transfers'=>'Airport transfers','kosher-meals'=>'Kosher meals','packages'=>'Packages','gallery'=>'Gallery','policies'=>'Booking policies'] as $url => $label)
                            <a href="{{ route('accommodation.page', $url) }}">{{ $label }}</a>
                        @endforeach
                        <a href="{{ route('accommodation.manage') }}">Manage my booking</a>
                        <a href="{{ route('accommodation.booking') }}">Book your stay</a>
                    </div>
                </details>
                <a href="{{ route('site.updates') }}" @if(request()->is('updates')) aria-current="page" @endif>Updates</a>
                <a href="{{ route('site.gallery') }}" @if(request()->is('donation-history')) aria-current="page" @endif>Gallery</a>
                <a href="{{ route('site.contact') }}" @if(request()->is('contact-us')) aria-current="page" @endif>Contact</a>
                <a href="https://shop.nasenyijewishcommunity.or.ug/">Shop</a>
                <a class="search-link" href="{{ route('site.search') }}" aria-label="Search the website" @if(request()->is('search')) aria-current="page" @endif><span aria-hidden="true"></span><span class="search-text">Search</span></a>
                <a class="button button-gold header-donate" href="{{ route('donations.show') }}">Donate <span aria-hidden="true">→</span></a>
                    </nav>
                </div>
            </div>
        </div>
    </header>
    <main id="main-content">
        {{ $slot }}

        @if(str_ends_with(rtrim(request()->path(), '/'), 'community-spiritual-life'))
            @php($communityHome = \App\Models\ContentEntry::published()->where('type', 'page')->where('slug', '')->first())
            @if($communityHome !== null)
                <template id="nas-community-source">{!! \App\Support\StoryLayout::render($communityHome) !!}</template>
            @endif
        @endif
        @unless(request()->routeIs('donations.*', 'accommodation.*'))
            <x-pinned-cta
                id="pinned-cta-support"
                eyebrow="Keep the story going"
                title="Support the Nasenyi Jewish Community"
                body="Your gift protects our heritage, sustains our gatherings, and shares Nasenyi's story with the world."
                :href="route('donations.show')"
                label="Donate"
                image="/media/headers/donation.webp"
                tone="royal"
            />
        @endunless
    </main>
    <footer class="site-footer">
        <div class="wrapper footer-grid">
            <div class="footer-about">
                <a class="site-brand footer-brand" href="{{ route('site.home') }}">
                    <img src="{{ $displayLogo }}" alt="" width="52" height="52" loading="lazy" decoding="async">
                    <span><strong>{{ $brandPrimary }}</strong><small>{{ $brandSecondary }}</small></span>
                </a>
                @if(filled($settings['location'] ?? null))
                    <p class="footer-location">{{ $settings['location'] }}</p>
                @endif
                @if(filled($settings['phone'] ?? null))
                    <p class="footer-location"><a href="tel:{{ preg_replace('/[^+0-9]/', '', $settings['phone']) }}">{{ $settings['phone'] }}</a></p>
                @endif
                <div class="footer-socials">
                    @foreach($socialLinks as $label => $link)
                        <a href="{{ $link }}" rel="noopener noreferrer" target="_blank">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div>
                <h2>Explore</h2>
                <div class="footer-links">
                    @foreach(array_slice($communityLinks, 0, 8, true) as $slug => $label)
                        <a href="{{ route('site.page', $slug) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div>
                <h2>Get involved</h2>
                <div class="footer-links">
                    <a href="{{ route('accommodation.home') }}">Accommodation</a>
                    <a href="{{ route('site.updates') }}">Community updates</a>
                    <a href="{{ route('site.events') }}">Events</a>
                    <a href="{{ route('site.gallery') }}">Gallery</a>
                    <a href="{{ route('site.contact') }}">Contact us</a>
                    <a href="{{ route('donations.show') }}">Support Nasenyi</a>
                    @if(filled($settings['contact_email'] ?? null))
                        <a href="mailto:{{ $settings['contact_email'] }}">{{ $settings['contact_email'] }}</a>
                    @endif
                </div>
            </div>
        </div>
        <div class="wrapper footer-bottom">
            <span>&copy; {{ now()->year }} {{ $siteName }}</span>
            <a href="#main-content">Back to top ↑</a>
        </div>
    </footer>

    @include('site.partials.analytics-consent')
</body>
</html>
