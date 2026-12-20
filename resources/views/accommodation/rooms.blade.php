<x-accommodation.layout title="Accommodation Rooms" intro="Find a room that fits your dates, group and plans.">
    <div class="ac-wrap ac-float-search">@include('accommodation.search')</div>
    <div class="ac-wrap ac-section">
        @include('accommodation.errors')
        <form method="post" action="{{ route('accommodation.rooms.filter') }}" class="ac-panel ac-filters">
            @csrf
            @foreach(\Illuminate\Support\Arr::only($search,['adults','children','rooms','currency']) as $key=>$value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            @if($dated)
                <input type="hidden" name="check_in" value="{{ $search['check_in'] }}">
                <input type="hidden" name="check_out" value="{{ $search['check_out'] }}">
            @endif
            <label>Room type<select name="category"><option value="">All types</option>@foreach($categories as $category)<option @selected(old('category', $search['category']??null)===$category)>{{ $category }}</option>@endforeach</select></label>
            <label>Amenity<select name="amenity"><option value="">All amenities</option>@foreach($amenities as $amenity)<option @selected(old('amenity', $search['amenity']??null)===$amenity)>{{ $amenity }}</option>@endforeach</select></label>
            <label>Minimum price ({{ $search['currency'] }})<input type="number" name="min_price" min="0" step="{{ $search['currency']==='USD'?'0.01':'1' }}" value="{{ old('min_price', $search['min_price'] ?? '') }}"></label>
            <label>Maximum price ({{ $search['currency'] }})<input type="number" name="max_price" min="0" step="{{ $search['currency']==='USD'?'0.01':'1' }}" value="{{ old('max_price', $search['max_price'] ?? '') }}"></label>
            <label>Sort<select name="sort">@foreach(['featured'=>'Featured first','price_low'=>'Lowest price','price_high'=>'Highest price'] as $key=>$label)<option value="{{ $key }}" @selected(old('sort', $search['sort']??'featured')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label>Layout<select name="view"><option value="list">List</option><option value="grid" @selected(old('view', $search['view']??null)==='grid')>Grid</option></select></label>
            <button class="ac-button">Apply filters</button>
        </form>
        <form method="post" action="{{ route('accommodation.rooms.reset') }}">@csrf <button class="ac-button ac-light" type="submit">Clear search and filters</button></form>
        @if($featured->isNotEmpty())
            <div class="ac-section-heading"><h2>Featured rooms</h2></div>
            @component('accommodation.carousel',['label'=>'featured rooms','columns'=>3])
                @foreach($featured as $room)<div class="swiper-slide">@include('accommodation.room-card')</div>@endforeach
            @endcomponent
        @endif
        <div class="ac-section-heading"><h2>{{ $rooms->total() }} {{ \Illuminate\Support\Str::plural('room type',$rooms->total()) }}</h2>
            @if($dated)<p>{{ $search['check_in'] }} to {{ $search['check_out'] }}</p>@endif</div>
        <div class="ac-split ac-listing">
            <div @class(['ac-room-list','ac-grid'=>($search['view']??'list')==='grid'])>
                @forelse($rooms as $room) @include('accommodation.room-card') @empty
                    <div class="ac-panel"><h3>{{ $dated ? 'No rooms available for these dates' : 'No rooms match your filters' }}</h3><p>Try different dates or <a href="{{ route('accommodation.contact') }}">ask the accommodation team</a>.</p></div>
                @endforelse
                <div class="ac-pagination">{{ $rooms->links() }}</div>
            </div>
            <aside class="ac-aside"><div class="ac-panel"><h3>Our location</h3><p>Nasenyi Jewish Community, Uganda</p><a href="{{ route('accommodation.contact') }}">Contact and directions</a></div>
            <div class="ac-panel"><h3>Need help choosing a room?</h3><a class="ac-button ac-gold" href="{{ route('accommodation.contact') }}">Contact the team</a></div>
            <div class="ac-panel"><h3>Before booking</h3><p><a href="{{ route('accommodation.page','policies') }}">Booking policies</a></p><p><a href="{{ route('accommodation.page','faqs') }}">Frequently asked questions</a></p></div></aside>
        </div>
    </div>
    @include('accommodation.cta',['settings'=>\App\Services\AccommodationBooking::settings()])
</x-accommodation.layout>
