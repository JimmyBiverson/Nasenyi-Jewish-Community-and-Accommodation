<?php

namespace App\Http\Controllers\Admin;

use App\Models\CommunityEvent;
use App\Models\ContentEntry;
use App\Models\Donation;
use App\Models\GalleryImage;
use App\Services\VisitorMetrics;
use App\Services\WebsiteAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController
{
    public function __invoke(Request $request): View
    {
        $today = now(VisitorMetrics::ZONE);
        $start = $today->copy()->subDays(29)->toDateString();
        $end = $today->toDateString();
        $staffAdmin = $request->user()->role === 'admin';
        $posts = ContentEntry::where('type', 'post');
        $events = CommunityEvent::where('is_published', true)->where('starts_at', '>=', now());
        $counts = [
            'Total visitors' => VisitorMetrics::sessions($start, $end)->distinct()->count('visitor_id'),
            'Published posts' => (clone $posts)->published()->count(),
            'Website pages' => ContentEntry::where('type', 'page')->published()->count(),
            'Upcoming events' => (clone $events)->count(),
            'Gallery images' => GalleryImage::count(),
        ];
        $history = VisitorMetrics::sessions($start, $end)->select('day')->selectRaw('count(distinct visitor_id) as total')->groupBy('day')->pluck('total', 'day');
        $labels = $values = $giftSeries = [];
        $gifts = $staffAdmin ? Donation::where('status', 'completed')->where('paid_at', '>=', now()->subDays(30))->get(['currency', 'paid_at', 'amount_minor']) : collect();
        for ($offset = 29; $offset >= 0; $offset--) {
            $day = $today->copy()->subDays($offset);
            $labels[] = $day->format('M j');
            $values[] = (int) ($history[$day->toDateString()] ?? 0);
        }
        foreach ($gifts->groupBy('currency') as $currency => $records) {
            $daily = $records->groupBy(fn (Donation $gift) => $gift->paid_at->copy()->setTimezone(VisitorMetrics::ZONE)->toDateString());
            $giftSeries[$currency] = [];
            for ($offset = 29; $offset >= 0; $offset--) {
                $key = $today->copy()->subDays($offset)->toDateString();
                $giftSeries[$currency][] = ($daily->get($key)?->sum('amount_minor') ?? 0) / 10 ** Donation::CURRENCY_DECIMALS[$currency];
            }
        }
        if ($staffAdmin) {
            $counts['Verified donations'] = $gifts->count();
        }

        $metricLinks = [
            'Total visitors' => $staffAdmin ? route('admin.analytics', ['period' => 30]) : '#visitor-traffic',
            'Published posts' => route('admin.content.index', ['type' => 'post', 'state' => 'published']),
            'Website pages' => route('admin.content.index', ['type' => 'page', 'state' => 'published']),
            'Upcoming events' => route('admin.collections.index', 'events'),
            'Gallery images' => route('admin.collections.index', 'gallery'),
        ];
        if ($staffAdmin) {
            $metricLinks['Verified donations'] = route('admin.donations.index', ['status' => 'completed']);
        }

        return view('admin.dashboard', [
            'counts' => $counts, 'metricLinks' => $metricLinks, 'recent' => $posts->latest('updated_at')->limit(5)->get(),
            'events' => $events->orderBy('starts_at')->limit(4)->get(),
            'media' => GalleryImage::latest('id')->limit(4)->get(),
            'activity' => $staffAdmin ? DB::table('admin_activity_logs')->latest('id')->limit(6)->get() : collect(),
            'websiteAlerts' => $staffAdmin ? WebsiteAlerts::recent(5, WebsiteAlerts::COMMUNITY_KINDS) : collect(),
            'alerts' => $staffAdmin ? DB::table('visitor_notification_logs')->whereIn('kind', ['dashboard', 'pageview'])->latest('id')->limit(5)->get() : collect(),
            'labels' => $labels, 'values' => $values, 'giftSeries' => $giftSeries, 'staffAdmin' => $staffAdmin,
        ]);
    }
}
