@php($quote = $draft['review'])
<x-accommodation.layout title="Review & Payment" intro="Review your booking details before reserving." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.progress',['step'=>4])
        @include('accommodation.errors')
        <div class="ac-split">
            <form method="post" action="{{ route('accommodation.reserve') }}" class="ac-flow">
                @csrf
                <input type="hidden" name="terms_version" value="{{ $draft['terms_version'] }}">
                <section class="ac-panel"><h2>Guest and stay details</h2><p>{{ $draft['guest']['name'] }} · {{ $draft['guest']['email'] }}</p>
                    @if($quote['room_name'])<p>{{ $draft['stay']['check_in'] }} to {{ $draft['stay']['check_out'] }} · {{ $quote['rooms'] }} room(s)</p>@endif
                    <p>{{ $draft['stay']['adults'] }} adults, {{ $draft['stay']['children']??0 }} children</p><a href="{{ route('accommodation.booking',['step'=>2]) }}">Edit guest details</a></section>
                <section class="ac-panel"><h2>Payment method</h2>
                    @if($online && $quote['total_minor']>0)
                        <label class="ac-choice"><input type="radio" name="payment" value="online_full" required> Pay the full amount through Pesapal</label>
                        @if($quote['deposit_minor']<$quote['total_minor'])<label class="ac-choice"><input type="radio" name="payment" value="online" required> Pay the deposit through Pesapal</label>@endif
                    @endif
                    @if($settings['pay_on_arrival'] && $quote['total_minor']>0)<label class="ac-choice"><input type="radio" name="payment" value="arrival" required> Request a reservation and receive advance payment instructions</label>@endif
                    @if($quote['total_minor']===0)<label class="ac-choice"><input type="radio" name="payment" value="complimentary" required> Reserve complimentary services</label>@endif
                    @if(!$online && !$settings['pay_on_arrival'] && $quote['total_minor']>0)<p>Payment is currently unavailable. The accommodation team can help with your booking.</p><a href="{{ route('accommodation.contact') }}">Contact accommodation</a>@endif
                </section>
                <section class="ac-panel"><label class="ac-choice"><input type="checkbox" name="terms" value="1" required> <span>I am at least 18 years old and accept the <a href="{{ route('accommodation.page','policies') }}" target="_blank" rel="noopener">booking terms</a>. I have read the <a href="{{ route('accommodation.privacy') }}" target="_blank" rel="noopener">privacy policy</a>.</span></label></section>
                <div class="ac-actions ac-form-actions"><a class="ac-button ac-light" href="{{ route('accommodation.booking',['step'=>3]) }}">Back to add-ons</a>
                    @if($online || $settings['pay_on_arrival'] || $quote['total_minor']===0)<button class="ac-button ac-gold">Complete booking</button>@endif
                </div>
            </form>
            <aside class="ac-aside ac-sticky"><section class="ac-panel ac-summary"><h2>Booking summary</h2>@include('accommodation.breakdown')
                @if($quote['balance_due_at'] && $quote['total_minor'] > 0)
                    <p>{{ $quote['deposit_minor'] === $quote['total_minor'] ? 'Full payment is required to confirm this booking.' : 'Balance due by '.\Carbon\CarbonImmutable::parse($quote['balance_due_at'])->format('j M Y, g:i A').' EAT.' }}</p>
                @endif</section></aside>
        </div>
    </div>
</x-accommodation.layout>
