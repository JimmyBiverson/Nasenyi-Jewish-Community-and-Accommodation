@extends('admin.layout')
@section('title','New reservation')
@section('main')
    @include('admin.banner',['heading'=>'New Reservation','description'=>'Record a room stay, airport transfer or meal reservation for a guest.'])
    @include('admin.accommodation.styles')
    <nav class="actions" aria-label="Reservation type">
        @foreach(['room'=>'Room stay','transfer'=>'Airport transfer','meal'=>'Kosher meals'] as $type=>$label)
            <a class="button ghost" href="{{ route('admin.accommodation.booking.create',['kind'=>$type]) }}" @if($type===$kind) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <form class="panel" method="post" action="{{ route('admin.accommodation.booking.store') }}">
        @csrf <input type="hidden" name="key" value="{{ old('key',$key) }}">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <div class="form-grid">
            @php($itemField = match($kind) {'transfer'=>'transfer_id','meal'=>'meal_id',default=>'room_type_id'})
            <label class="ac-admin-field">{{ match($kind) {'transfer'=>'Transfer route','meal'=>'Meal package',default=>'Room type'} }}
                <select name="{{ $itemField }}" required><option value="">Choose</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected(old($itemField)==$item->id)>{{ $item->name }}</option>@endforeach</select>
            </label>
            <label class="ac-admin-field">Currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected(old('currency')===$currency)>{{ $currency }}</option>@endforeach</select></label>
            @if($kind==='transfer')
                <label class="ac-admin-field">Direction<select name="direction"><option value="pickup" @selected(old('direction')==='pickup')>Pickup</option><option value="drop_off" @selected(old('direction')==='drop_off')>Drop-off</option></select></label>
            @endif
            @php($serviceFields = match($kind) {
                'transfer' => ['service_date'=>['Transfer date','date',null], 'service_time'=>['Transfer time (EAT)','time',null], 'flight'=>['Flight number (optional)','text',null], 'luggage'=>['Luggage pieces (optional)','number',null]],
                'meal' => ['service_date'=>['Meal date','date',null]],
                default => ['check_in'=>['Check-in','date',null], 'check_out'=>['Check-out','date',null], 'rooms'=>['Rooms','number',1]],
            })
            @foreach($serviceFields + ['adults'=>['Adults','number',2],'children'=>['Children','number',0],'name'=>['Guest name','text',null],'email'=>['Guest email','email',null],'phone'=>['Guest phone with country code','tel',null],'notes'=>['Staff booking notes','textarea',null]] as $field=>[$label,$type,$default])
                @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>$type,'value'=>$default,'required'=>!in_array($field,['notes','flight','luggage'],true),'wide'=>$field==='notes'])
            @endforeach
        </div>
        <p><button>Create reservation</button></p>
    </form>
@endsection
