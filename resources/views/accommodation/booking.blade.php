<x-accommodation.layout title="Booking & Checkout" intro="Plan and reserve your visit to Nasenyi." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.progress')
        @include('accommodation.errors')
        <div class="ac-split">
            <form method="post" action="{{ route('accommodation.advance') }}" class="ac-flow">
                @csrf <input type="hidden" name="step" value="{{ $step }}">
                @if($step === 1)
                    <section class="ac-panel"><h2>Your stay details</h2><input type="hidden" name="kind" value="{{ $kind }}">
                        @if($package)<p>Package: <strong>{{ $package->name }}</strong></p><input type="hidden" name="package_id" value="{{ $package->id }}">@endif
                        @foreach(['meal_id','transfer_id'] as $selection)
                            @if(!empty($extras[$selection]))<input type="hidden" name="{{ $selection }}" value="{{ $extras[$selection] }}">@endif
                        @endforeach
                        <div class="ac-form-grid">
                            @if($kind === 'room')
                                @if($rooms->isEmpty())
                                    <p class="ac-wide">No rooms are available for these dates. <a href="{{ route('accommodation.rooms') }}">Search for different dates</a>.</p>
                                @endif
                                <label class="ac-wide">Room type<select name="room_type_id" required><option value="">Choose a room type</option>
                                    @foreach($rooms as $room)<option value="{{ $room->id }}" @selected((int)old('room_type_id',$stay['room_type_id']??0)===$room->id)>{{ $room->name }} · up to {{ $room->capacity }} guests</option>@endforeach
                                </select></label>
                                @foreach(['check_in'=>'Check-in','check_out'=>'Check-out'] as $name=>$label)
                                    <label>{{ $label }}<input type="date" name="{{ $name }}" value="{{ old($name,$stay[$name]??'') }}" min="{{ now('Africa/Kampala')->toDateString() }}" required></label>
                                @endforeach
                                <label>Rooms<input type="number" name="rooms" min="1" max="12" value="{{ old('rooms',$stay['rooms']??1) }}" required></label>
                            @else
                                <label>{{ $kind === 'transfer' ? 'Trip date' : 'Meal date' }}<input type="date" name="service_date" min="{{ now('Africa/Kampala')->toDateString() }}" value="{{ old('service_date',$stay['service_date']??'') }}" required></label>
                                @if($kind === 'transfer')<label>Pickup time (EAT)<input type="time" name="service_time" value="{{ old('service_time',$stay['service_time']??'') }}" required></label>@endif
                            @endif
                            <label>{{ $kind === 'transfer' ? 'Adult passengers' : 'Adults' }}<input type="number" name="adults" min="1" max="60" value="{{ old('adults',$stay['adults']??2) }}" required></label>
                            <label>Children<input type="number" name="children" min="0" max="30" value="{{ old('children',$stay['children']??0) }}"></label>
                            <label>Currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected(old('currency',$stay['currency']??null)===$currency)>{{ $currency }}</option>@endforeach</select></label>
                        </div>
                    </section>
                @elseif($step === 2)
                    <section class="ac-panel"><h2>Guest information</h2><p>Use the details of the person we should contact about the booking.</p>
                        <div class="ac-form-grid">
                            @foreach(['name'=>['Full name','text',true],'email'=>['Email address','email',true],'phone'=>['Phone with country code','tel',true],'country'=>['Country of residence','text',false],'arrival'=>['Arrival information','text',false]] as $name=>[$label,$type,$required])
                                <label>{{ $label }}<input type="{{ $type }}" name="{{ $name }}" value="{{ old($name,$guest[$name]??'') }}" @required($required) @if($name==='phone') placeholder="+256 …" @endif></label>
                            @endforeach
                            <label class="ac-wide">Accessibility or other requests<textarea name="notes" maxlength="1500" rows="3">{{ old('notes',$guest['notes']??'') }}</textarea></label>
                            <label class="ac-wide">Dietary needs or allergies<textarea name="dietary" maxlength="600" rows="2">{{ old('dietary',$guest['dietary']??'') }}</textarea></label>
                        </div>
                    </section>
                @else
                    @php($included = \App\Services\AccommodationBooking::decode($package->data ?? null))
                    <section class="ac-panel"><h2>Add-ons and services</h2>
                        <div class="ac-form-grid">
                            @if($kind !== 'transfer')
                                <label>Kosher meal package
                                    <select name="meal_id" @required($kind==='meal')>
                                        @if(empty($included['meal_id']))<option value="">{{ $kind==='meal'?'Select a meal package':'No meal add-on' }}</option>@endif
                                        @foreach($meals as $meal)
                                            @if(empty($included['meal_id']) || (int)$included['meal_id']===$meal->id)<option value="{{ $meal->id }}" @selected((int)old('meal_id',$extras['meal_id']??0)===$meal->id)>{{ $meal->name }}</option>@endif
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            @if($kind !== 'meal')
                                <label>Airport transfer route<select name="transfer_id" @required($kind==='transfer')>
                                    @if(empty($included['transfer_id']))<option value="">{{ $kind==='transfer'?'Select a route':'No transfer add-on' }}</option>@endif
                                    @foreach($transfers as $transfer)
                                        @if(empty($included['transfer_id']) || (int)$included['transfer_id']===$transfer->id)<option value="{{ $transfer->id }}" @selected((int)old('transfer_id',$extras['transfer_id']??0)===$transfer->id)>{{ $transfer->name }}</option>@endif
                                    @endforeach
                                </select></label>
                            @endif
                            <label>Promotional code<input name="promo" maxlength="40" value="{{ old('promo',$extras['promo']??'') }}"></label>
                        </div>
                    </section>
                    @if($kind!=='meal' && $transfers->isNotEmpty())
                        <section class="ac-panel ac-transfer-fields" data-ac-transfer><h2>Transfer and arrival details</h2>
                            <div class="ac-form-grid">
                                @if($vehicles->isNotEmpty())
                                    <label>Preferred vehicle<select name="vehicle_preference"><option value="">Any suitable vehicle</option>
                                        @foreach($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected((int)old('vehicle_preference',$extras['vehicle_preference']??0)===$vehicle->id)>{{ $vehicle->name }}</option>@endforeach
                                    </select></label>
                                @endif
                                <label>Direction<select name="direction">@foreach(['pickup'=>'Pickup','drop_off'=>'Drop-off','return'=>'Return trip'] as $value=>$label)<option value="{{ $value }}" @selected(old('direction',$extras['direction']??null)===$value)>{{ $label }}</option>@endforeach</select></label>
                                @foreach(['transfer_date'=>['Transfer date','date'],'transfer_time'=>['Transfer time (EAT)','time'],'return_date'=>['Return date','date'],'return_time'=>['Return time (EAT)','time'],'airline'=>['Airline','text'],'flight'=>['Flight number','text'],'pickup'=>['Pickup location','text'],'destination'=>['Destination','text'],'luggage'=>['Luggage pieces','number']] as $name=>[$label,$type])
                                    <label @if(str_starts_with($name,'return_')) data-ac-return @endif>{{ $label }}<input type="{{ $type }}" name="{{ $name }}" value="{{ old($name,$extras[$name]??($name==='transfer_date'?($stay['service_date']??''):($name==='transfer_time'?($stay['service_time']??''):''))) }}" @if($type==='number') min="0" max="60" @endif></label>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endif
                <div class="ac-actions ac-form-actions">
                    @if($step>1)<a class="ac-button ac-light" href="{{ route('accommodation.booking',['step'=>$step-1]) }}">Back</a>@endif
                    <button class="ac-button ac-gold" type="submit">{{ $step===3?'Review and payment':'Continue' }}</button>
                </div>
            </form>
            <aside class="ac-aside ac-sticky">
                <section class="ac-panel ac-summary"><h2>Booking summary</h2>
                    <p>{{ \App\Services\AccommodationBooking::LABELS[$kind] ?? 'Accommodation' }} @if($package) · {{ $package->name }} @endif</p>
                    @if($kind==='room')<p>{{ $stay['check_in']??'' }} through {{ $stay['check_out']??'' }}</p><p>{{ $stay['rooms']??1 }} room(s)</p>@endif
                    <p>{{ ($stay['adults']??2)+($stay['children']??0) }} guest(s)</p>
                    <a href="{{ route('accommodation.contact') }}">Accommodation assistance</a>
                </section>
            </aside>
        </div>
    </div>
</x-accommodation.layout>
