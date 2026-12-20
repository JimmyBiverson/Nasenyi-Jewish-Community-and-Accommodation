@extends('admin.layout')
@section('title','Accommodation dashboard')
@section('main')
    @include('admin.banner',['heading'=>'Accommodation Dashboard','description'=>'Manage rooms, guest stays, airport transfers and meals.'])
    @include('admin.metrics')
    @php($menu = \App\Http\Controllers\Admin\AccommodationController::menu(auth()->user()))
    <div class="dashboard-grid">
        <section class="panel dash-traffic">
            <div class="panel-title"><h2>Booking calendar</h2><a aria-label="Previous month" href="{{ route('admin.accommodation.dashboard',['month'=>$first->subMonth()->format('Y-m')]) }}">←</a><strong>{{ $first->format('F Y') }}</strong><a aria-label="Next month" href="{{ route('admin.accommodation.dashboard',['month'=>$first->addMonth()->format('Y-m')]) }}">→</a></div>
            <div class="ac-admin-calendar">
                @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)<small>{{ $day }}</small>@endforeach
                @for($i=1;$i<$first->dayOfWeekIso;$i++)<span></span>@endfor
                @foreach($dates as $date)<span @class(['occupied'=>($occupancy[$date->toDateString()]??0)>0])>
                    {{ $date->day }}<small>{{ $occupancy[$date->toDateString()] ?? 0 }} booked</small></span>@endforeach
            </div>
        </section>
        <section class="panel dash-content"><h2>Room occupancy</h2><p>{{ $occupiedToday }} occupied · {{ $operational }} operational rooms today</p>
            @include('admin.chart',['labels'=>array_map(fn($day)=>$day->format('M j'),$dates),
                'datasets'=>['Allocated rooms'=>array_map(fn($day)=>(int)($occupancy[$day->toDateString()]??0),$dates)], 'accessibleLabel'=>'Allocated nights by date'])
            <div class="dashboard-links">@foreach(\App\Services\AccommodationBooking::ROOM_STATES as $state)<span class="pill">{{ \Illuminate\Support\Str::headline($state) }} · {{ $inventory[$state]??0 }}</span>@endforeach</div>
        </section>
        <section class="panel dash-actions"><h2>Quick actions</h2><div class="dashboard-links">
            @if(\App\Support\AccommodationAccess::can(auth()->user(),'reception','manager'))<a href="{{ route('admin.accommodation.booking.create') }}">New reservation</a>@endif
            @foreach(['bookings','inventory','rooms','transfers','meal-orders','rates','finance'] as $group)
                @isset($menu[$group])<a href="{{ route('admin.accommodation.section',$group) }}">{{ $menu[$group] }}</a>@endisset
            @endforeach
        </div></section>
        @isset($menu['bookings'])<section class="panel dash-recent"><div class="panel-title"><h2>Recent reservations</h2><a href="{{ route('admin.accommodation.section','bookings') }}">View all</a></div>
            <div class="table-scroll"><table><thead><tr><th>Reference</th><th>Dates</th><th>Status</th></tr></thead><tbody>
                @forelse($recent as $row)<tr><td><a href="{{ route('admin.accommodation.booking',$row->id) }}">{{ $row->reference }}</a></td><td>{{ $row->check_in??'—' }} @if($row->check_out) · {{ $row->check_out }} @endif</td><td><span class="pill">{{ \Illuminate\Support\Str::headline($row->status) }}</span></td></tr>@empty<tr><td colspan="3">No reservations yet.</td></tr>@endforelse
            </tbody></table></div>
        </section>@endisset
        @if(\App\Support\AccommodationAccess::can(auth()->user(),'manager','reception'))
            <section class="panel" id="accommodation-notifications">
                <div class="panel-title"><h2>Accommodation notifications</h2><a href="{{ route('admin.accommodation.enquiries.index') }}">Open enquiries</a></div>
                <div data-website-alerts="accommodation">
                    @forelse($accommodationAlerts as $alert)
                        <div class="notification-row"><a href="{{ \App\Services\WebsiteAlerts::url($alert) }}">{{ $alert->label }}</a><p>Email {{ $alert->delivery }}</p></div>
                    @empty<p class="subtle">No reservation or enquiry notifications yet.</p>@endforelse
                </div>
                <form method="post" action="{{ route('admin.accommodation.notifications.read') }}">@csrf<button class="ghost" type="submit">Mark notifications as read</button></form>
                @foreach($accommodationAlerts->where('delivery','failed') as $alert)
                    <form method="post" action="{{ route('admin.accommodation.notifications.retry-email', $alert->id) }}">@csrf
                        <button class="ghost" type="submit">Retry email · {{ $alert->label }}</button>
                    </form>
                @endforeach
            </section>
        @endif
        @foreach(['transfers'=>['Airport transfer schedule',$transfers],'meal-orders'=>['Kosher meal orders',$meals]] as $key=>[$label,$rows])
            @isset($menu[$key])<section class="panel"><div class="panel-title"><h2>{{ $label }}</h2><a href="{{ route('admin.accommodation.section',$key) }}">Open schedule</a></div>
                @forelse($rows as $row)<div class="notification-row"><strong>{{ $row->name }}</strong><p>{{ $row->service_date }} · {{ $row->quantity }} · {{ \Illuminate\Support\Str::headline($row->status) }}</p></div>@empty<p class="subtle">Nothing scheduled.</p>@endforelse
            </section>@endisset
        @endforeach
        @isset($menu['finance'])<section class="panel dash-donations"><h2>Revenue and balances</h2>
            @forelse($summary as $amount)<p><strong>{{ \App\Services\AccommodationBooking::money($amount->paid,$amount->currency) }}</strong> received</p><p>{{ \App\Services\AccommodationBooking::money($amount->outstanding,$amount->currency) }} outstanding</p>
            @empty<p class="subtle">No accommodation transactions yet.</p>@endforelse
        </section>@endisset
        <section class="panel dash-activity"><h2>Recent activity</h2>
            @forelse($activity as $item)<p>{{ \Illuminate\Support\Str::headline($item->event) }}<br><small class="subtle">{{ \App\Http\Controllers\Admin\AnalyticsController::time($item->created_at) }} EAT</small></p>
            @empty<p class="subtle">No activity recorded yet.</p>@endforelse
        </section>
        <section class="panel dash-events"><h2>Room categories</h2><div class="ac-admin-room-cards">
            @forelse($categories as $category)<article>
                @if($photo=\App\Services\AccommodationBooking::decode($category->images)[0]??null)<img src="{{ $photo }}" alt="" loading="lazy">@endif
                <strong>{{ $category->name }}</strong><small>{{ $category->category ?? 'Room' }} · {{ $category->capacity }} guests</small></article>
            @empty<p class="subtle">Add a room type to begin setting up the inventory.</p>@endforelse
        </div></section>
    </div>
    @include('admin.accommodation.styles')
@endsection
