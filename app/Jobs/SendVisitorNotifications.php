<?php

namespace App\Jobs;

use App\Services\VisitorMetrics;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendVisitorNotifications implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 1200;

    public function __construct()
    {
        $this->onQueue('visitor-notifications');
    }

    public function backoff(): array
    {
        return [20, 120, 300];
    }

    public function handle(): void
    {
        $settings = VisitorMetrics::settings();
        if (! $settings['email'] || $settings['recipients'] === []) {
            return;
        }

        $local = now(VisitorMetrics::ZONE);
        $time = $local->format('H:i');
        $start = $settings['quiet_start'];
        $end = $settings['quiet_end'];
        if ($start && $end && ($start <= $end ? $time >= $start && $time < $end : $time >= $start || $time < $end)) {
            return;
        }

        $pending = DB::table('visitor_notification_logs as notification')
            ->join('visitor_sessions as session', 'session.id', '=', 'notification.visitor_session_id')
            ->where('notification.kind', 'email')->where('notification.delivery', 'pending');
        $frequency = $settings['frequency'];
        $cutoff = match ($frequency) {
            'hourly' => $local->startOfHour(),
            'daily' => $local->startOfDay(),
            'weekly' => $local->startOfWeek(),
            default => null,
        };
        if ($cutoff) {
            $pending->where('notification.created_at', '<', $cutoff->setTimezone(config('app.timezone')));
        }
        $rows = $pending->orderBy('notification.id')->limit($frequency === 'session' ? 10 : 250)
            ->get(['notification.id', 'session.id as session_id', 'session.country', 'session.device', 'session.landing']);
        if ($rows->isEmpty()) {
            return;
        }

        foreach ($rows->chunk($frequency === 'session' ? 1 : 250) as $batch) {
            $body = $batch->map(fn ($row) => implode(' · ', [
                $row->country ?: 'Unknown country', $row->device, $row->landing,
                route('admin.analytics', ['inspect' => $row->session_id]),
            ]))->implode("\n");
            Mail::mailer(config('visitor-analytics.mailer') ?: config('mail.default'))->raw($body, function (Message $message) use ($settings, $frequency): void {
                $message->to($settings['recipients'])->subject($frequency === 'session' ? 'New Nasenyi website visit' : 'Nasenyi visitor analytics digest');
            });
            DB::table('visitor_notification_logs')->whereIn('id', $batch->pluck('id'))->update(['delivery' => 'sent']);
        }
    }
}
