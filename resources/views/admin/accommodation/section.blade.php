@extends('admin.layout')
@section('title',$title)
@section('main')
    @include('admin.banner',['heading'=>$title,'description'=>'Nasenyi accommodation'])
    @include('admin.accommodation.styles')
    <div class="ac-admin-group">
        @if($section==='settings') @include('admin.accommodation.settings')
        @elseif($section==='staff')
            <section class="panel"><h2>Accommodation grants</h2>
                @foreach($users as $user)
                    @continue($user->role==='admin')
                    <details class="notification-row"><summary>{{ $user->name }} · {{ $user->email }}</summary>
                        <form action="{{ route('admin.accommodation.staff.save') }}" method="post" class="form-grid">@csrf <input type="hidden" name="user_id" value="{{ $user->id }}">
                            @foreach(\App\Support\AccommodationAccess::PERMISSIONS as $permission=>$label)
                                <label><input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(($grants[$user->id]??collect())->contains('permission',$permission))> {{ $label }}</label>
                            @endforeach
                            <div class="full"><button>Save grants</button></div>
                        </form>
                    </details>
                @endforeach
            </section>
        @else
            @if($catalog || in_array($section,['rooms','inventory','rates'],true))
                @if($section!=='inventory' || $editing || \App\Support\AccommodationAccess::can(auth()->user(),'manager'))
                    @include('admin.accommodation.form')
                @endif
            @endif
            <section class="panel">
                <div class="panel-title"><h2>{{ $title }}</h2>
                    @if($section==='bookings' && \App\Support\AccommodationAccess::can(auth()->user(),'manager','reception'))<a class="button" href="{{ route('admin.accommodation.booking.create') }}">New reservation</a>@endif
                    @if($section==='finance')<a class="button ghost" href="{{ route('admin.accommodation.export') }}">Export CSV</a>@endif
                </div>
                @if($catalog || in_array($section,['rooms','bookings','guests','finance','transfers','meal-orders'],true))
                    <form class="ac-admin-filter" action="{{ route('admin.accommodation.section',$section) }}">
                        @if($catalog || in_array($section,['rooms','bookings','guests'],true))<label class="ac-admin-field">{{ in_array($section,['bookings','guests'],true)?'Reservation reference':'Search name' }}<input name="q" value="{{ $search }}"></label>@endif
                        @if(in_array($section,['bookings','finance','transfers','meal-orders'],true))<label class="ac-admin-field">Status<select name="status">
                            @php($statusOptions = match($section) { 'finance'=>['pending','paid','failed','refunded','reversed','submission_review'], 'transfers'=>['requested','confirmed','driver_assigned','on_the_way','picked_up','completed','cancelled'], 'meal-orders'=>['requested','confirmed','in_preparation','served','cancelled'], default=>['pending','awaiting_payment','confirmed','checked_in','checked_out','completed','cancelled','expired','no_show'] })
                            <option value="">All statuses</option>@foreach($statusOptions as $status)<option value="{{ $status }}" @selected($state===$status)>{{ \Illuminate\Support\Str::headline($status) }}</option>@endforeach
                        </select></label>@endif
                        <button class="ghost">Filter</button>
                    </form>
                @endif
                <div class="table-scroll ac-admin-table"><table><thead>
                    @if(in_array($section,['bookings','guests'],true))<tr><th>Reservation</th><th>{{ $section==='guests'?'Guest':'Type' }}</th><th>Dates</th><th>Status</th></tr>
                    @elseif($section==='finance')<tr><th>Transaction</th><th>Amount</th><th>Method</th><th>Status</th><th>Reservation</th></tr>
                    @elseif(in_array($section,['transfers','meal-orders'],true))<tr><th>Service</th><th>Date and quantity</th><th>Details</th><th>Update</th></tr>
                    @else<tr><th>Name</th><th>Availability</th><th>Actions</th></tr>@endif
                </thead><tbody>
                    @forelse($rows as $row)
                        @if(in_array($section,['bookings','guests'],true))
                            <tr><td class="ac-admin-break"><a href="{{ route('admin.accommodation.booking',$row->id) }}">{{ $row->reference }}</a></td>
                                <td>{{ $section==='guests' ? \App\Services\AccommodationBooking::guest($row)['name'] : \Illuminate\Support\Str::headline($row->kind) }}</td>
                                <td>{{ $row->check_in??'—' }} @if($row->check_out) · {{ $row->check_out }} @endif</td><td><span class="pill">{{ \Illuminate\Support\Str::headline($row->status) }}</span></td></tr>
                        @elseif($section==='finance')
                            <tr><td>{{ $row->reference }}</td><td>{{ \App\Services\AccommodationBooking::money($row->amount_minor,$row->currency) }}</td><td>{{ \Illuminate\Support\Str::headline($row->method) }}</td>
                                <td><span class="pill">{{ \Illuminate\Support\Str::headline($row->status) }}</span></td><td><a href="{{ route('admin.accommodation.booking',$row->booking_id) }}">View reservation</a></td></tr>
                        @elseif(in_array($section,['transfers','meal-orders'],true))
                            @include('admin.accommodation.order-row',['row'=>$row])
                        @else
                            <tr><td><strong>{{ $row->name??$row->label }}</strong> @if(isset($row->room_type_id))<small>{{ $roomTypes[$row->room_type_id]??'' }}</small>@endif</td>
                                <td>
                                    @if($section==='inventory' && ($allocation=$roomUse->get($row->id)))
                                        @if($allocation->booking_id)
                                            <span class="pill">{{ $allocation->status==='checked_in' ? 'Occupied' : 'Reserved' }}</span>
                                            <small>Checkout {{ $allocation->check_out }}</small>
                                            @if(\App\Support\AccommodationAccess::can(auth()->user(),'manager','reception'))
                                                <a href="{{ route('admin.accommodation.booking',$allocation->booking_id) }}">{{ $allocation->reference }}</a>
                                            @endif
                                        @else <span class="pill">Blocked today</span> @endif
                                    @elseif(isset($row->published)){{ $row->published?'Published':'Draft' }}
                                    @elseif($section==='inventory' && $row->status==='ready')<span class="pill">Available today</span>
                                    @elseif(isset($row->status)){{ \Illuminate\Support\Str::headline($row->status) }}
                                    @else{{ $row->starts_on }} to {{ $row->ends_on }}
                                    @endif
                                </td>
                                <td>
                                    @if($section!=='inventory' || \App\Support\AccommodationAccess::can(auth()->user(),'manager','housekeeping'))<a href="{{ route('admin.accommodation.section',[$section,'edit'=>$row->id]) }}#edit-record">Edit</a>@endif
                                    @if($section==='inventory' && \App\Support\AccommodationAccess::can(auth()->user(),'manager','reception'))
                                        <details><summary>Block dates</summary>
                                            <form action="{{ route('admin.accommodation.block',$row->id) }}" method="post" class="ac-admin-inline">@csrf
                                                <label>From<input type="date" name="start" required></label><label>Through checkout<input type="date" name="end" required></label>
                                                <label>Reason<input name="reason" maxlength="140"></label><button name="action" value="block">Block</button><button class="ghost" name="action" value="release">Release</button>
                                            </form>
                                        </details>
                                    @endif
                                </td></tr>
                        @endif
                    @empty<tr><td colspan="5">No matching records yet.</td></tr>@endforelse
                </tbody></table></div>
                @include('admin.pagination',['results'=>$rows])
            </section>
        @endif
    </div>
@endsection
