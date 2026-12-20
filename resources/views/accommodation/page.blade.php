@php($settings = \App\Services\AccommodationBooking::settings())
<x-accommodation.layout :title="$title" :image="$items->first()?->image" :settings="$settings" :intro="match($page) {
    'airport-transfers'=>'Reliable Transportation. Comfortable Journeys. Personalised Service.',
    'kosher-meals'=>'Distinctive flavours. Thoughtfully prepared.',
    'gallery'=>'Discover life beyond the photographs.',
    default=>''
}">
    <div class="ac-wrap ac-section ac-flow">
        @switch($page)
            @case('airport-transfers')
                @include('accommodation.transfers')
                @break
            @case('kosher-meals')
                @include('accommodation.dining')
                @if($items->isNotEmpty())
                    <section class="ac-flow">
                        <h2>Meals available to reserve online</h2>
                        <div class="ac-grid">@foreach($items as $item)@include('accommodation.item-card')@endforeach</div>
                    </section>
                @endif
                @php($highlights = $highlights->reject(fn ($record) => !empty(\App\Services\AccommodationBooking::decode($record->data)['menu_item'])))
                @if($highlights->isNotEmpty())
                    <section class="ac-flow">
                        <h2>Menu highlights</h2>
                        @component('accommodation.carousel',['label'=>'Menu highlights'])
                            @foreach($highlights as $item)<div class="swiper-slide">@include('accommodation.item-card')</div>@endforeach
                        @endcomponent
                    </section>
                @endif
                @break
            @case('packages')
                @include('accommodation.journeys')
                @if($items->isNotEmpty())
                    <section class="ac-flow">
                        <h2>Other published packages</h2>
                        <div class="ac-grid">@foreach($items as $item)@include('accommodation.item-card')@endforeach</div>
                    </section>
                @endif
                @break
            @case('gallery')
                @include('accommodation.gallery')
                @break
            @case('faqs')
                <div class="ac-faq">
                    @forelse($items as $item)
                        <details class="ac-panel"><summary>{{ $item->name }}</summary><p>{{ $item->description }}</p></details>
                    @empty
                        <p>For answers about your visit, <a href="{{ route('accommodation.contact') }}">contact the accommodation team</a>.</p>
                    @endforelse
                </div>
                @break
        @endswitch
    </div>
    @include('accommodation.cta')
</x-accommodation.layout>
