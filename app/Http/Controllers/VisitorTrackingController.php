<?php

namespace App\Http\Controllers;

use App\Jobs\SendVisitorNotifications;
use App\Models\CommunityEvent;
use App\Models\ContentEntry;
use App\Services\AccommodationBooking;
use App\Services\VisitorMetrics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class VisitorTrackingController
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->header('Origin') === $request->getSchemeAndHttpHost(), 403);
        $response = response()->noContent()->header('Cache-Control', 'private, no-store');
        if ($request->boolean('withdraw')) {
            return $response->withoutCookie('nasenyi_visitor', '/');
        }

        if (! $request->boolean('consent') || $request->header('DNT') === '1' || $request->header('Sec-GPC') === '1') {
            return $response;
        }

        $data = $request->validate([
            'event' => ['required', 'uuid'],
            'path' => ['required', 'string', 'max:190', 'regex:~^/(?:[a-z0-9-]+/?)*(?<!//)$~D'],
            'referrer' => ['nullable', 'string', 'max:253', 'regex:/^[a-z0-9.-]+$/iD'],
            'source' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/iD'],
            'medium' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/iD'],
            'campaign' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/iD'],
        ]);

        try {
            $settings = VisitorMetrics::settings();
            $agent = substr($request->userAgent() ?? '', 0, 500);
            if (! $settings['enabled'] || in_array($request->user()?->role, ['admin', 'editor'], true)
                || in_array($request->ip(), $settings['excluded_ips'], true)
                || ($settings['filter_bots'] && ($agent === '' || preg_match('/bot|crawl|spider|headless|preview|curl|monitor|wget/i', $agent)))) {
                return $response;
            }
            $path = rtrim($data['path'], '/') ?: '/';
            if (! $this->publicPath($path)) {
                return $response;
            }
            $id = $request->cookie('nasenyi_visitor');
            $id = is_string($id) && Str::isUuid($id) ? $id : (string) Str::uuid();
            $queueNotification = $this->record($request, $id, $path, $data, $agent, $settings);
            if ($queueNotification === null) {
                return $response;
            }

            if ($queueNotification && $settings['frequency'] === 'session') {
                try {
                    SendVisitorNotifications::dispatch();
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $response->cookie('nasenyi_visitor', $id, $settings['retention_days'] * 1440, '/', null, $request->isSecure(), true, false, 'lax');
        } catch (Throwable $exception) {
            report($exception);

            return $response;
        }
    }

    private function publicPath(string $path): bool
    {
        if (in_array($path, ['/', '/updates', '/events', '/gallery', '/search', '/contact-us', '/donation', '/donation-history'], true)) {
            return true;
        }

        if (in_array($path, ['/accommodation', '/accommodation/rooms', '/accommodation/airport-transfers', '/accommodation/kosher-meals',
            '/accommodation/packages', '/accommodation/gallery', '/accommodation/policies', '/accommodation/faqs', '/accommodation/contact'], true)) {
            return true;
        }
        if (preg_match('~^/accommodation/(rooms|packages)/([a-z0-9-]+)$~D', $path, $match)) {
            $accommodation = app(AccommodationBooking::class);
            $query = $match[1] === 'rooms' ? $accommodation->rooms() : $accommodation->catalog('package');

            return $query->where('slug', $match[2])->exists();
        }

        if (str_starts_with($path, '/events/')) {
            return CommunityEvent::where('is_published', true)->where('slug', substr($path, 8))->exists();
        }

        return substr_count($path, '/') === 1 && ContentEntry::published()->where('slug', substr($path, 1))->exists();
    }

    private function record(Request $request, string $id, string $path, array $data, string $agent, array $settings): ?bool
    {
        return DB::transaction(function () use ($request, $id, $path, $data, $agent, $settings): ?bool {
            $now = now();
            $day = $now->copy()->setTimezone(VisitorMetrics::ZONE)->toDateString();
            $newVisitor = DB::table('analytics_visitors')->insertOrIgnore(['id' => $id, 'last_seen' => $now]);
            DB::table('analytics_visitors')->where('id', $id)->lockForUpdate()->first();
            if (DB::table('visitor_page_views')->where('id', $data['event'])->exists()) {
                if ($newVisitor) {
                    DB::table('analytics_visitors')->where('id', $id)->delete();
                }

                return null;
            }

            $previous = DB::table('visitor_sessions')->where('visitor_id', $id)->latest('id')->first();
            $new = ! $previous || $previous->last_seen < $now->copy()->subMinutes(30)->toDateTimeString();

            if ($new) {
                $referrer = strtolower($data['referrer'] ?? '');
                if ($referrer === $request->getHost()) {
                    $referrer = '';
                }
                $location = \App\Services\VisitorLocation::resolve($request);
                $session = DB::table('visitor_sessions')->insertGetId([
                    'visitor_id' => $id, 'started_at' => $now, 'last_seen' => $now, 'day' => $day,
                    'returning' => (bool) $previous, 'country' => $location['country'], 'city' => $location['city'],
                    'browser' => match (true) {
                        str_contains($agent, 'Edg/') => 'Edge',
                        str_contains($agent, 'Firefox') => 'Firefox',
                        str_contains($agent, 'Chrome') || str_contains($agent, 'CriOS') => 'Chrome',
                        str_contains($agent, 'Safari') => 'Safari',
                        default => 'Other',
                    },
                    'platform' => match (true) {
                        str_contains($agent, 'Android') => 'Android',
                        preg_match('/iPhone|iPad/', $agent) === 1 => 'iOS',
                        str_contains($agent, 'Windows') => 'Windows',
                        str_contains($agent, 'Macintosh') => 'macOS',
                        str_contains($agent, 'Linux') => 'Linux',
                        default => 'Other',
                    },
                    'device' => preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent) ? 'Tablet' : (preg_match('/Mobile|iPhone/i', $agent) ? 'Mobile' : 'Desktop'),
                    'source' => $this->source($data['medium'] ?? '', $referrer),
                    'referrer' => $referrer ?: null,
                    'campaign' => json_encode(array_intersect_key($data, array_flip(['source', 'medium', 'campaign']))),
                    'landing' => $path, 'exit' => $path, 'views' => 0,
                ]);
            } else {
                $session = $previous->id;
            }

            $inserted = DB::table('visitor_page_views')->insertOrIgnore(['id' => $data['event'],
                'visitor_session_id' => $session, 'viewed_at' => $now, 'day' => $day, 'path' => $path]);
            if (! $inserted) {
                if ($new) {
                    DB::table('visitor_sessions')->where('id', $session)->delete();
                }

                if ($newVisitor) {
                    DB::table('analytics_visitors')->where('id', $id)->delete();
                }

                return null;
            }

            DB::table('analytics_visitors')->where('id', $id)->update(['last_seen' => $now]);
            DB::table('visitor_sessions')->where('id', $session)->increment('views', 1, ['last_seen' => $now, 'exit' => $path]);

            if (! $new && $settings['dashboard'] && $settings['pageview_alerts'] && $previous->exit !== $path) {
                DB::table('visitor_notification_logs')->upsert([[
                    'visitor_session_id' => $session, 'kind' => 'pageview', 'created_at' => $now, 'read_at' => null,
                ]], ['visitor_session_id', 'kind'], ['created_at', 'read_at']);
            }

            $notify = $new && (! $previous || ! $settings['first_only']);
            if ($notify) {
                foreach (['dashboard', 'email'] as $kind) {
                    if ($settings[$kind]) {
                        DB::table('visitor_notification_logs')->insertOrIgnore([
                            'visitor_session_id' => $session, 'kind' => $kind, 'created_at' => $now,
                            'delivery' => $kind === 'email' ? 'pending' : null,
                        ]);
                    }
                }
            }

            return $notify && $settings['email'] && $settings['recipients'] !== [];
        }, 3);
    }

    private function source(string $medium, string $domain): string
    {
        return match (true) {
            $medium === 'email' => 'Email',
            in_array($medium, ['cpc', 'paid', 'ppc'], true) => 'Paid',
            $medium === 'social' || preg_match('/(?:^|\.)((facebook|instagram|tiktok|linkedin|youtube)\.com|t\.co)$/i', $domain) === 1 => 'Social',
            $medium === 'organic' || preg_match('/(?:^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com)$/i', $domain) === 1 => 'Organic search',
            $domain === '' => 'Direct',
            default => 'Referral',
        };
    }

    private function country(Request $request): ?string
    {
        if (! in_array($request->server('REMOTE_ADDR'), config('visitor-analytics.country_proxies'), true)) {
            return null;
        }

        $country = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/D', $country) && ! in_array($country, ['XX', 'T1'], true) ? $country : null;
    }
}
