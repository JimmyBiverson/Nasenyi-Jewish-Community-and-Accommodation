<x-accommodation.layout title="Track Your Enquiry" intro="Review your original request and replies from the accommodation team." :private="true">
    <div class="ac-wrap ac-section ac-split">
        <div class="ac-flow">
            <section class="ac-panel">
                <h2>Your request</h2>
                <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $enquiry->message }}</p>
            </section>
            <section class="ac-panel ac-flow">
                <h2>Replies from the accommodation team</h2>
                @forelse($replies as $reply)
                    <article class="ac-summary">
                        <time class="ac-muted">{{ \Carbon\CarbonImmutable::parse($reply->created_at)->setTimezone('Africa/Kampala')->format('j M Y, H:i') }} EAT</time>
                        <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $reply->body }}</p>
                    </article>
                @empty
                    <p>The team has received your request. Replies will appear here and will also be sent to your email.</p>
                @endforelse
            </section>
        </div>
        <aside class="ac-aside">
            <section class="ac-panel ac-flow">
                <h2>Enquiry summary</h2>
                <dl>
                    <dt>Enquiry reference</dt><dd>{{ $enquiry->enquiry_reference }}</dd>
                    <dt>Received</dt><dd>{{ $enquiry->created_at->copy()->setTimezone('Africa/Kampala')->format('j M Y') }}</dd>
                    <dt>Status</dt><dd>{{ $replies->isEmpty() ? 'Awaiting reply' : 'Reply posted' }}</dd>
                </dl>
                <a href="{{ route('accommodation.contact') }}">Contact the accommodation team</a>
                <form action="{{ route('accommodation.enquiry.close') }}" method="post">
                    @csrf
                    <button class="ac-button ac-light" type="submit">Close enquiry view</button>
                </form>
            </section>
        </aside>
    </div>
</x-accommodation.layout>
