<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('admin-accommodation-mail', static function (Request $request): Limit {
            return Limit::perMinute(6)->by((string) $request->user()->getAuthIdentifier())
                ->response(static function (Request $request, array $headers): RedirectResponse {
                    $seconds = max(1, (int) ($headers['Retry-After'] ?? 1));

                    return to_route('admin.settings.edit', status: 303, headers: $headers)
                        ->withErrors(['smtp' => "Too many accommodation email submissions. Wait {$seconds} seconds, then try again."]);
                });
        });
    }
}
