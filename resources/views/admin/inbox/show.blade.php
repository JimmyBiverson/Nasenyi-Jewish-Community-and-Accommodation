@extends('admin.layout')
@section('title', 'Contact message')
@section('main')
    <a class="breadcrumbs" href="{{ route($inbox['route'].'.index') }}">← {{ $inbox['title'] }}</a>
    <header class="page-head"><h1>Message from {{ $message->name }}</h1></header>
    <article class="panel">
        <dl>
            <dt>Email address</dt><dd><a href="mailto:{{ $message->email }}">{{ $message->email }}</a></dd>
            @if($message->phone)<dt>Phone</dt><dd><a href="tel:{{ preg_replace('/[^+0-9]/','',$message->phone) }}">{{ $message->phone }}</a></dd>@endif
            @if($message->enquiry_reference)
                <dt>Enquiry reference</dt><dd><code>{{ $message->enquiry_reference }}</code></dd>
            @endif
            <dt>Received</dt><dd>{{ $message->created_at?->format('j M Y, H:i') }}</dd>
            <dt>Status</dt><dd>{{ $message->read_at ? 'Read' : 'Unread' }}</dd>
        </dl>
        <h2>Message</h2>
        <p class="body-text" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $message->message }}</p>
        <div class="actions">
            @if($message->enquiry_reference)
                <form action="{{ route('admin.accommodation.enquiries.reference', $message) }}" method="post">
                    @csrf
                    <button type="submit" class="ghost">Resend reference email</button>
                </form>
            @endif
            <form action="{{ route($inbox['route'].'.update', $message) }}" method="post">
                @csrf
                @method('PATCH')
                <button type="submit" class="ghost">Mark {{ $message->read_at ? 'unread' : 'read' }}</button>
            </form>
            <form action="{{ route($inbox['route'].'.destroy', $message) }}" method="post" onsubmit="return confirm('Delete this message?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="danger">Delete message</button>
            </form>
        </div>
        @if($message->enquiry_reference)<p class="subtle">If the guest cannot open their email, verify their contact details before sharing the reference.</p>@endif
    </article>
    @include('admin.inbox.reply', ['replyAction' => route($inbox['route'].'.reply', $message), 'replyRecipient' => $message->email, 'replySender' => $inbox['sender']])
@endsection
