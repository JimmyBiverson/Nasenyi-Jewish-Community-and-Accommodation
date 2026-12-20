<form id="{{ $formId ?? 'availability' }}" class="ac-panel ac-search" action="{{ ($bookRoom ?? false) ? route('accommodation.advance') : route('accommodation.rooms.filter') }}" method="post">
    @csrf
    @if($bookRoom ?? false)
        <input type="hidden" name="step" value="1">
        <input type="hidden" name="kind" value="room">
    @endif
    <div><h2>{{ $searchTitle ?? 'Book your accommodation' }}</h2><p>Check rooms for your dates and group.</p></div>
    @foreach(['check_in'=>'Check-in','check_out'=>'Check-out'] as $name=>$label)
        <label>{{ $label }}<input type="date" name="{{ $name }}" value="{{ old($name,$search[$name]) }}" min="{{ now('Africa/Kampala')->toDateString() }}" required></label>
    @endforeach
    @foreach(['adults'=>['Adults',1,60],'children'=>['Children',0,30],'rooms'=>['Rooms',1,12]] as $name=>[$label,$minimum,$maximum])
        <label>{{ $label }}<input type="number" name="{{ $name }}" value="{{ old($name,$search[$name]) }}" min="{{ $minimum }}" max="{{ $maximum }}" required inputmode="numeric"></label>
    @endforeach
    <label>Currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected(old('currency', $search['currency']) === $currency)>{{ $currency }}</option>@endforeach</select></label>
    @foreach(collect($search)->only(['category','amenity','min_price','max_price','view','sort','room_type_id']) as $key=>$value)
        @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    @if(!($bookRoom ?? false) && (isset($search['min_price']) || isset($search['max_price'])))
        <input type="hidden" name="price_currency" value="{{ $search['currency'] }}">
    @endif
    <button type="submit" class="ac-button ac-gold">{{ $searchButton ?? 'Search availability' }}</button>
</form>
