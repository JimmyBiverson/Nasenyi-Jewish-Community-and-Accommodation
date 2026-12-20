<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class SiteSeo
{
    public static function canIndex(): bool
    {
        $host = strtolower(request()->getHost());

        return app()->isProduction()
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && str_contains($host, '.')
            && ! Str::endsWith($host, ['.test', '.localhost', '.local', '.internal', '.invalid']);
    }

    public static function listingUrl(string $route, mixed $items): string
    {
        if ($items instanceof LengthAwarePaginator && $items->currentPage() > 1 && $items->currentPage() <= $items->lastPage()) {
            return route($route, ['page' => $items->currentPage()]);
        }

        return route($route);
    }

    public static function breadcrumbs(array $items): array
    {
        $positions = [];
        foreach ($items as [$name, $url]) {
            $positions[] = ['@type' => 'ListItem', 'position' => count($positions) + 1, 'name' => $name, 'item' => $url];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $positions];
    }
}
