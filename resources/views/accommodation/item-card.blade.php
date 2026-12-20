@php($options = \App\Services\AccommodationBooking::decode($item->data))
<article class="ac-card">
    <x-accommodation.photo :photo="['image'=>$item->image,'alt'=>$options['photo_alt']??$item->name,'credit'=>$options['photo_credit']??null]" />
    <div class="ac-card-body">
        @if(filled($options['category'] ?? null))<span class="ac-kicker">{{ $options['category'] }}</span>@endif
        <h3>{{ $item->name }}</h3><p>{{ $item->description }}</p>
        @if($item->kind === 'transfer')
            <p class="ac-card-amenities"><span>{{ $options['airport'] ?? '' }}</span><span>{{ $options['destination'] ?? '' }}</span><span>Up to {{ $options['capacity'] ?? 0 }} passengers</span><span>{{ $options['luggage'] ?? 0 }} bags</span></p>
        @endif
        @if($item->kind === 'vehicle')<p>Up to {{ $options['capacity'] ?? 0 }} passengers · {{ $options['luggage'] ?? 0 }} bags</p>@endif
        @if($item->kind === 'meal')
            @if(filled($options['time'] ?? null))<p>{{ $options['time'] }} EAT @if(!empty($options['schedule'])) · {{ $options['schedule'] }} @endif</p>@endif
            @if(filled($options['diet'] ?? null))<p>{{ $options['diet'] }}</p>@endif
        @endif
        @foreach(($options['prices'] ?? []) as $currency=>$price)
            <p class="ac-price">{{ \App\Services\AccommodationBooking::money($price,$currency) }} <small>{{ $item->kind === 'meal' ? 'per person per serving' : ($item->kind === 'transfer' ? 'per trip' : '') }}</small></p>
        @endforeach
        @if(in_array($item->kind,['meal','transfer'],true))
            <a class="ac-button" href="{{ route('accommodation.booking',['kind'=>$item->kind,$item->kind.'_id'=>$item->id]) }}">{{ $item->kind === 'meal' ? 'Book meals only' : 'Book transfer' }}</a>
        @elseif($item->kind === 'gallery' && !empty($options['video_url']) && str_starts_with($options['video_url'], 'https://'))
            <a class="ac-button ac-light" href="{{ $options['video_url'] }}" target="_blank" rel="noopener noreferrer">Watch {{ $item->name }}</a>
        @elseif($item->kind === 'package')
            <a class="ac-button ac-light" href="{{ route('accommodation.package',$item->slug) }}">View package</a>
        @endif
    </div>
</article>
