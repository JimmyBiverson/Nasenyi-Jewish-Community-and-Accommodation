@if($showHeading)<h2>Website submissions and reservations</h2>@endif
@forelse($websiteAlerts as $alert)
    <div class="notification-row">
        <a href="{{ \App\Services\WebsiteAlerts::url($alert) }}">{{ $alert->label }}</a>
        <p>Email {{ $alert->delivery }} · {{ \App\Http\Controllers\Admin\AnalyticsController::time($alert->created_at) }} EAT</p>
        @if($showHeading && $alert->delivery === 'failed')
            <form method="post" action="{{ route('admin.notifications.retry-email', $alert->id) }}">@csrf<button class="ghost">Retry email</button></form>
        @endif
    </div>
@empty
    @if($showHeading)<p class="subtle">No website submissions or reservation notifications yet.</p>@endif
@endforelse
