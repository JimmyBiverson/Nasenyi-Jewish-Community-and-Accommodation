<div class="ac-carousel" data-ac-carousel data-count="{{ $columns ?? 3 }}" data-autoplay="{{ $autoplay ?? 0 }}" aria-label="{{ $label }}">
    <div class="ac-carousel-track swiper-wrapper">
        {{ $slot }}
    </div>
    <div class="ac-controls" hidden><button type="button" data-ac-prev aria-label="Previous {{ $label }}">‹</button><button type="button" data-ac-next aria-label="Next {{ $label }}">›</button></div>
</div>
