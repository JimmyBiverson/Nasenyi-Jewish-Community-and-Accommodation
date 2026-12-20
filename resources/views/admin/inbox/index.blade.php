@extends('admin.layout')
@section('title', $inbox['title'])
@section('main')
    <header class="page-head"><h1>{{ $inbox['title'] }}</h1></header>
    <section class="panel">
        @if($inbox['channel'] === \App\Models\ContactMessage::ACCOMMODATION)
            <form method="post" action="{{ route('admin.accommodation.enquiries.find') }}" class="toolbar">
                @csrf
                <label for="enquiry-reference">Enquiry reference</label>
                <input id="enquiry-reference" name="enquiry_reference" maxlength="28" required placeholder="ENQ-…">
                <button type="submit">Find enquiry</button>
            </form>
        @endif
        @if($messages->isEmpty())
            <p class="subtle">No messages yet.</p>
        @else
            <div class="table-scroll"><table>
                <thead><tr><th scope="col">Name</th><th scope="col">Email address</th><th scope="col">Received</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach($messages as $message)
                    <tr>
                        <td><a href="{{ route($inbox['route'].'.show', $message) }}">{{ $message->name }}</a>
                            @if($message->enquiry_reference)<br><small>{{ $message->enquiry_reference }}</small>@endif
                        </td>
                        <td>{{ $message->email }}</td>
                        <td>{{ $message->created_at?->format('j M Y') }}</td>
                        <td><span class="pill">{{ $message->read_at ? 'Read' : 'Unread' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @include('admin.pagination', ['results' => $messages])
        @endif
    </section>
@endsection
