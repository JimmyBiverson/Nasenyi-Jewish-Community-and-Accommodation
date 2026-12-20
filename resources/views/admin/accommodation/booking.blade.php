@extends('admin.layout')
@section('title','Reservation '.$booking->reference)
@section('main')
    @include('admin.banner',['heading'=>'Reservation details','description'=>$booking->reference])
    @include('admin.accommodation.styles')
    <div class="ac-admin-booking-grid">
        <div class="ac-admin-group">
            <section class="panel"><h2>Reservation summary</h2>
                <dl>
                    <dt>Status</dt><dd><span class="pill">{{ \Illuminate\Support\Str::headline($booking->status) }}</span></dd>
                    <dt>Payment</dt><dd>{{ \Illuminate\Support\Str::headline($booking->payment_status) }}</dd>
                    <dt>Dates</dt><dd>{{ $booking->check_in??'Standalone service' }} @if($booking->check_out) to {{ $booking->check_out }} @endif</dd>
                    <dt>Guests</dt><dd>{{ $booking->adults }} adults · {{ $booking->children }} children</dd>
                    @if($rooms->isNotEmpty())<dt>Allocated rooms</dt><dd>{{ $rooms->implode(', ') }}</dd>@endif
                    <dt>Total</dt><dd>{{ \App\Services\AccommodationBooking::money($booking->total_minor,$booking->currency) }}</dd>
                    <dt>Received</dt><dd>{{ \App\Services\AccommodationBooking::money($booking->paid_minor,$booking->currency) }}</dd>
                    <dt>Balance</dt><dd>{{ \App\Services\AccommodationBooking::money(max(0,$booking->total_minor-$booking->paid_minor),$booking->currency) }}</dd>
                </dl>
                <div class="actions">
                    <a class="button ghost" href="{{ route('admin.accommodation.document',[$booking->id,'invoice']) }}">Download invoice</a>
                    @if($booking->paid_minor>0)<a class="button ghost" href="{{ route('admin.accommodation.document',[$booking->id,'receipt']) }}">Download receipt</a>@endif
                </div>
            </section>
            @if($reception)
                <section class="panel"><h2>Guest information</h2><dl>
                    @foreach(['name'=>'Name','email'=>'Email','phone'=>'Phone','country'=>'Country','arrival'=>'Arrival','notes'=>'Requests','dietary'=>'Dietary needs'] as $field=>$label)
                        @if(!empty($guest[$field]))<dt>{{ $label }}</dt><dd>{{ $guest[$field] }}</dd>@endif
                    @endforeach
                </dl></section>
                @if(filled($guest['email'] ?? null))
                    @include('admin.inbox.reply', ['replyAction' => route('admin.accommodation.booking.reply', $booking->id), 'replyRecipient' => $guest['email'], 'replySender' => 'Nasenyi Accommodation'])
                @endif
                <section class="panel"><h2>Guest requests</h2>
                    @forelse($requests as $item)<article class="notification-row">
                        <strong>{{ \Illuminate\Support\Str::headline($item->kind) }}</strong><p>{{ \Illuminate\Support\Facades\Crypt::decryptString($item->details) }}</p><span class="pill">{{ \Illuminate\Support\Str::headline($item->status) }}</span>
                        @if($item->kind === 'cancellation')
                            @php($refund = \App\Services\AccommodationPolicy::refundPercent($booking, \Carbon\CarbonImmutable::parse($item->created_at, config('app.timezone'))))
                            @if($refund !== null)
                                <p>Standard accommodation refund entitlement at the time of the request: <strong>{{ $refund }}%</strong>. Credit prior payments against the applicable cancellation charge. Review separately booked services before processing any refund.</p>
                            @endif
                        @endif
                        @if($item->status==='open')
                            <form class="toolbar" method="post" action="{{ route('admin.accommodation.request.resolve',$item->id) }}">@csrf @method('PATCH')
                                <button class="ghost" name="status" value="resolved">Mark handled</button><button class="ghost" name="status" value="declined">Decline</button>
                            </form>
                        @endif
                    </article>@empty<p>No requests for this stay.</p>@endforelse
                </section>
            @endif
            @if($finance)
                <section class="panel"><h2>Payment history</h2><div class="table-scroll"><table><thead><tr><th>Reference</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>@forelse($payments as $payment)<tr><td class="ac-admin-break">{{ $payment->reference }}</td><td>{{ \App\Services\AccommodationBooking::money($payment->amount_minor,$payment->currency) }}</td><td>{{ \Illuminate\Support\Str::headline($payment->status) }}</td></tr>@empty<tr><td colspan="3">No payments recorded.</td></tr>@endforelse</tbody>
                </table></div></section>
            @endif
        </div>
        <aside class="ac-admin-group">
            @if($reception)
                <section class="panel"><h2>Reservation actions</h2>
                    <form method="post" action="{{ route('admin.accommodation.booking.status',$booking->id) }}" class="ac-admin-group">@csrf @method('PATCH')
                        <label class="ac-admin-field">Set status<select name="status">@foreach(['confirmed','checked_in','checked_out','completed','cancelled','no_show'] as $status)
                            <option value="{{ $status }}" @selected($booking->status===$status)>{{ \Illuminate\Support\Str::headline($status) }}</option>@endforeach</select></label>
                        @if($booking->status === 'confirmed' && isset($quote['balance_due_at']) && $booking->paid_minor < $booking->total_minor)
                            <label><input type="checkbox" name="written_balance_agreement" value="1"> I verified a written payment agreement allowing check-in with an outstanding balance.</label>
                        @endif
                        <button>Update status</button>
                    </form>
                    @if($booking->kind==='room' && in_array($booking->status,['pending','awaiting_payment','confirmed'],true) && empty($quote['services']))
                        <details class="ac-admin-set"><summary>Reschedule stay</summary>
                            <form method="post" action="{{ route('admin.accommodation.booking.amend',$booking->id) }}" class="ac-admin-group">@csrf @method('PATCH')
                                @include('admin.accommodation.input',['name'=>'check_in','label'=>'New check-in','type'=>'date','value'=>$booking->check_in,'required'=>true])
                                @include('admin.accommodation.input',['name'=>'check_out','label'=>'New check-out','type'=>'date','value'=>$booking->check_out,'required'=>true])
                                <label><input type="checkbox" name="guest_agreed" value="1" required> The guest agreed to the requested change and any applicable price difference.</label>
                                <button>Check and reschedule</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif
            @if($finance)
                <section class="panel"><h2>Record offline transaction</h2>
                    <form method="post" action="{{ route('admin.accommodation.payment',$booking->id) }}" class="ac-admin-group">@csrf
                        <label class="ac-admin-field">Method<select name="method">@foreach(['cash','bank_transfer','mobile_money','refund'] as $method)<option value="{{ $method }}">{{ \Illuminate\Support\Str::headline($method) }}</option>@endforeach</select></label>
                        @include('admin.accommodation.input',['name'=>'amount','label'=>'Amount in '.$booking->currency,'required'=>true])
                        @include('admin.accommodation.input',['name'=>'reference','label'=>'Receipt or transaction reference','required'=>true])
                        <button>Record transaction</button>
                    </form>
                    <p class="subtle">Record refunds only after they have been processed by your payment provider or finance team.</p>
                </section>
                @if($payments->where('method','pesapal')->isNotEmpty())
                <section class="panel"><h2>Reconcile Pesapal payment</h2>
                    <form method="post" action="{{ route('admin.accommodation.payment.reconcile',$booking->id) }}" class="ac-admin-group">@csrf
                        <label class="ac-admin-field">Transaction<select name="reference">@foreach($payments->where('method','pesapal') as $payment)<option>{{ $payment->reference }}</option>@endforeach</select></label>
                        @include('admin.accommodation.input',['name'=>'tracking','label'=>'Pesapal tracking ID','required'=>true])
                        <button>Verify with Pesapal</button>
                    </form>
                </section>
                @endif
            @endif
        </aside>
    </div>
@endsection
