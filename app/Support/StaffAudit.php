<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class StaffAudit
{
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user()?->id;
        $response = $next($request);
        $route = $request->route();
        $action = $route?->getName();
        $login = $action === 'admin.login.store';

        if ($login || ($staff && ! $request->isMethodSafe() && $response->getStatusCode() < 400 && ! session()->has('errors'))) {
            $resource = collect($route->originalParameters())->filter(fn ($value) => ctype_digit((string) $value))->first();
            try {
                DB::table('admin_activity_logs')->insert([
                    'staff_id' => $staff ?: $request->user()?->id,
                    'action' => $login ? ($request->user() ? 'admin.login.success' : 'admin.login.failed') : $action,
                    'resource' => $resource, 'created_at' => now(),
                ]);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }
}
