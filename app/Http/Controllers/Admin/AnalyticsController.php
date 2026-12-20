<?php

namespace App\Http\Controllers\Admin;

use App\Models\SiteSetting;
use App\Services\VisitorMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController
{
    public function index(Request $request): View
    {
        [$start, $end, $period] = $this->dates($request);
        $startDay = $start->toDateString();
        $endDay = $end->toDateString();
        $sessions = fn () => VisitorMetrics::sessions($startDay, $endDay);
        $views = fn () => VisitorMetrics::views($startDay, $endDay);
        $returningColumn = DB::connection()->getQueryGrammar()->wrap('returning');
        $daily = $sessions()->select('day')->selectRaw("count(*) as total, count(distinct visitor_id) as visitors, sum(case when {$returningColumn} = 1 then 1 else 0 end) as returning_count")
            ->groupBy('day')->orderBy('day')->get()->keyBy('day');
        $dailyViews = $views()->select('day')->selectRaw('count(*) as total')->groupBy('day')->pluck('total', 'day');
        $series = ['labels' => [], 'visits' => [], 'visitors' => [], 'views' => [], 'new' => [], 'returning' => []];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $key = $date->toDateString();
            $item = $daily[$key] ?? null;
            $series['labels'][] = $date->format('M j');
            $series['visits'][] = (int) ($item->total ?? 0);
            $series['visitors'][] = (int) ($item->visitors ?? 0);
            $series['views'][] = (int) ($dailyViews[$key] ?? 0);
            $series['returning'][] = (int) ($item->returning_count ?? 0);
            $series['new'][] = (int) ($item->total ?? 0) - (int) ($item->returning_count ?? 0);
        }

        $search = strtoupper(trim($request->string('visitor')->limit(60, '')->toString()));
        $length = (int) $start->diffInDays($end) + 1;

        return view('admin.analytics', [
            'start' => $startDay, 'end' => $endDay, 'period' => $period, 'series' => $series,
            'totals' => VisitorMetrics::totals($startDay, $endDay),
            'previous' => VisitorMetrics::totals($start->subDays($length)->toDateString(), $start->subDay()->toDateString()),
            'reports' => [
                'Visitor locations' => VisitorMetrics::bucket($sessions(), 'country', true),
                'Traffic sources' => VisitorMetrics::bucket($sessions(), 'source'),
                'Browsers' => VisitorMetrics::bucket($sessions(), 'browser'),
                'Devices' => VisitorMetrics::bucket($sessions(), 'device'),
                'Most visited pages' => VisitorMetrics::bucket($views(), 'path'),
                'Landing pages' => VisitorMetrics::bucket($sessions(), 'landing'),
                'Exit pages' => VisitorMetrics::bucket($sessions()->where('last_seen', '<', now()->subMinutes(30)), 'exit'),
            ],
            'sessions' => $sessions()->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('country', $search)->orWhere('city','like',$search.'%')->orWhere('visitor_id', 'like', strtolower(ltrim($search, '#')).'%');
            }))->latest('last_seen')->paginate(15)->withQueryString(),
            'trafficTotals' => DB::table('visitor_traffic_totals')->whereBetween('hour', [$startDay.' 00:00:00', $endDay.' 23:59:59'])->where('requests', '>=', 5)->latest('hour')->limit(100)->get(),
            'settings' => VisitorMetrics::settings(),
        ]);
    }

    public function session(int $session): JsonResponse
    {
        $item = DB::table('visitor_sessions')->where('id', $session)->first();
        abort_unless($item, 404);

        return response()->json([
            'label' => self::label($item->visitor_id), 'country' => self::country($item->country), 'city' => $item->city ?: 'Unknown',
            'device' => $item->device, 'browser' => $item->browser, 'platform' => $item->platform, 'source' => $item->source,
            'type' => $item->returning ? 'Returning visitor' : 'New visitor',
            'landing' => $item->landing, 'views' => $item->views,
            'activity' => DB::table('visitor_page_views')->where('visitor_session_id', $session)->latest('viewed_at')->limit(100)
                ->get(['path', 'viewed_at'])->map(fn ($view) => ['path' => $view->path, 'time' => self::time($view->viewed_at)]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): StreamedResponse
    {
        [$start, $end] = $this->dates($request);

        return response()->streamDownload(function () use ($start, $end): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Visitor reference', 'Date (EAT)', 'Country', 'City (approximate)', 'Device', 'Browser', 'Traffic source', 'Views', 'Landing path', 'Returning'], escape: '');
            foreach (VisitorMetrics::sessions($start->toDateString(), $end->toDateString())->orderBy('id')->lazyById(500) as $row) {
                fputcsv($file, [self::label($row->visitor_id), self::time($row->started_at), self::country($row->country), $row->city ?: 'Unknown',
                    $row->device, $row->browser, $row->source, $row->views, $row->landing, $row->returning ? 'Yes' : 'No'], escape: '');
            }
            fclose($file);
        }, 'nasenyi-visitors-'.$start->toDateString().'.csv', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv']);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'retention_days' => ['required', 'integer', 'between:7,365'],
            'recipients' => ['nullable', 'string', 'max:1200'],
            'excluded_ips' => ['nullable', 'string', 'max:1200'],
            'frequency' => ['required', 'in:session,hourly,daily,weekly'],
            'quiet_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_end'],
            'quiet_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_start'],
        ]);

        foreach (['enabled', 'dashboard', 'email', 'first_only', 'filter_bots', 'pageview_alerts'] as $option) {
            $data[$option] = $request->boolean($option);
        }
        foreach (['recipients' => FILTER_VALIDATE_EMAIL, 'excluded_ips' => FILTER_VALIDATE_IP] as $key => $filter) {
            $values = array_values(array_unique(preg_split('/[\s,]+/', trim($data[$key] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
            if (count($values) > 20 || count(array_filter($values, fn ($value) => filter_var($value, $filter))) !== count($values)) {
                throw ValidationException::withMessages([$key => 'Enter up to 20 valid values separated by commas.']);
            }

            $data[$key] = $values;
        }
        if ($data['email'] && $data['recipients'] === []) {
            throw ValidationException::withMessages(['recipients' => 'Enter at least one recipient to enable email.']);
        }

        SiteSetting::updateOrCreate(['key' => 'visitor_analytics'], ['value' => json_encode($data)]);

        return back()->with('status', 'Analytics settings saved.');
    }

    public static function label(string $id): string
    {
        return 'Visitor #'.strtoupper(substr($id, 0, 8));
    }

    public static function country(?string $country): string
    {
        if (!$country || $country === 'ZZ') return 'Unknown';        static $names;        $names ??= json_decode('{"AD":"Andorra","AE":"United Arab Emirates","AF":"Afghanistan","AG":"Antigua & Barbuda","AI":"Anguilla","AL":"Albania","AM":"Armenia","AO":"Angola","AQ":"Antarctica","AR":"Argentina","AS":"American Samoa","AT":"Austria","AU":"Australia","AW":"Aruba","AX":"Åland Islands","AZ":"Azerbaijan","BA":"Bosnia & Herzegovina","BB":"Barbados","BD":"Bangladesh","BE":"Belgium","BF":"Burkina Faso","BG":"Bulgaria","BH":"Bahrain","BI":"Burundi","BJ":"Benin","BL":"St. Barthélemy","BM":"Bermuda","BN":"Brunei","BO":"Bolivia","BQ":"Caribbean Netherlands","BR":"Brazil","BS":"Bahamas","BT":"Bhutan","BV":"Bouvet Island","BW":"Botswana","BY":"Belarus","BZ":"Belize","CA":"Canada","CC":"Cocos (Keeling) Islands","CD":"Congo - Kinshasa","CF":"Central African Republic","CG":"Congo - Brazzaville","CH":"Switzerland","CI":"Côte d’Ivoire","CK":"Cook Islands","CL":"Chile","CM":"Cameroon","CN":"China","CO":"Colombia","CR":"Costa Rica","CU":"Cuba","CV":"Cape Verde","CW":"Curaçao","CX":"Christmas Island","CY":"Cyprus","CZ":"Czechia","DE":"Germany","DJ":"Djibouti","DK":"Denmark","DM":"Dominica","DO":"Dominican Republic","DZ":"Algeria","EC":"Ecuador","EE":"Estonia","EG":"Egypt","EH":"Western Sahara","ER":"Eritrea","ES":"Spain","ET":"Ethiopia","FI":"Finland","FJ":"Fiji","FK":"Falkland Islands (Islas Malvinas)","FM":"Micronesia","FO":"Faroe Islands","FR":"France","GA":"Gabon","GB":"United Kingdom","GD":"Grenada","GE":"Georgia","GF":"French Guiana","GG":"Guernsey","GH":"Ghana","GI":"Gibraltar","GL":"Greenland","GM":"Gambia","GN":"Guinea","GP":"Guadeloupe","GQ":"Equatorial Guinea","GR":"Greece","GS":"South Georgia & South Sandwich Islands","GT":"Guatemala","GU":"Guam","GW":"Guinea-Bissau","GY":"Guyana","HK":"Hong Kong","HM":"Heard & McDonald Islands","HN":"Honduras","HR":"Croatia","HT":"Haiti","HU":"Hungary","ID":"Indonesia","IE":"Ireland","IL":"Israel","IM":"Isle of Man","IN":"India","IO":"British Indian Ocean Territory","IQ":"Iraq","IR":"Iran","IS":"Iceland","IT":"Italy","JE":"Jersey","JM":"Jamaica","JO":"Jordan","JP":"Japan","KE":"Kenya","KG":"Kyrgyzstan","KH":"Cambodia","KI":"Kiribati","KM":"Comoros","KN":"St. Kitts & Nevis","KP":"North Korea","KR":"South Korea","KW":"Kuwait","KY":"Cayman Islands","KZ":"Kazakhstan","LA":"Laos","LB":"Lebanon","LC":"St. Lucia","LI":"Liechtenstein","LK":"Sri Lanka","LR":"Liberia","LS":"Lesotho","LT":"Lithuania","LU":"Luxembourg","LV":"Latvia","LY":"Libya","MA":"Morocco","MC":"Monaco","MD":"Moldova","ME":"Montenegro","MF":"St. Martin","MG":"Madagascar","MH":"Marshall Islands","MK":"North Macedonia","ML":"Mali","MM":"Myanmar (Burma)","MN":"Mongolia","MO":"Macao","MP":"Northern Mariana Islands","MQ":"Martinique","MR":"Mauritania","MS":"Montserrat","MT":"Malta","MU":"Mauritius","MV":"Maldives","MW":"Malawi","MX":"Mexico","MY":"Malaysia","MZ":"Mozambique","NA":"Namibia","NC":"New Caledonia","NE":"Niger","NF":"Norfolk Island","NG":"Nigeria","NI":"Nicaragua","NL":"Netherlands","NO":"Norway","NP":"Nepal","NR":"Nauru","NU":"Niue","NZ":"New Zealand","OM":"Oman","PA":"Panama","PE":"Peru","PF":"French Polynesia","PG":"Papua New Guinea","PH":"Philippines","PK":"Pakistan","PL":"Poland","PM":"St. Pierre & Miquelon","PN":"Pitcairn Islands","PR":"Puerto Rico","PS":"Palestine","PT":"Portugal","PW":"Palau","PY":"Paraguay","QA":"Qatar","RE":"Réunion","RO":"Romania","RS":"Serbia","RU":"Russia","RW":"Rwanda","SA":"Saudi Arabia","SB":"Solomon Islands","SC":"Seychelles","SD":"Sudan","SE":"Sweden","SG":"Singapore","SH":"St. Helena","SI":"Slovenia","SJ":"Svalbard & Jan Mayen","SK":"Slovakia","SL":"Sierra Leone","SM":"San Marino","SN":"Senegal","SO":"Somalia","SR":"Suriname","SS":"South Sudan","ST":"São Tomé & Príncipe","SV":"El Salvador","SX":"Sint Maarten","SY":"Syria","SZ":"Eswatini","TC":"Turks & Caicos Islands","TD":"Chad","TF":"French Southern Territories","TG":"Togo","TH":"Thailand","TJ":"Tajikistan","TK":"Tokelau","TL":"Timor-Leste","TM":"Turkmenistan","TN":"Tunisia","TO":"Tonga","TR":"Türkiye","TT":"Trinidad & Tobago","TV":"Tuvalu","TW":"Taiwan","TZ":"Tanzania","UA":"Ukraine","UG":"Uganda","UM":"U.S. Outlying Islands","US":"United States","UY":"Uruguay","UZ":"Uzbekistan","VA":"Vatican City","VC":"St. Vincent & Grenadines","VE":"Venezuela","VG":"British Virgin Islands","VI":"U.S. Virgin Islands","VN":"Vietnam","VU":"Vanuatu","WF":"Wallis & Futuna","WS":"Samoa","XK":"Kosovo","YE":"Yemen","YT":"Mayotte","ZA":"South Africa","ZM":"Zambia","ZW":"Zimbabwe"}', true);        return $names[strtoupper($country)] ?? $country;
    }

    public static function time(string $time): string
    {
        return CarbonImmutable::parse($time, config('app.timezone'))->setTimezone(VisitorMetrics::ZONE)->format('M j, H:i');
    }

    private function dates(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:today,yesterday,7,30,month,last-month,year,custom'],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $today = CarbonImmutable::today(VisitorMetrics::ZONE);
        $period = $validated['period'] ?? '30';
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            '7' => [$today->subDays(6), $today],
            'month' => [$today->startOfMonth(), $today],
            'last-month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today],
            'custom' => [CarbonImmutable::parse($validated['from'], VisitorMetrics::ZONE), CarbonImmutable::parse($validated['to'], VisitorMetrics::ZONE)],
            default => [$today->subDays(29), $today],
        };
        if ($from->diffInDays($to) > 366 || $to->greaterThan($today)) {
            throw ValidationException::withMessages(['to' => 'Use a date range of up to one year ending today or earlier.']);
        }

        return [$from, $to, $period];
    }
}
