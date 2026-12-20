@extends('admin.layout')
@section('title', 'Overview')
@section('main')
    @include('admin.banner', ['heading' => 'Nasenyi Admin Dashboard', 'description' => 'Manage your content, community events, media and donations.'])
    @include('admin.metrics')
    <div class="dashboard-grid">
        <section class="panel dash-traffic" id="visitor-traffic"><h2>Visitor traffic</h2><p class="subtle">Unique visitors by day · Last 30 days</p>
            @include('admin.chart', ['datasets' => ['Daily visitors' => $values], 'accessibleLabel' => 'Daily visitors over the last 30 days'])
            @if($staffAdmin)<a href="{{ route('admin.analytics') }}">Open analytics →</a>@endif
        </section>
        <section class="panel dash-content"><h2>Content overview</h2>
            <div class="dashboard-links">
                <a href="{{ route('admin.content.index', ['type' => 'post']) }}"><strong>{{ $counts['Published posts'] }}</strong> Blog posts</a>
                <a href="{{ route('admin.content.index', ['type' => 'page']) }}"><strong>{{ $counts['Website pages'] }}</strong> Pages</a>
                <a href="{{ route('admin.collections.index', 'gallery') }}"><strong>{{ $counts['Gallery images'] }}</strong> Media</a>
                <a href="{{ route('admin.collections.index', 'events') }}"><strong>{{ $counts['Upcoming events'] }}</strong> Events</a>
            </div>
        </section>
        <section class="panel dash-actions"><h2>Quick actions</h2><div class="dashboard-links">
            <a href="{{ route('admin.content.create', ['type' => 'post']) }}">＋ New blog post</a>
            <a href="{{ route('admin.collections.create', 'events') }}">＋ Create event</a>
            <a href="{{ route('admin.content.create', ['type' => 'page']) }}">＋ New page</a>
            <a href="{{ route('admin.collections.create', 'gallery') }}">＋ Upload gallery image</a>
        </div></section>
        <section class="panel dash-recent"><div class="panel-title"><h2>Recent blog posts</h2><a href="{{ route('admin.content.index', ['type'=>'post']) }}">View all →</a></div>
            <div class="table-scroll"><table><thead><tr><th>Title</th><th>Status</th><th>Updated</th></tr></thead><tbody>
            @forelse($recent as $entry)<tr><td><a href="{{ route('admin.content.edit', $entry) }}">{{ $entry->title }}</a></td><td><span class="pill">{{ $entry->status }}</span></td><td>{{ $entry->updated_at?->format('M j, Y') }}</td></tr>
            @empty<tr><td colspan="3">No blog posts yet.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        @if($staffAdmin)
            <section class="panel dash-activity"><div class="panel-title"><h2>Recent activity</h2><a href="{{ route('admin.activity') }}">View log →</a></div>
                @forelse($activity as $item)<p>{{ str_replace(['admin.', '.'], ['', ' · '], $item->action) }} <small class="subtle">{{ \App\Http\Controllers\Admin\AnalyticsController::time($item->created_at) }}</small></p>@empty<p class="subtle">No activity recorded yet.</p>@endforelse
            </section>
            <section class="panel dash-donations"><div class="panel-title"><h2>Donation revenue</h2><a href="{{ route('admin.donations.index') }}">Donations →</a></div>
                @if($giftSeries)@include('admin.chart', ['datasets' => $giftSeries, 'type' => 'bar', 'accessibleLabel' => 'Verified donations by currency'])@else<p class="subtle">No verified donations in the last 30 days.</p>@endif
            </section>
        @endif
        <section class="panel dash-events"><div class="panel-title"><h2>Upcoming events</h2><a href="{{ route('admin.collections.index', 'events') }}">View all →</a></div>
            @forelse($events as $item)<p><a href="{{ route('admin.collections.edit', ['events', $item->id]) }}">{{ $item->title }}</a> · {{ $item->starts_at->setTimezone('Africa/Kampala')->format('M j, H:i') }} EAT</p>@empty<p class="subtle">No upcoming events.</p>@endforelse
        </section>
        <section class="panel dash-media"><div class="panel-title"><h2>Media highlights</h2><a href="{{ route('admin.collections.index', 'gallery') }}">Open gallery →</a></div>
            <div class="dashboard-media">@foreach($media as $item)<a href="{{ route('admin.collections.edit', ['gallery', $item->id]) }}" title="{{ $item->title }}"><img src="{{ $item->path }}" alt="{{ $item->alt_text }}" loading="lazy"></a>@endforeach</div>
            @if($media->isEmpty())<p class="subtle">No gallery media yet.</p>@endif
        </section>
        @if($staffAdmin)<section class="panel dash-alerts"><h2>Recent notifications</h2>
            <div data-website-alerts aria-live="polite">@include('admin.website-alerts',['showHeading'=>false])</div>
            @forelse($alerts as $alert)<p><a href="{{ route('admin.analytics', ['inspect'=>$alert->visitor_session_id]) }}">{{ $alert->kind === 'pageview' ? 'Session viewed another page' : 'New website session' }}</a> · {{ \App\Http\Controllers\Admin\AnalyticsController::time($alert->created_at) }} EAT</p>@empty<p class="subtle">No visitor notifications yet.</p>@endforelse
        </section>@endif
    </div>
@endsection
