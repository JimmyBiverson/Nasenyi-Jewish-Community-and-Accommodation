@php($transport = \App\Services\HospitalityPresentation::transport())
<section class="ac-flow">
    <div class="ac-editorial-intro">
        <h2>Your Journey Begins with Us</h2>
        <p>Travelling to a new destination should be an exciting and comfortable experience. Nasenyi Jewish Community assists guests in arranging transportation from Entebbe International Airport and other selected locations across Uganda.</p>
        <p>Whether you are travelling individually, with your family or as part of an organised group, we can help coordinate transportation according to your travel schedule and personal requirements.</p>
        <p><span lang="he" dir="rtl">דרך צלחה</span> — Wishing you a safe journey.</p>
    </div>
    <h2>Transportation services</h2>
    <div class="ac-grid">
        @foreach($transport as $selection => $transfer)
            @php([$name, $description, $action] = $transfer)
            <article class="ac-panel ac-editorial-card ac-image-card">
                <x-accommodation.photo :photo="$transfer[3] ?? null" />
                <h3>{{ $name }}</h3><p>{{ $description }}</p>
                <a class="ac-button ac-light" href="{{ route('accommodation.enquiry.show', ['kind'=>'transfer','selection'=>$selection]) }}">{{ $action }}</a>
            </article>
        @endforeach
    </div>
    <section class="ac-editorial-section">
        <h2>Our service commitments</h2>
        <div class="ac-tile-grid">@foreach(config('hospitality.transfer_commitments') as $commitment)<span>{{ $commitment }}</span>@endforeach</div>
    </section>
    <section class="ac-panel">
        <h2>Transportation during Shabbat and Jewish festivals</h2>
        <p>As a Jewish community, we observe Shabbat and Jewish festivals as important periods of religious reflection, worship and rest. Guests whose travel schedules coincide with these occasions are encouraged to communicate their transportation requirements in advance.</p>
        <p>Our team will advise on available arrangements while respecting the religious traditions and practices of the community.</p>
    </section>
    <section class="ac-editorial-section ac-faq">
        <h2>Frequently asked questions</h2>
        @foreach(config('hospitality.transfer_faqs') as $question => $answer)
            <details class="ac-panel"><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
        @endforeach
    </section>
    <section class="ac-panel ac-tinted">
        <h2>From Arrival to Departure, We Are Here to Assist</h2>
        <p>Allow us to help coordinate your journey so that you can focus on discovering Uganda, experiencing Jewish heritage and creating meaningful memories.</p>
        <div class="ac-actions">
            <a class="ac-button ac-gold" href="{{ isset($transport['private']) ? route('accommodation.enquiry.show',['kind'=>'transfer','selection'=>'private']) : route('accommodation.contact') }}">Request a Transfer</a>
            <a class="ac-button" href="{{ route('accommodation.contact') }}">Contact Transportation Team</a>
            <a class="ac-button ac-light" href="{{ route('accommodation.rooms') }}">Book Your Stay</a>
        </div>
    </section>
</section>
