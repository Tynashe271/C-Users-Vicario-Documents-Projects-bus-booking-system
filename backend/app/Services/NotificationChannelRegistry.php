<?php

namespace App\Services;

/**
 * Knows which delivery channels can actually reach someone right now, so notifications are only
 * queued for channels with a configured provider instead of failing after every retry.
 */
class NotificationChannelRegistry
{
    /** Channels that need no external provider beyond the app's own mail and database. */
    private const BUILT_IN = ['email', 'in_app'];

    public function isConfigured(string $channel): bool
    {
        if (in_array($channel, self::BUILT_IN, true)) {
            return true;
        }
        if ($channel === 'whatsapp' && $this->whatsAppCloudIsConfigured()) {
            return true;
        }

        return filled(config("notification_channels.$channel.url"));
    }

    public function whatsAppCloudIsConfigured(): bool
    {
        return filled(config('notification_channels.whatsapp.cloud.phone_number_id'))
            && filled(config('notification_channels.whatsapp.cloud.access_token'));
    }

    /**
     * The channel used to reach a phone number: WhatsApp first (most Zimbabwean passengers use
     * it), then SMS, or null when neither is configured.
     */
    public function phoneChannel(): ?string
    {
        foreach (['whatsapp', 'sms'] as $channel) {
            if ($this->isConfigured($channel)) {
                return $channel;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $channels
     * @return list<string>
     */
    public function onlyConfigured(array $channels): array
    {
        return array_values(array_filter($channels, fn (string $channel): bool => $this->isConfigured($channel)));
    }
}
