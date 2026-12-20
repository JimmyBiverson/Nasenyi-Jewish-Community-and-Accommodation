@php($options = \App\Services\AccommodationBooking::decode($package->data))
<x-accommodation.layout :title="$package->name" :image="$package->image" intro="Hospitality package">
    <div class="ac-wrap ac-section ac-split"><section class="ac-panel"><h2>Package details</h2><p class="ac-prose">{{ $package->description }}</p>
        @if(!empty($options['starts_on']))<p>Available from {{ $options['starts_on'] }} @if(!empty($options['ends_on'])) through {{ $options['ends_on'] }} @endif</p>@endif
    </section><aside class="ac-panel"><h2>Reserve this package</h2><p>Choose your dates to see the full price and included services.</p>
        <a class="ac-button ac-gold" href="{{ route('accommodation.booking',array_filter(['package_id'=>$package->id,'room_type_id'=>$options['room_type_id']??null,'meal_id'=>$options['meal_id']??null,'transfer_id'=>$options['transfer_id']??null])) }}">Check dates</a></aside></div>
</x-accommodation.layout>
