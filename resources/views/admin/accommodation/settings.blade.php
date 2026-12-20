<form class="panel" action="{{ route('admin.accommodation.settings.save') }}" method="post">
    @csrf <h2>Public accommodation content</h2>
    <div class="form-grid">
        @foreach(['hero_title'=>'Welcome heading','hero_intro'=>'Welcome text','hero_images'=>'Hero image addresses, one per line','cta_heading'=>'Call to action heading','cta_image'=>'Call to action image','contact_email'=>'Contact email','contact_phone'=>'Contact phone','amenities'=>'Amenities, one per line','policy'=>'Additional accommodation terms','privacy'=>'Guest privacy information','sections'=>'Visible sections in display order','carousel_autoplay'=>'Carousel autoplay interval in milliseconds (0 disables)'] as $field=>$label)
            @php($value = is_array($settings[$field]) ? implode($field==='sections'?', ':"\n",$settings[$field]) : $settings[$field])
            @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'value'=>$value,'type'=>in_array($field,['hero_intro','hero_images','amenities','policy','privacy'],true)?'textarea':($field==='carousel_autoplay'?'number':'text'),
                'wide'=>in_array($field,['hero_intro','hero_images','amenities','policy','privacy','sections'],true),'required'=>in_array($field,['hero_title','hero_intro','cta_heading'],true),
                'hint'=>$field==='sections'?'Rooms, amenities, services, packages, experiences, gallery, testimonials, faq. Use the lowercase identifiers.':null])
        @endforeach
        <label><input type="checkbox" name="animations" value="1" @checked(old('animations',$settings['animations']))> Enable accommodation animations</label>
    </div>
    @if(\App\Support\AccommodationAccess::can(auth()->user(),'manager'))
        <fieldset class="ac-admin-set">
            <legend>Booking and payments</legend>
            <div class="form-grid">
                <label class="ac-admin-field">Default currency<select name="currency">@foreach(['USD','UGX'] as $currency)<option @selected(old('currency',$settings['currency'])===$currency)>{{ $currency }}</option>@endforeach</select></label>
                @foreach(['check_in_time'=>'Legacy check-in time (EAT)','check_out_time'=>'Legacy check-out time (EAT)','hold_minutes'=>'Inventory hold in minutes','deposit_bps'=>'Standalone service deposit in basis points (3000 = 30%)','tax_bps'=>'Taxes and fees in basis points'] as $field=>$label)
                    @include('admin.accommodation.input',['name'=>$field,'label'=>$label,'value'=>$settings[$field],'type'=>str_ends_with($field,'_time')?'time':'number','required'=>true,'hint'=>str_ends_with($field,'bps')?'1000 basis points = 10%.':null])
                @endforeach
                @foreach(['online_payments'=>'Enable hosted Pesapal payment','pay_on_arrival'=>'Allow reservation requests with offline payment instructions','notice_email'=>'Send booking updates by email'] as $field=>$label)
                    <label><input type="checkbox" name="{{ $field }}" value="1" @checked(old($field,$settings[$field]))> {{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        <fieldset><legend>Guest data and staff email</legend><div class="form-grid">
            @include('admin.accommodation.input',['name'=>'notice_staff_email','label'=>'Staff notification recipient','type'=>'email','value'=>$settings['notice_staff_email']])
            @include('admin.accommodation.input',['name'=>'unpaid_guest_retention_days','label'=>'Unpaid expired or cancelled bookings retention in days','type'=>'number','min'=>0,'max'=>3650,'value'=>$settings['unpaid_guest_retention_days'],'hint'=>'0 disables automatic removal of guest details. Payment records are excluded.'])
        </div></fieldset>
        <fieldset><legend>Optional email subjects</legend><div class="form-grid">
            @foreach(['reservation_requested','confirmed','payment_verified','payment_failed','reservation_rescheduled','cancelled','refund_recorded'] as $event)
                <label class="ac-admin-field">{{ \Illuminate\Support\Str::headline($event) }}<input name="notice_templates[{{ $event }}]" maxlength="140" value="{{ old('notice_templates.'.$event,$settings['notice_templates'][$event]??'') }}"></label>
            @endforeach
        </div></fieldset>
    @endif
    <button type="submit">Save settings</button>
</form>
