@php
    $isTransfer = $section==='transfers';
    $orderStates = $isTransfer ? ['requested','confirmed','driver_assigned','on_the_way','picked_up','completed','cancelled'] : ['requested','confirmed','in_preparation','served','cancelled'];
    $trip = $isTransfer && $row->details ? \App\Services\AccommodationBooking::decode(\Illuminate\Support\Facades\Crypt::decryptString($row->details)) : [];
@endphp
<tr>
    <td>{{ $items->firstWhere('id',$row->item_id)?->name ?? 'Service' }}</td>
    <td>{{ $row->service_date }} @if($row->slot_start) · {{ \Carbon\CarbonImmutable::parse($row->slot_start,config('app.timezone'))->setTimezone('Africa/Kampala')->format('H:i') }} EAT @endif<br>{{ $row->quantity }} {{ $isTransfer?'trip(s)':'servings' }}</td>
    <td>
        @if($isTransfer)
            <span>{{ \Illuminate\Support\Str::headline($trip['direction']??'pickup') }} · {{ $trip['flight']??'Flight unspecified' }}</span><br>
            <small>{{ $trip['airline']??'' }} {{ $trip['pickup']??'' }} {{ $trip['destination']??'' }}</small>
            @if($trip['preference']??null)<br><small>Vehicle preference: {{ $trip['preference'] }}</small>@endif
        @else
            @php($mealBooking=\Illuminate\Support\Facades\DB::table('accommodation_bookings')->find($row->booking_id))
            @if($mealBooking && ($dietary=\App\Services\AccommodationBooking::guest($mealBooking)['dietary']??null))<span>{{ $dietary }}</span>@else<span>—</span>@endif
        @endif
    </td>
    <td>
        <form method="post" action="{{ route('admin.accommodation.order',$row->id) }}" class="ac-admin-inline">@csrf @method('PATCH')
            <label>Status<select name="status">@foreach($orderStates as $option)<option value="{{ $option }}" @selected($row->status===$option)>{{ \Illuminate\Support\Str::headline($option) }}</option>@endforeach</select></label>
            @if($isTransfer) @foreach(['vehicle_id'=>['Vehicle',$vehicles],'driver_id'=>['Driver',$drivers]] as $field=>[$label,$choices])
                <label>{{ $label }}<select name="{{ $field }}"><option value="">Unassigned</option>@foreach($choices as $recordId=>$name)<option value="{{ $recordId }}" @selected($row->$field==$recordId)>{{ $name }}</option>@endforeach</select></label>
            @endforeach @endif
            <button class="ghost">Save</button>
        </form>
    </td>
</tr>
