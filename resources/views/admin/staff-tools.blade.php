@extends('admin.layout')
@section('title', ucfirst($mode))
@section('main')
    <header class="page-head"><h1>{{ $mode === 'search' ? 'Search results' : ucfirst($mode) }}</h1>
        @if($mode === 'notifications')<form action="{{ route('admin.notifications.read') }}" method="post">@csrf<button>Mark all read</button></form>@endif
    </header>
    @if($mode === 'notifications')<section class="panel">@include('admin.website-alerts',['showHeading'=>true])</section>@endif
    <div class="panel">
    @if($mode === 'search')
        <form class="toolbar" action="{{ route('admin.search') }}"><label for="query">Search pages, posts and events</label><input id="query" name="q" value="{{ $term }}"><button>Search</button></form>
        @if($term !== '')
            <h2>Content</h2>
            @forelse($content as $record)<p><a href="{{ route('admin.content.edit', $record) }}">{{ $record->title }}</a> <span class="pill">{{ $record->type }}</span></p>@empty<p>No matching content.</p>@endforelse
            <h2>Events</h2>
            @forelse($events as $record)<p><a href="{{ route('admin.collections.edit', ['events', $record->id]) }}">{{ $record->title }}</a></p>@empty<p>No matching events.</p>@endforelse
        @endif
    @else
        @forelse($rows as $row)
            <div class="notification-row">
                @if($mode === 'notifications')
                    <strong>{{ $row->kind === 'email' ? 'Visitor email · '.($row->delivery ?? 'pending') : ($row->kind === 'pageview' ? 'Session viewed another page' : 'New website session') }}</strong>
                    <p>{{ \App\Http\Controllers\Admin\AnalyticsController::country($row->country) }} · {{ $row->device }} · {{ $row->browser }} · {{ $row->source }} · {{ $row->kind === 'pageview' ? $row->exit : $row->landing }}</p>
                    <a href="{{ route('admin.analytics', ['inspect' => $row->visitor_session_id]) }}">View session</a>
                @else
                    <strong>{{ str_replace(['admin.', '.'], ['', ' · '], $row->action) }}</strong>
                    <p>{{ $row->name ?: 'Unauthenticated' }} @if($row->resource) · Record {{ $row->resource }} @endif</p>
                @endif
                <time>{{ \App\Http\Controllers\Admin\AnalyticsController::time($row->created_at) }} EAT</time>
            </div>
        @empty<p>No records yet.</p>@endforelse
        @include('admin.pagination', ['results' => $rows])
    @endif
    </div>
@endsection
