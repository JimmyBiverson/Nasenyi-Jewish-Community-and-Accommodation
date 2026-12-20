<x-accommodation.layout title="Manage My Booking" intro="Open your reservation or check for replies to an enquiry." :private="true">
    <div class="ac-wrap ac-section">
        @include('accommodation.errors')
        <div class="ac-service-pair">
        <form class="ac-panel ac-flow" action="{{ route('accommodation.lookup') }}" method="post">
            @csrf
            <h2>{{ match(request()->query('intent')) {'amendment'=>'Modify Reservation','cancellation'=>'Request Cancellation','refund'=>'Request Refund',default=>'Find your reservation'} }}</h2>
            <p>Open the link emailed to you and select the appropriate option under Reservation requests.</p>
            <label>Booking reference<input name="reference" value="{{ old('reference') }}" placeholder="NAS-…" required maxlength="44"></label>
            <label>Booking email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="254"></label>
            <button type="submit" class="ac-button ac-gold">Send secure booking link</button>
            <a href="{{ route('accommodation.contact') }}">Contact accommodation support</a>
        </form>
        <form id="track-enquiry" class="ac-panel ac-flow" action="{{ route('accommodation.enquiry.access') }}" method="post">
            @csrf
            <h2>Track an enquiry</h2>
            <p>Use the reference from your confirmation or ask the accommodation team for it. You can see your request and replies here.</p>
            <label>Enquiry reference<input name="enquiry_reference" placeholder="ENQ-…" autocomplete="off" maxlength="28" required></label>
            <label>Enquiry email address<input type="email" name="enquiry_email" value="{{ old('enquiry_email') }}" autocomplete="email" maxlength="254" required></label>
            <button type="submit" class="ac-button ac-gold">View enquiry and replies</button>
        </form>
        </div>
    </div>
</x-accommodation.layout>
