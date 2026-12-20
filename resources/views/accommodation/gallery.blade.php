<section class="ac-flow">
    <div class="ac-editorial-intro">
        <h2>A Closer Look at Nasenyi</h2>
        <p>Some things are better seen than described. Explore our spaces, discover the faces behind Nasenyi and take a closer look at the places, celebrations and everyday moments that shape life here.</p>
        <p>From the first light of morning to the lighting of Shabbat candles, discover Nasenyi through our lens.</p>
    </div>
    <nav class="ac-filter-bar" aria-label="Gallery categories">
        @foreach([null, ...config('hospitality.gallery_categories')] as $filter)
            <a href="{{ route('accommodation.page', array_filter(['page'=>'gallery','category'=>$filter])) }}" @if($filter === $category) aria-current="page" @endif>{{ $filter ?? 'All' }}</a>
        @endforeach
    </nav>
    <div class="ac-grid ac-gallery-grid">
        @forelse($items as $item)
            @include('accommodation.item-card')
        @empty
            <p class="ac-panel">There are no published {{ $category === 'Videos' ? 'videos' : 'photos' }} in this view yet.</p>
        @endforelse
    </div>
</section>
