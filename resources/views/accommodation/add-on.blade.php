<x-accommodation.layout title="Review Additional Service" intro="Review the price before adding the service to your reservation." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.errors')
        <form action="{{ \App\Services\AccommodationBooking::link($booking,'accommodation.addon') }}" method="post" class="ac-panel ac-lookup ac-flow">
            @csrf <input type="hidden" name="key" value="{{ $key }}">
            <h2>{{ $quote['services'][0]['name'] }}</h2>
            <p>{{ $quote['services'][0]['date'] }} · {{ $quote['services'][0]['quantity'] }} {{ $quote['services'][0]['kind']==='meal'?'servings':'trip' }}</p>
            @include('accommodation.breakdown')
            <p>The total will be added to your booking balance.</p>
            <div class="ac-actions"><a class="ac-button ac-light" href="{{ \App\Services\AccommodationBooking::link($booking) }}">Back to reservation</a><button class="ac-button ac-gold">Add service</button></div>
        </form>
    </div>
</x-accommodation.layout>
