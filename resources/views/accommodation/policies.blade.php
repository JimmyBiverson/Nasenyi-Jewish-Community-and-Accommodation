@php
    $blocks = preg_split('/\n(?=\d+\. |Additional accommodation terms\n)/', $terms);
    $introduction = array_shift($blocks);
    $sections = collect($blocks)->map(function ($section) {
        [$heading, $body] = explode("\n", $section, 2);

        return ['heading' => $heading, 'id' => \Illuminate\Support\Str::slug($heading), 'parts' => explode("\n\n", trim($body))];
    });
    $version = \App\Services\AccommodationPolicy::version($terms);
@endphp
<x-accommodation.layout title="Accommodation Booking Terms and Conditions" :settings="$settings" intro="Nasenyi Jewish Community Limited by Guarantee">
    <div class="ac-wrap ac-section ac-flow">
        <div class="ac-tile-grid ac-policy-facts">
            <span><strong>USD 22</strong> standard room rate per night</span>
            <span><strong>30%</strong> standard booking deposit</span>
            <span><strong>72 hours</strong> balance due before check-in</span>
            <span><strong>2:00 PM / 11:00 AM</strong> check-in and check-out (EAT)</span>
        </div>
        <div class="ac-actions">
            <a class="ac-button ac-gold" href="{{ route('accommodation.policy.download') }}" download>Download Booking Policy</a>
            <a class="ac-button ac-light" href="#5-cancellation-and-refund-policy">Cancellation and Refund Policy</a>
            <a class="ac-button ac-light" href="{{ route('accommodation.privacy') }}">Privacy Policy</a>
        </div>
        <div class="ac-split">
            <article class="ac-panel ac-policy">
                @foreach(array_slice(explode("\n\n", trim($introduction)), 2) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                @foreach($sections as $section)
                    <section id="{{ $section['id'] }}">
                        <h2>{{ $section['heading'] }}</h2>
                        @foreach($section['parts'] as $part)
                            @if(str_starts_with($part, '* '))
                                <ul>@foreach(explode("\n", $part) as $line)<li>{{ substr($line, 2) }}</li>@endforeach</ul>
                            @elseif(str_starts_with($part, "Cancellation notice\t"))
                                <table class="ac-editorial-table">
                                    <thead><tr><th scope="col">Cancellation notice</th><th scope="col">Refund entitlement</th></tr></thead>
                                    <tbody>@foreach(array_slice(explode("\n", $part), 1) as $line)
                                        @php([$notice, $refund] = explode("\t", $line, 2))
                                        <tr><th scope="row">{{ $notice }}</th><td>{{ $refund }}</td></tr>
                                    @endforeach</tbody>
                                </table>
                            @else
                                <p class="ac-prose">{{ $part }}</p>
                            @endif
                        @endforeach
                    </section>
                @endforeach
                <small>Policy version {{ substr($version, 0, 12) }}</small>
            </article>
            <aside class="ac-aside ac-flow">
                <nav class="ac-panel ac-policy-index" aria-label="Booking policy contents">
                    <h2>In this policy</h2>
                    @foreach($sections as $section)<a href="#{{ $section['id'] }}">{{ $section['heading'] }}</a>@endforeach
                </nav>
                <section class="ac-panel ac-flow">
                    <h2>Manage a reservation</h2>
                    @foreach(['cancellation'=>'Request Cancellation', 'refund'=>'Request Refund', 'amendment'=>'Modify Reservation'] as $intent => $label)
                        <a class="ac-button ac-light" href="{{ route('accommodation.manage', ['intent'=>$intent]) }}">{{ $label }}</a>
                    @endforeach
                    <a class="ac-button" href="{{ route('accommodation.contact') }}">Contact Reservations</a>
                </section>
            </aside>
        </div>
    </div>
</x-accommodation.layout>
