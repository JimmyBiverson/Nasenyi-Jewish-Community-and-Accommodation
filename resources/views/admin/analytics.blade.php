@extends('admin.layout')
@section('title', 'Visitor Analytics')
@section('main')
    @include('admin.banner', ['heading' => 'Visitor Analytics Dashboard', 'description' => 'Measure traffic, discover what visitors read, and review recent anonymous sessions.'])
    <div class="analytics-toolbar no-print">
        <form action="{{ route('admin.analytics') }}" class="analytics-dates">
            <label>Period <select name="period">@foreach(['today'=>'Today','yesterday'=>'Yesterday','7'=>'Last 7 days','30'=>'Last 30 days','month'=>'This month','last-month'=>'Last month','year'=>'This year','custom'=>'Custom'] as $key=>$option)<option value="{{ $key }}" @selected($period===(string)$key)>{{ $option }}</option>@endforeach</select></label>
            <label>From <input type="date" name="from" value="{{ $start }}"></label><label>To <input type="date" name="to" value="{{ $end }}"></label><button>Apply</button>
        </form>
        <span class="live-chip"><span aria-hidden="true"></span><strong data-live-active>{{ $totals['Active visitors'] }}</strong> active now</span>
        <span class="live-chip live-today"><strong data-live-visits>{{ $totals['Visits today'] }}</strong> visits today</span>
        <span class="live-chip live-today"><strong data-live-views>–</strong> page views today</span>
        <a class="button ghost" href="{{ route('admin.analytics.export', request()->only('period','from','to')) }}">Export CSV</a>
        <button class="ghost" type="button" data-print>Print report</button>
        <a class="button ghost" href="#analytics-settings">Settings</a>
    </div>
    <p class="analytics-period">{{ $start }} – {{ $end }} · East Africa Time</p>
    @include('admin.metrics', ['counts'=>$totals])
    <div class="analytics-charts">
        <section class="panel"><h2>Visitors over time</h2>@include('admin.chart', ['labels'=>$series['labels'], 'datasets'=>['Visitors'=>$series['visitors'],'Visits'=>$series['visits'],'Page views'=>$series['views']], 'accessibleLabel'=>'Daily visitors and page views'])</section>
        <section class="panel"><h2>Visits by day and visitor type</h2>@include('admin.chart', ['labels'=>$series['labels'], 'datasets'=>['New'=>$series['new'],'Returning'=>$series['returning']], 'type'=>'bar', 'accessibleLabel'=>'New and returning visits per day'])</section>
        <section class="panel" aria-label="Live visitor notifications">
            <div class="panel-title"><h2>Live notifications</h2><a href="{{ route('admin.notifications') }}">View all →</a></div>
            <div data-live-feed><p class="subtle">New sessions appear here after visitors allow analytics.</p></div>
        </section>
    </div>
    <div class="analytics-breakdowns">
        @foreach($reports as $title=>$items)
            <section class="panel"><h2>{{ $title }}</h2>
                @forelse($items as $label=>$count)
                    <div class="rank-row"><span>{{ $title === 'Visitor locations' ? \App\Http\Controllers\Admin\AnalyticsController::country($label ?: null) : ($label ?: 'Unknown') }}</span><strong>{{ number_format($count) }} @if($title === 'Visitor locations')<small>{{ number_format(100 * $count / max(1, $totals['Visitors']), 1) }}%</small>@endif</strong>
                        <progress aria-label="{{ $label ?: 'Unknown' }}" max="{{ max($items) }}" value="{{ $count }}"></progress></div>
                @empty<p class="subtle">No data in this period.</p>@endforelse
            </section>
        @endforeach
    </div>
    <section class="panel" id="anonymous-traffic">
        <div class="panel-title"><h2>Anonymous traffic by location and hour (EAT)</h2></div>
        <p class="subtle">Public page requests regardless of optional analytics choice. These are page requests rather than unique visitors. Estimates use broad network locations. No visitor identifier or IP address is saved in these totals. Groups with fewer than five requests are hidden.</p>
        <div class="table-scroll"><table><thead><tr><th>Hour (EAT)</th><th>Country</th><th>City (approximate)</th><th>Page requests</th></tr></thead><tbody>
        @forelse($trafficTotals as $row)
            <tr><td>{{ substr($row->hour,0,16) }}</td><td>{{ $row->country === 'ZZ' ? 'Unknown' : \App\Http\Controllers\Admin\AnalyticsController::country($row->country) }}</td><td>{{ $row->city }}</td><td>{{ number_format($row->requests) }}</td></tr>
        @empty<tr><td colspan="4">No reportable groups yet. Data will appear as requests accumulate.</td></tr>@endforelse
        </tbody></table></div>
        <p class="subtle">Location estimates: <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (Lite). VPNs, mobile networks and proxies may affect accuracy.</p>
    </section>
    <section class="panel" id="visitor-sessions">
        <div class="panel-title"><h2>Recent visitor sessions</h2><form class="analytics-search no-print" action="{{ route('admin.analytics') }}">
            <input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="from" value="{{ $start }}"><input type="hidden" name="to" value="{{ $end }}">
            <input name="visitor" aria-label="Visitor reference, country code or city" placeholder="Visitor reference, country code or city" value="{{ request()->query('visitor') }}"><button>Search</button>
        </form></div>
        <div class="table-scroll"><table><thead><tr><th>Visitor</th><th>Country</th><th>City (approximate)</th><th>Device / browser</th><th>Started (EAT)</th><th>Views</th><th>Duration</th><th>Active (EAT)</th><th>Type</th></tr></thead><tbody>
        @forelse($sessions as $item)<tr>
            <td><button class="link-button" type="button" data-session-url="{{ route('admin.analytics.session',$item->id) }}">{{ \App\Http\Controllers\Admin\AnalyticsController::label($item->visitor_id) }}</button></td>
            <td>{{ \App\Http\Controllers\Admin\AnalyticsController::country($item->country) }}</td><td>{{ $item->city ?: 'Unknown' }}</td><td>{{ $item->device }} · {{ $item->browser }}</td>
            <td>{{ \App\Http\Controllers\Admin\AnalyticsController::time($item->started_at) }}</td><td>{{ $item->views }}</td>
            <td>{{ gmdate('H:i:s', max(0, strtotime($item->last_seen)-strtotime($item->started_at))) }}</td><td>{{ \App\Http\Controllers\Admin\AnalyticsController::time($item->last_seen) }}</td>
            <td><span class="pill">{{ $item->returning ? 'Returning' : 'New' }}</span></td>
        </tr>@empty<tr><td colspan="9">No matching sessions. Visitors appear after allowing analytics.</td></tr>@endforelse
        </tbody></table></div>@include('admin.pagination', ['results' => $sessions])
    </section>
    <dialog id="visitor-drawer" @if(ctype_digit((string)request()->query('inspect', ''))) data-initial-session="{{ route('admin.analytics.session', (int)request()->query('inspect')) }}" @endif>
        <header class="panel-title"><h2>Visitor detail</h2><form method="dialog"><button class="ghost" aria-label="Close visitor detail">×</button></form></header>
        <div data-session-content aria-live="polite"></div>
    </dialog>
    <details class="panel analytics-settings no-print" id="analytics-settings" @if($errors->any()) open @endif>
        <summary>Analytics and notification settings</summary>
        <form action="{{ route('admin.analytics.settings') }}" method="post" class="form-grid">@csrf @method('PATCH')
            @foreach(['enabled'=>'Collect consented visitor analytics','dashboard'=>'Show new sessions in the notification centre','email'=>'Send visitor emails','first_only'=>'Notify for first-time visitors only','filter_bots'=>'Exclude known bots and automated traffic','pageview_alerts'=>'Notify when a session opens another page'] as $key=>$label)
                <label><input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key])> {{ $label }}</label>
            @endforeach
            <label class="field">Retention days <input type="number" name="retention_days" min="7" max="365" required value="{{ old('retention_days',$settings['retention_days']) }}"></label>
            <label class="field">Email frequency <select name="frequency">@foreach(['session'=>'Per session','hourly'=>'Hourly summary','daily'=>'Daily summary','weekly'=>'Weekly summary'] as $key=>$label)<option value="{{ $key }}" @selected($settings['frequency']===$key)>{{ $label }}</option>@endforeach</select></label>
            <label class="field">Quiet hours begin (EAT) <input type="time" name="quiet_start" value="{{ $settings['quiet_start'] }}"></label>
            <label class="field">Quiet hours end (EAT) <input type="time" name="quiet_end" value="{{ $settings['quiet_end'] }}"></label>
            <label class="field">Recipients <textarea name="recipients">{{ implode(', ', $settings['recipients']) }}</textarea></label>
            <label class="field">Excluded IP addresses <textarea name="excluded_ips">{{ implode(', ', $settings['excluded_ips']) }}</textarea></label>
            <div><button>Save settings</button></div>
        </form>
    </details>
@endsection
