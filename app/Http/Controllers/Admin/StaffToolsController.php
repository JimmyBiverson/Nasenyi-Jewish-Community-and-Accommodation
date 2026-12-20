<?php

namespace App\Http\Controllers\Admin;

use App\Models\CommunityEvent;
use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Services\VisitorMetrics;
use App\Services\WebsiteAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StaffToolsController
{
    public function search(Request $request): View
    {
        $term = $request->string('q')->trim()->limit(100, '')->toString();
        $content = $term === '' ? collect() : ContentEntry::whereLike('title', '%'.$term.'%')->orderBy('title')->limit(20)->get();
        $events = $term === '' ? collect() : CommunityEvent::whereLike('title', '%'.$term.'%')->orderBy('starts_at')->limit(10)->get();

        return view('admin.staff-tools', compact('term', 'content', 'events') + ['mode' => 'search']);
    }

    public function notifications(): View
    {
        return view('admin.staff-tools', [
            'mode' => 'notifications',
            'websiteAlerts' => WebsiteAlerts::recent(25, WebsiteAlerts::COMMUNITY_KINDS),
            'rows' => DB::table('visitor_notification_logs as n')->join('visitor_sessions as s', 's.id', '=', 'n.visitor_session_id')
                ->latest('n.created_at')->orderByDesc('n.id')->paginate(25, ['n.*', 's.country', 's.device', 's.landing', 's.browser', 's.source', 's.exit']),
        ]);
    }

    public function markRead(): RedirectResponse
    {
        $now = now();
        DB::transaction(function () use ($now): void {
            DB::table('visitor_notification_logs')->whereIn('kind', ['dashboard', 'pageview'])->whereNull('read_at')->update(['read_at' => $now]);
            DB::table('website_alerts')->whereIn('kind', WebsiteAlerts::COMMUNITY_KINDS)->whereNull('read_at')->update(['read_at' => $now]);
            ContactMessage::where('channel', ContactMessage::WEBSITE)->whereNull('read_at')->update(['read_at' => $now]);
        });

        return back()->with('status', 'Notifications marked as read.');
    }

    public function retryEmail(int $alert): RedirectResponse
    {
        WebsiteAlerts::retry($alert, WebsiteAlerts::COMMUNITY_KINDS);

        return back()->with('status', 'Retry requested for this notification.');
    }

    public function pulse(): JsonResponse
    {
        $today = now(VisitorMetrics::ZONE)->toDateString();

        return response()->json([
            'today' => [
                'visits' => VisitorMetrics::sessions($today, $today)->count(),
                'views' => VisitorMetrics::views($today, $today)->count(),
            ],
            'unread' => DB::table('visitor_notification_logs')->whereIn('kind', ['dashboard', 'pageview'])->whereNull('read_at')->count()
                + DB::table('website_alerts')->whereIn('kind', WebsiteAlerts::COMMUNITY_KINDS)->whereNull('read_at')->count(),
            'active' => DB::table('visitor_sessions')->where('last_seen', '>=', now()->subMinutes(5))->distinct()->count('visitor_id'),
            'website' => WebsiteAlerts::recent(5, WebsiteAlerts::COMMUNITY_KINDS)->map(fn ($alert) => [
                'label' => $alert->label, 'url' => WebsiteAlerts::url($alert),
                'delivery' => $alert->delivery, 'time' => AnalyticsController::time($alert->created_at).' EAT',
            ]),
            'recent' => DB::table('visitor_notification_logs as n')->join('visitor_sessions as s', 's.id', '=', 'n.visitor_session_id')
                ->whereIn('n.kind', ['dashboard', 'pageview'])->latest('n.created_at')->orderByDesc('n.id')->limit(5)
                ->get(['n.kind', 'n.created_at', 's.id', 's.country', 's.device', 's.landing', 's.exit'])
                ->map(fn ($row) => [
                    'label' => $row->kind === 'pageview' ? 'Another page viewed' : 'New website session',
                    'context' => AnalyticsController::country($row->country).' · '.$row->device.' · '.($row->kind === 'pageview' ? $row->exit : $row->landing),
                    'time' => AnalyticsController::time($row->created_at).' EAT',
                    'url' => route('admin.analytics.session', $row->id, absolute: false),
                ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function activity(): View
    {
        return view('admin.staff-tools', [
            'mode' => 'activity',
            'rows' => DB::table('admin_activity_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.staff_id')
                ->latest('a.id')->paginate(30, ['a.*', 'u.name']),
        ]);
    }
}
