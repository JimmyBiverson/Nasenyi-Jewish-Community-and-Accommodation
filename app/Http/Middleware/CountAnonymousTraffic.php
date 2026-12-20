<?php

namespace App\Http\Middleware;

use App\Services\VisitorLocation;
use App\Services\VisitorMetrics;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class CountAnonymousTraffic
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        // Count eligible public HTML page requests, including visitors who decline
        // optional session analytics. Do not create an identifier or retain the IP,
        // user agent, page path, referrer, exact visit time or consent choice.
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || $request->header('DNT') === '1' || $request->header('Sec-GPC') === '1'
            || ! $request->routeIs('site.home','site.page','site.updates','site.contact','site.gallery','site.events','site.event',
                'site.search','donations.show',
                'accommodation.home','accommodation.rooms','accommodation.room','accommodation.page','accommodation.package','accommodation.journey','accommodation.contact','accommodation.enquiry.show','accommodation.privacy','accommodation.booking')) {
            return;
        }
        try {
            $settings = VisitorMetrics::settings();
            $agent = $request->userAgent() ?? '';
            if (! $settings['enabled'] || $request->user()
                || in_array($request->ip(), $settings['excluded_ips'], true)
                || $agent === '' || preg_match('/bot|crawl|spider|headless|preview|curl|monitor|wget/i', $agent)) {
                return;
            }
            $location = VisitorLocation::resolve($request);
            $hour = now(VisitorMetrics::ZONE)->startOfHour();
            $key = ['hour' => $hour->format('Y-m-d H:i:s'), 'country' => $location['country'] ?? 'ZZ', 'city' => $location['city'] ?? 'Unknown'];
            DB::table('visitor_traffic_totals')->insertOrIgnore($key + ['requests'=>0]);
            DB::table('visitor_traffic_totals')->where($key)->increment('requests');
            if (Cache::add('visitor-traffic-prune:'.$hour->toDateString(), true, now()->addDay())) {
                DB::table('visitor_traffic_totals')->where('hour', '<', $hour->copy()->subDays(30)->format('Y-m-d H:i:s'))->delete();
            }
        } catch (Throwable $e) {
            // Traffic summaries must never prevent a public page from loading.
        }
    }
}
