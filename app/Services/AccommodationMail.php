<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

class AccommodationMail
{
    private const KEY = 'integration.accommodation.smtp';

    public const COMMUNITY_SENDER = 'Nasenyi Jewish Community';

    public const ACCOMMODATION_SENDER = 'Nasenyi Accommodation';

    public function adminStatus(): array
    {
        $settings = $this->settings();
        $hasPassword = filled($settings['smtp_password'] ?? null);
        unset($settings['smtp_password']);

        return $settings + ['has_password' => $hasPassword];
    }

    public function save(array $settings): void
    {
        $settings['smtp_password'] = ($settings['smtp_password'] ?? null) ?: ($this->settings()['smtp_password'] ?? null);
        SiteSetting::query()->updateOrCreate(['key' => self::KEY], [
            'value' => Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR)),
        ]);
    }

    public function mailer(string $senderName = self::ACCOMMODATION_SENDER): Mailer
    {
        $settings = $this->settings();
        if ($settings === [] || (app()->environment('production') && config('mail.default') === 'sendmail')) {
            return Mail::mailer();
        }

        $mailer = Mail::build([
            'transport' => 'smtp',
            'scheme' => $settings['smtp_encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'require_tls' => true,
            'host' => $settings['smtp_host'],
            'port' => (int) $settings['smtp_port'],
            'username' => $settings['smtp_username'],
            'password' => $settings['smtp_password'],
            'timeout' => 12,
        ]);
        $mailer->alwaysFrom($settings['smtp_from'], $senderName);

        return $mailer;
    }

    public function canDeliver(): bool
    {
        return app()->environment('testing') || $this->settings() !== []
            || ! in_array(config('mail.default'), ['array', 'log'], true);
    }

    private function settings(): array
    {
        $stored = SiteSetting::query()->where('key', self::KEY)->value('value');

        return $stored ? json_decode(Crypt::decryptString($stored), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
