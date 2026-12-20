@php
    $options = \App\Services\AccommodationBooking::decode($editing->data ?? null);
    $prices = \App\Services\AccommodationBooking::decode($editing->prices ?? null) ?: ($options['prices'] ?? []);
    $manager = \App\Support\AccommodationAccess::can(auth()->user(),'manager');
@endphp
<form id="edit-record" class="panel" method="post" action="{{ route('admin.accommodation.save',$section) }}" enctype="multipart/form-data">
    @csrf <input type="hidden" name="id" value="{{ $editing->id??'' }}">
    <div class="panel-title"><h2>{{ $editing?'Edit record':'Add record' }}</h2>@if($editing)<a href="{{ route('admin.accommodation.section',$section) }}">New record</a>@endif</div>
    <div class="form-grid">
        @if($section==='inventory')
            <label class="ac-admin-field">Room type<select name="room_type_id" required>
                @foreach($roomTypes as $id=>$name)<option value="{{ $id }}" @selected(old('room_type_id',$editing->room_type_id??null)==$id)>{{ $name }}</option>@endforeach
            </select></label>
            @include('admin.accommodation.input',['name'=>'label','label'=>'Room label','required'=>true,'value'=>$editing->label??''])
            <label class="ac-admin-field">Status<select name="status">@foreach($manager?\App\Services\AccommodationBooking::ROOM_STATES:['ready','cleaning'] as $state)
                <option value="{{ $state }}" @selected(old('status',$editing->status??'ready')===$state)>{{ \Illuminate\Support\Str::headline($state) }}</option>@endforeach</select></label>
        @elseif($section==='rates')
            <label class="ac-admin-field">Room type<select name="room_type_id" required>
                @foreach($roomTypes as $id=>$name)<option value="{{ $id }}" @selected(old('room_type_id',$editing->room_type_id??null)==$id)>{{ $name }}</option>@endforeach
            </select></label>
            @include('admin.accommodation.input',['name'=>'name','label'=>'Rate name','required'=>true,'value'=>$editing->name??''])
            @foreach(['starts_on'=>'First night','ends_on'=>'Last night'] as $field=>$label)
                @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>'date','required'=>true,'value'=>$editing->$field??''])
            @endforeach
            @include('admin.accommodation.input',['name'=>'priority','label'=>'Priority','type'=>'number','min'=>0,'max'=>99,'required'=>true,'value'=>$editing->priority??0])
            <label><input name="weekends_only" type="checkbox" value="1" @checked(old('weekends_only',$editing->weekends_only??false))> Weekend nights only</label>
        @else
            @foreach(['name'=>'Name','slug'=>'Public address','description'=>'Description'] as $field=>$label)
                @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>$field==='description'?'textarea':'text','wide'=>$field==='description','required'=>true,'value'=>$editing->$field??''])
            @endforeach
            <label><input name="published" type="checkbox" value="1" @checked(old('published',$editing->published??false))> Published</label>
            @if($section === 'visual')<p class="full">Edit the existing photo for a page or package. Keep its public address to keep the photo attached to that location.</p>@endif
            <label class="ac-admin-field">Upload photo<input name="photo" type="file" accept="{{ \App\Support\ImageUpload::accept() }}"></label>
            @if($section==='rooms')
                <label><input name="featured" type="checkbox" value="1" @checked(old('featured',$editing->featured??false))> Featured room</label>
                @foreach(['category'=>['Category','text',null],'beds'=>['Bed configuration','text',null],'size'=>['Room size (m²)','number',null],'capacity'=>['Guests per room','number',2],'min_nights'=>['Minimum nights','number',1],'max_nights'=>['Maximum nights','number',30],'advance_days'=>['Advance booking days','number',0]] as $field=>[$label,$type,$default])
                    @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>$type,'required'=>$default!==null,'value'=>$editing->$field??$default])
                @endforeach
                @include('admin.accommodation.input',['name'=>'amenities','label'=>'Amenities, one per line','type'=>'textarea','value'=>implode("\n",\App\Services\AccommodationBooking::decode($editing->amenities??null))])
                @include('admin.accommodation.input',['name'=>'images','label'=>'Photo addresses, one per line','type'=>'textarea','value'=>implode("\n",\App\Services\AccommodationBooking::decode($editing->images??null))])
            @else
                @if(filled($editing->image ?? null))<img src="{{ $editing->image }}" alt="Current photograph" width="200" loading="lazy" style="max-height:120px;object-fit:cover;border-radius:.5rem">@endif
                @include('admin.accommodation.input',['name'=>'image','label'=>'Photo address','value'=>$editing->image??''])
                @include('admin.accommodation.input',['name'=>'photo_alt','label'=>'Photo description for screen readers','value'=>$options['photo_alt']??''])
                @include('admin.accommodation.input',['name'=>'photo_credit','label'=>'Photo source (HTTPS, for illustrative photography)','value'=>$options['photo_credit']??''])
                @if($section==='menu')
                    <label><input type="checkbox" name="menu_item" value="1" @checked(old('menu_item',$options['menu_item']??false))> Show as a dish in the dining menu</label>
                    <label><input type="checkbox" name="advance_order" value="1" @checked(old('advance_order',$options['advance_order']??false))> Requires advance order</label>
                @endif
                @php($fields = match($section) {
                    'transfer'=>['airport'=>'Airport','destination'=>'Destination','capacity'=>'Maximum passengers','luggage'=>'Maximum bags','slot_minutes'=>'Scheduling window in minutes','concurrent'=>'Concurrent departures allowed','starts_on'=>'Available from','ends_on'=>'Available through'],
                    'vehicle'=>['capacity'=>'Maximum passengers','luggage'=>'Maximum bags'],
                    'meal'=>['category'=>'Meal category','capacity'=>'Servings available per day','time'=>'Serving time (EAT)','lead_hours'=>'Order deadline in hours','diet'=>'Dietary information','schedule'=>'Schedule note','starts_on'=>'Available from','ends_on'=>'Available through'],
                    'package','promo'=>['discount_bps'=>'Discount in basis points (1000 = 10%)','starts_on'=>'Valid from','ends_on'=>'Valid through'],
                    'menu'=>['category'=>'Menu section (e.g. Breakfast)','diet'=>'Dietary information'],
                    'quote-transfer'=>['action_label'=>'Quotation button text'],
                    'journey'=>['tagline'=>'Subtitle','duration'=>'Duration','audience'=>'Ideal for','display_rate'=>'Displayed room-only rate or quotation label',
                        'included'=>'What is included','excluded'=>'Charged separately','programme_text'=>'Programme: one line per entry, Label | Details'], default=>[],
                })
                @foreach($fields as $field=>$label)
                    @php($type = match($field) { 'starts_on','ends_on'=>'date','time'=>'time','capacity','luggage','slot_minutes','concurrent','discount_bps','lead_hours'=>'number','included','excluded','programme_text'=>'textarea',default=>'text' })
                    @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'type'=>$type,'value'=>$options[$field]??''])
                @endforeach
                @if($section==='meal')
                    <fieldset class="full"><legend>Serving days (leave all blank for every day)</legend>
                        @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $index=>$day)
                            <label><input type="checkbox" name="weekdays[]" value="{{ $index+1 }}" @checked(in_array($index+1,array_map('intval',old('weekdays',$options['weekdays']??[])),true))> {{ $day }}</label>
                        @endforeach
                    </fieldset>
                @elseif($section==='gallery')
                    <label class="ac-admin-field">Gallery category
                        <select name="category">
                            <option value="">Uncategorised</option>
                            @foreach(array_unique(array_filter([...(array) config('hospitality.gallery_categories'), $options['category']??null])) as $category)
                                <option @selected(old('category',$options['category']??null)===$category)>{{ $category }}</option>
                            @endforeach
                        </select>
                    </label>
                    @include('admin.accommodation.input',['name'=>'video_url','label'=>'HTTPS video URL (Videos category)','value'=>$options['video_url']??''])
                @elseif($section==='package')
                    <label class="ac-admin-field">Required room type<select name="room_type_id"><option value="">Any published type</option>@foreach($roomTypes as $id=>$name)<option value="{{ $id }}" @selected(old('room_type_id',$options['room_type_id']??null)==$id)>{{ $name }}</option>@endforeach</select></label>
                    @foreach(['meal'=>'Included meal','transfer'=>'Included transfer'] as $kind=>$label)
                        <label class="ac-admin-field">{{ $label }}<select name="{{ $kind }}_id"><option value="">None</option>@foreach($items->where('kind',$kind) as $item)<option value="{{ $item->id }}" @selected(old($kind.'_id',$options[$kind.'_id']??null)==$item->id)>{{ $item->name }}</option>@endforeach</select></label>
                    @endforeach
                @endif
            @endif
        @endif
        @if(in_array($section,['rooms','rates','meal','transfer','menu'],true))
            @foreach(['UGX'=>1,'USD'=>100] as $currency=>$scale)
                @include('admin.accommodation.input',['name'=>'price_'.strtolower($currency),'label'=>$currency.' price','value'=>isset($prices[$currency])?$prices[$currency]/$scale:($section==='rooms' && !$editing && $currency==='USD' ? '22.00' : '')])
            @endforeach
        @endif
    </div>
    <p><button type="submit">Save record</button></p>
</form>
