@php
    $fallbackImage = match($entry->slug) {
        'about-us', 'our-history' => '/media/headers/about.jpg',
        'updates' => '/media/headers/updates.jpg',
        'donation-history' => '/media/headers/gallery.jpg',
        'contact-us' => '/media/headers/contact.jpg',
        'donation' => '/media/headers/donation.jpg',
        'my-account', 'home' => '/media/headers/story.jpg',
        'education-tab' => '/media/headers/education.jpg',
        'health', 'care-wellbeing' => '/media/headers/community.jpg',
        'team', 'community-spiritual-life', 'community-life', 'study-learning' => '/media/headers/community.jpg',
        'causes', 'checkout-2' => '/media/headers/heritage.jpg',
        'volunteer' => '/media/headers/community.jpg',
        'event-details' => '/media/headers/events.jpg',
        default => '/media/headers/story.jpg',
    };
    $headerImage = $entry->type === 'post' ? '/media/headers/updates.webp' : $fallbackImage;
    $global = $entry->type === 'post' ? (\App\Support\BlogDisplay::settings()['global'] ?? []) : [];
    $visible = fn (string $field, ?bool $default = null) => \App\Support\BlogDisplay::visible($entry, $field, $global, default: $default);
    $canonical = $entry->slug === '' ? route('site.home') : route('site.page', $entry->slug);
    $breadcrumbs = [['Home', route('site.home')]];
    if ($entry->type === 'post') $breadcrumbs[] = ['Updates', route('site.updates')];
    $breadcrumbs[] = [$entry->title, $canonical];
    $schemas = [\App\Support\SiteSeo::breadcrumbs($breadcrumbs)];
    if ($entry->type === 'post') {
        $article = [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $entry->title,
            'mainEntityOfPage' => $canonical, 'publisher' => ['@id' => route('site.home').'#organization'],
        ];
        if ($visible('published') && $entry->published_at) $article['datePublished'] = $entry->published_at->toAtomString();
        if ($visible('updated') && $entry->updated_at) $article['dateModified'] = $entry->updated_at->toAtomString();
        if ($entry->image) $article['image'] = url($entry->image);
        $schemas[] = $article;
    }
@endphp
<x-site-layout
    :title="$entry->seo_title ?: $entry->title"
    :description="$entry->seo_description ?: $entry->summary"
    :image="$entry->social_image ?: $entry->image ?: $entry->header_image"
    :kind="$entry->type === 'post' ? 'article' : 'website'"
    :noindex="$preview ?? false"
    :canonical="$canonical"
    :structured-data="($preview ?? false) ? [] : $schemas"
>
    @include('site.partials.page-header', [
        'heading' => $entry->title,
        'image' => $headerImage,
        'override' => $entry->header_image,
        'parent' => $entry->type === 'post' ? ['url' => route('site.updates'), 'label' => 'Updates'] : null,
    ])
    <article class="wrapper entry-story entry-story--{{ $entry->type }}">
        @if($entry->type === 'post')
            <div class="article-meta">
                @if($entry->published_at && $visible('published'))
                    <time data-post-date="published" datetime="{{ $entry->published_at->toDateString() }}">Published {{ $entry->published_at->format('j F Y') }}</time>
                @endif
                @if($entry->category && $visible('category'))
                    <a href="{{ route('site.updates', ['category' => $entry->category]) }}">{{ $entry->category }}</a>
                @endif
                @if($visible('updated') && $entry->updated_at)<time data-post-date="updated" datetime="{{ $entry->updated_at->toDateString() }}">Updated {{ $entry->updated_at->format('j F Y') }}</time>@endif
                @include('site.partials.optional-post-meta', ['post' => $entry])
            </div>
        @endif
        @if($entry->type === 'post')
            @if($entry->summary && $visible('excerpt', false))
                <p class="article-excerpt">{{ $entry->summary }}</p>
            @endif
            @if($entry->image && $visible('image', false) && ! str_contains((string) $entry->body, $entry->image))
                <figure class="article-featured"><img src="{{ $entry->image }}" alt="" decoding="async"></figure>
            @endif
        @endif
        <div class="prose story-body">{!! \App\Support\StoryLayout::render($entry) !!}</div>
        @if($entry->type === 'post')
            <div class="article-meta article-end">
                <a class="text-link" href="{{ route('site.updates') }}">← All community updates</a>
                @foreach($visible('tags') ? ($entry->tags ?? []) : [] as $tag)
                    <a href="{{ route('site.updates', ['tag' => $tag]) }}">{{ $tag }}</a>
                @endforeach
            </div>
        @endif
    </article>
    @if($entry->type === 'post' && $visible('related'))
        @php($related = \App\Models\ContentEntry::published()->where('type', 'post')->whereKeyNot($entry->id)->where('category', $entry->category)->latest('published_at')->limit(3)->get())
        @if($related->isNotEmpty())
            <section class="wrapper listing-section" aria-labelledby="related-heading">
                <div class="section-heading"><h2 id="related-heading">Related posts</h2></div>
                @include('site.partials.posts', ['posts' => $related, 'block' => [], 'instance' => 'related-posts'])
            </section>
        @endif
    @endif
</x-site-layout>
