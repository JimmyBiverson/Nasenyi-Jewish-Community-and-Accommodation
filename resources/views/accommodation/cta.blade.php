<section class="ac-cta" @if($settings['animations']) data-ac-cta @endif>
    <img src="{{ $settings['cta_image'] ?: ($settings['hero_images'][0] ?? '/media/community/hero-dji0916.webp') }}" alt="" loading="lazy">
    <div class="ac-wrap"><p class="ac-kicker">Nasenyi Jewish Community</p><h2>{{ $settings['cta_heading'] }}</h2>
        <a class="ac-button ac-gold" href="{{ route('accommodation.rooms') }}#availability">Find your stay</a></div>
</section>
