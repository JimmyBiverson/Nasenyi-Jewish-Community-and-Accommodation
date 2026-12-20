<?php

namespace App\Services;

use App\Jobs\SendWebsiteAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;
use Throwable;

class WebsiteAlerts
{
    public const INBOX = 'info@nasenyijewishcommunity.or.ug';

    public const ACCOMMODATION_KINDS = ['quotation', 'booking'];

    public const COMMUNITY_KINDS = ['contact', 'donation'];

    public static function record(string $kind, int $id, string $event, string $label): void
    {
        $key = "$kind:$id:$event";
        try {
            if (DB::table('website_alerts')->insertOrIgnore([
                'event_key' => $key, 'kind' => $kind, 'record_id' => $id, 'label' => $label,
                'created_at' => now(), 'updated_at' => now(),
            ])) {
                SendWebsiteAlert::dispatch($key)->afterCommit();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function recent(int $limit = 8, array $kinds = []): Collection
    {
        return DB::table('website_alerts')->when($kinds !== [], fn ($query) => $query->whereIn('kind', $kinds))->latest('id')->limit($limit)->get();
    }

    public static function unreadCount(array $kinds): int
    {
        return DB::table('website_alerts')->whereIn('kind', $kinds)->whereNull('read_at')->count();
    }

    public static function url(stdClass $alert, bool $absolute = false): string
    {
        $route = match ($alert->kind) {
            'contact' => 'admin.inbox.show',
            'quotation' => 'admin.accommodation.enquiries.show',
            'booking' => 'admin.accommodation.booking',
            'donation' => 'admin.donations.show',
        };

        return route($route, [$alert->record_id], $absolute);
    }

    public static function retryPending(): void
    {
        if (! Schema::hasTable('website_alerts') || ! app(AccommodationMail::class)->canDeliver()) {
            return;
        }
        DB::table('website_alerts')->where('delivery', 'pending')->where('created_at', '<', now()->subMinutes(2))
            ->orderBy('id')->limit(50)->pluck('event_key')->each(fn (string $key) => SendWebsiteAlert::dispatch($key));
    }

    public static function retry(int $id, array $kinds): void
    {
        $query = DB::table('website_alerts')->where('id', $id)->whereIn('kind', $kinds);
        $record = $query->firstOrFail();
        if ($query->where('delivery', 'failed')->update(['delivery' => 'pending', 'updated_at' => now()])) {
            SendWebsiteAlert::dispatch($record->event_key);
        }
    }
}
