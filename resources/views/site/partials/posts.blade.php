@php
    $global = \App\Support\BlogDisplay::settings()['global'] ?? [];
    $custom = $block['custom'] ?? false;
    $layout = $custom ? $block['layout'] : 'grid';
    $slide = $layout === 'carousel';
    $paged = $posts instanceof \Illuminate\Contracts\Pagination\Paginator;
    $more = $paged && ($block['load_more'] ?? false);
@endphp
<div id="{{ $instance }}" @class(['posts-module', 'posts-custom posts-'.$layout => $custom, 'posts-hover-'.($block['hover'] ?? 'none') => $custom,
    'posts-shadow' => $custom && ($block['shadow'] ?? false), 'posts-border' => $custom && ($block['border'] ?? false)])
    @if($slide) data-post-carousel data-loop="{{ (int) ($block['loop'] ?? false) }}" data-autoplay="{{ $block['autoplay'] ?? 0 }}" @endif
    @if($custom) style="--posts-desktop:{{ $block['desktop'] }};--posts-tablet:{{ $block['tablet'] }};--posts-mobile:{{ $block['mobile'] }};--posts-gap:{{ $block['gap'] }}px;--posts-ratio:{{ $block['ratio'] }};--posts-fit:{{ $block['fit'] }};--posts-radius:{{ $block['radius'] ?? 16 }}px;--posts-bg:{{ ($block['background'] ?? '') ?: '#fff' }};--posts-text:{{ ($block['text'] ?? '') ?: '#092247' }};--posts-font:{{ $block['font'] ?? 'inherit' }}" @endif>
    <div @class(['story-grid', 'posts-track' => $custom]) data-posts-track>
        @forelse($posts as $post)
            @include('site.partials.post-card')
        @empty
            <p>No updates found.</p>
        @endforelse
    </div>
    @if($slide && $posts->count() > 1)
        <div class="posts-controls" data-carousel-controls hidden>
            <button type="button" data-posts-prev aria-label="Previous posts">←</button>
            @if(($block['autoplay'] ?? 0) > 0)<button type="button" data-posts-pause>Pause</button>@endif
            <button type="button" data-posts-next aria-label="Next posts">→</button>
        </div>
    @endif
    @if($paged && ($block['pagination'] ?? false)) {{ $posts->links() }} @endif
    @if($more && $posts->hasMorePages())<a href="{{ $posts->nextPageUrl() }}" class="text-link" data-posts-more>Load more updates</a>@endif
</div>
