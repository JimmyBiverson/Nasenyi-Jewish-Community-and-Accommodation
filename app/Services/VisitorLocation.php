<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

final class VisitorLocation
{
    public static function resolve(Request $request): array
    {
        $country = null;
        $city = null;
        $trusted = in_array($request->server('REMOTE_ADDR'), config('visitor-analytics.country_proxies', []), true);
        $ip = $trusted && $request->header('CF-Connecting-IP') ? $request->header('CF-Connecting-IP') : $request->ip();

        // Apache-provided GeoIP variables and verified proxy headers only.
        $country = self::countryCode($request->server('GEOIP_COUNTRY_CODE'));
        $city = self::cityName($request->server('GEOIP_CITY'));
        if ($trusted) {
            $country ??= self::countryCode($request->header('CF-IPCountry'));
        }

        if (! is_string($ip) || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            || $ip === $request->server('SERVER_ADDR')) {
            return ['country' => $country, 'city' => $country ? $city : null];
        }

        $record = self::lookup($ip);
        $found = self::countryCode($record['country']['iso_code'] ?? null);
        if ($found) {
            $country = $found;
            $city = self::cityName($record['city']['names']['en'] ?? null);
        }

        return ['country' => $country, 'city' => $country ? $city : null];
    }

    public static function lookup(string $ip): array
    {
        $dir = dirname(base_path()).'/nasenyi-geolocation';
        $db = $dir.'/dbip-city.mmdb';
        if (! is_readable($db)) {
            return [];
        }
        try {
            if (! class_exists(\MaxMind\Db\Reader::class)) {
                spl_autoload_register(static function (string $class) use ($dir): void {
                    if (str_starts_with($class, 'MaxMind\\Db\\')) {
                        $file = $dir.'/reader/src/MaxMind/Db/'.str_replace('\\', '/', substr($class, strlen('MaxMind\\Db\\'))).'.php';
                        if (is_file($file)) require_once $file;
                    }
                });
            }
            if (! class_exists(\MaxMind\Db\Reader::class)) {
                return [];
            }
            $reader = new \MaxMind\Db\Reader($db);
            try {
                return $reader->get($ip) ?? [];
            } finally {
                $reader->close();
            }
        } catch (Throwable $e) {
            return [];
        }
    }

    private static function countryCode(mixed $value): ?string
    {
        $value = strtoupper(is_string($value) ? trim($value) : '');
        return preg_match('/^[A-Z]{2}$/D', $value) && ! in_array($value, ['XX','ZZ','T1'], true) ? $value : null;
    }

    private static function cityName(mixed $city): ?string
    {
        $city = is_string($city) ? trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $city) ?? '') : '';
        return $city !== '' ? Str::limit($city, 95, '') : null;
    }
}
