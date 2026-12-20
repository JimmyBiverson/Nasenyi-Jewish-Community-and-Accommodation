<x-accommodation.layout :title="$topic" :noindex="$kind !== 'contact'" :intro="$kind === 'contact' ? 'Ask our team about stays, transfers, meals or an existing reservation.' : 'Request availability and a personalised quotation.'">
    @php($general = $kind === 'contact')
    <div class="ac-wrap ac-section ac-split">
        <form class="ac-panel ac-flow" method="post" action="{{ route('accommodation.enquiry.store', compact('kind','selection')) }}">
            @csrf
            <h2>{{ $kind === 'package' ? 'Plan your journey' : 'Tell us about your plans' }}</h2>
            @include('accommodation.errors')
            @if(session('enquiry_reference'))
                <section class="ac-feedback" aria-label="Enquiry reference">
                    <p>Your enquiry reference is <strong>{{ session('enquiry_reference') }}</strong>. Save it to check for feedback.</p>
                    <a href="{{ route('accommodation.manage') }}#track-enquiry">Track your enquiry</a>
                </section>
            @endif
            <div class="ac-form-grid">
                <label>Full name<input name="name" autocomplete="name" maxlength="200" required value="{{ old('name') }}"></label>
                <label>Email address<input name="email" type="email" autocomplete="email" maxlength="254" required value="{{ old('email') }}"></label>
                <label>Phone with country code<input name="phone" type="tel" autocomplete="tel" maxlength="24" placeholder="+256…" required value="{{ old('phone') }}"></label>
                <label>{{ $kind === 'transfer' ? 'Pickup date' : 'Expected arrival (EAT)' }}<input name="arrival" type="date" @required(! $general) min="{{ now('Africa/Kampala')->toDateString() }}" value="{{ old('arrival') }}"></label>
                <label>{{ $kind === 'transfer' ? 'Passengers' : 'Number of guests' }}<input name="guests" type="number" min="1" max="500" @required(! $general) value="{{ old('guests', $general ? null : 2) }}"></label>
                @if($general)
                    <label>What can we help with?<select name="subject" required>
                        @foreach(['Room availability', 'Existing reservation', 'Airport transfer', 'Kosher meals', 'Other accommodation question'] as $subject)
                            <option @selected(old('subject') === $subject)>{{ $subject }}</option>
                        @endforeach
                    </select></label>
                    <label>Reservation reference, if you have one<input name="reference" maxlength="44" value="{{ old('reference') }}"></label>
                @elseif($kind === 'package')
                    <label>Duration of stay (days)<input name="duration" type="number" min="1" max="365" required value="{{ old('duration', match($selection) {'shabbat-weekend','jewish-festivals'=>3, 'jewish-heritage'=>5, 'community-impact'=>8, 'extended-stay'=>14, default=>7}) }}"></label>
                @elseif($kind === 'transfer')
                    <label>Pickup time (EAT, if known)<input name="time" type="time" value="{{ old('time') }}"></label>
                    <label>Pickup location<input name="origin" maxlength="140" required value="{{ old('origin', $selection === 'airport-pickup' || $selection === 'round-trip' ? 'Entebbe International Airport' : ($selection === 'airport-drop-off' ? 'Nasenyi Jewish Community' : '')) }}"></label>
                    <label>Destination<input name="destination" maxlength="140" required value="{{ old('destination', $selection === 'airport-drop-off' ? 'Entebbe International Airport' : ($selection === 'airport-pickup' || $selection === 'round-trip' ? 'Nasenyi Jewish Community' : '')) }}"></label>
                    @if($selection === 'round-trip')<label>Return date<input name="return_date" type="date" required min="{{ now('Africa/Kampala')->toDateString() }}" value="{{ old('return_date') }}"></label>@endif
                    <label>Flight number (if applicable)<input name="flight" maxlength="40" value="{{ old('flight') }}"></label>
                    <label>Luggage pieces (optional)<input name="luggage" type="number" min="0" max="500" value="{{ old('luggage') }}"></label>
                @endif
            </div>
            @if($kind === 'package')
                <fieldset class="ac-service-options"><legend>Select your preferred services</legend>
                    @foreach(config('hospitality.journey_services') as $service)
                        <label class="ac-choice"><input name="services[]" type="checkbox" value="{{ $service }}" @checked(in_array($service, (array) old('services', ['Accommodation']), true))>{{ $service }}</label>
                    @endforeach
                </fieldset>
            @endif
            <label>{{ $general ? 'Message' : ($kind === 'dining' ? 'Preferred meal plan or dietary needs (optional)' : 'Additional arrangements (optional)') }}<textarea name="details" maxlength="2200" rows="4" @required($general)>{{ old('details') }}</textarea></label>
            <p>Read the <a href="{{ route('accommodation.privacy') }}">Accommodation Privacy Policy</a> for how we handle your enquiry.</p>
            <button class="ac-button ac-gold">Send enquiry</button>
        </form>
        <aside class="ac-aside"><section class="ac-panel">
            <h2>What happens next</h2>
            <p>{{ $general ? 'The accommodation team will reply to the email address you provide.' : 'Our reservations team will confirm what is available and provide an itemised quote for the services you request.' }}</p>
            <p><a href="{{ route('accommodation.page','policies') }}">Read the booking policies</a></p>
            <p><a href="mailto:{{ \App\Services\WebsiteAlerts::INBOX }}">{{ \App\Services\WebsiteAlerts::INBOX }}</a></p>
            @if($general)
                <p>Nasenyi, Mugiti Sub-county<br>Budaka District, Uganda</p>
                @if($phone = \App\Services\AccommodationBooking::settings()['contact_phone'])
                    <p><a href="tel:{{ preg_replace('/[^+0-9]/','',$phone) }}">{{ $phone }}</a></p>
                @endif
            @endif
        </section></aside>
    </div>
</x-accommodation.layout>
