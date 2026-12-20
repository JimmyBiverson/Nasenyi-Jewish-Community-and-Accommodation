<x-accommodation.layout title="Accommodation Privacy Policy" :settings="$settings" intro="How we handle your information when you enquire or reserve.">
    <article class="ac-wrap ac-section">
        <div class="ac-panel ac-policy">
            @if(filled($settings['privacy']))
                <p class="ac-prose">{{ $settings['privacy'] }}</p>
            @else
                <h2>Information we collect</h2>
                <p>When you enquire or book, we collect your name and contact details, travel dates, guest counts and the information you choose to share about requested services. We record payments, reservation changes and communications relating to your booking.</p>
                <h2>How we use it</h2>
                <p>We use this information to respond to enquiries, administer your stay, process payments and refunds, issue receipts, identify guests and meet safety or lawful registration requirements. We share relevant details with the payment provider or confirmed service providers when needed to arrange your booking.</p>
                <p>Online card or mobile money payments are entered on the payment provider’s checkout. The reservation system records the payment outcome and transaction reference.</p>
                <h2>Access and retention</h2>
                <p>Access to booking records is restricted to staff with the relevant permissions. Records are kept as needed to manage reservations, handle disputes and meet accounting and other applicable obligations.</p>
                <h2>Privacy enquiries</h2>
                <p>To ask about information relating to your reservation, request access or corrections, or exercise applicable privacy rights, contact <a href="mailto:info@nasenyijewishcommunity.or.ug">info@nasenyijewishcommunity.or.ug</a>.</p>
            @endif
            <a class="ac-button ac-light" href="{{ route('accommodation.page','policies') }}">Booking Terms and Conditions</a>
        </div>
    </article>
</x-accommodation.layout>
