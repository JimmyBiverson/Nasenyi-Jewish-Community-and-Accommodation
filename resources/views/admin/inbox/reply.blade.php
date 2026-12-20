<section class="panel">
    <h2>Reply by email</h2>
    <form method="post" action="{{ $replyAction }}">
        @csrf
        <input type="hidden" name="reply_key" value="{{ old('reply_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <p>Send to <strong>{{ $replyRecipient }}</strong> as {{ $replySender }} using the configured SMTP account.</p>
        <div class="field">
            <label for="reply">Message</label>
            <textarea id="reply" name="reply" rows="5" maxlength="5000" required>{{ old('reply') }}</textarea>
        </div>
        <button type="submit">Send reply</button>
    </form>
    @if($replies->isNotEmpty())
        <h3>Previous replies</h3>
        @foreach($replies as $reply)
            <article class="notification-row">
                <small>{{ \Carbon\CarbonImmutable::parse($reply->created_at)->format('j M Y, H:i') }} · {{ match($reply->delivery) {'sent'=>'Sent','failed'=>'Delivery failed',default=>'Queued'} }}</small>
                <p class="body-text" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $reply->body }}</p>
            </article>
        @endforeach
    @endif
</section>
