<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class VisitorMetrics
{
    public const ZONE = 'Africa/Kampala';

    public static function settings(): array
    {
        return (json_decode((string) SiteSetting::where('key', 'visitor_analytics')->value('value'), true) ?: []) + [
            'enabled' => true, 'dashboard' => true, 'email' => false, 'first_only' => false, 'pageview_alerts' => false,
            'filter_bots' => true, 'retention_days' => 90, 'excluded_ips' => [],
            'recipients' => [], 'frequency' => 'session', 'quiet_start' => null, 'quiet_end' => null,
        ];
    }

    public static function sessions(string $start, string $end): Builder
    {
        return DB::table('visitor_sessions')->whereBetween('day', [$start, $end]);
    }

    public static function views(string $start, string $end): Builder
    {
        return DB::table('visitor_page_views')->whereBetween('day', [$start, $end]);
    }

    public static function totals(string $start, string $end): array
    {
        $query = self::sessions($start, $end);
        $duration = 0;
        $visits = 0;
        foreach ((clone $query)->select('started_at', 'last_seen')->cursor() as $session) {
            $duration += max(0, strtotime($session->last_seen) - strtotime($session->started_at));
            $visits++;
        }

        return [
            'Visitors' => (clone $query)->distinct()->count('visitor_id'),
            'New visitors' => (clone $query)->where('returning', false)->distinct()->count('visitor_id'),
            'Returning visitors' => (clone $query)->where('returning', true)->distinct()->count('visitor_id'),
            'Visits' => $visits,
            'Page views' => self::views($start, $end)->count(),
            'Active visitors' => DB::table('visitor_sessions')->where('last_seen', '>=', now()->subMinutes(5))->distinct()->count('visitor_id'),
            'Average session' => $visits ? intdiv($duration, $visits) : 0,
            'Visits today' => (clone $query)->where('day', now(self::ZONE)->toDateString())->count(),
        ];
    }

    public static function bucket(Builder $query, string $column, bool $uniqueVisitors = false): array
    {
        return $query->select($column)->selectRaw($uniqueVisitors ? 'count(distinct visitor_id) as total' : 'count(*) as total')
            ->groupBy($column)->orderByDesc('total')->limit(12)->pluck('total', $column)->all();
    }
}
