<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sends passenger notifications through Meta's WhatsApp Cloud API. Business-initiated messages
 * must use an approved template, so the whole notification travels as the single body variable
 * of one utility template. Template variables may not contain line breaks, tabs or runs of more
 * than four spaces, so the text is flattened first.
 */
class WhatsAppCloudMessenger
{
    private const MAX_VARIABLE_LENGTH = 900;

    /** @return array<string, mixed> The Graph API response. */
    public function send(string $phone, string $subject, string $body): array
    {
        $configuration = config('notification_channels.whatsapp.cloud');
        $text = Str::limit($this->flatten($subject.': '.$body), self::MAX_VARIABLE_LENGTH);

        return Http::withToken((string) $configuration['access_token'])
            ->acceptJson()
            ->timeout(15)
            ->post("https://graph.facebook.com/{$configuration['api_version']}/{$configuration['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => $this->internationalNumber($phone),
                'type' => 'template',
                'template' => [
                    'name' => $configuration['template'],
                    'language' => ['code' => $configuration['language']],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => [['type' => 'text', 'text' => $text]],
                    ]],
                ],
            ])
            ->throw()
            ->json();
    }

    /**
     * Converts the numbers passengers type (0771 234 567, +263 77 123 4567, 263771234567) into the
     * digits-only international form the API expects. Local numbers are assumed to be Zimbabwean.
     */
    public function internationalNumber(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '263'.substr($digits, 1);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            throw new InvalidArgumentException("'{$phone}' is not a valid WhatsApp number.");
        }

        return $digits;
    }

    private function flatten(string $text): string
    {
        return trim(preg_replace(['/\s*[\r\n\t]+\s*/', '/ {2,}/'], [' | ', ' '], $text));
    }
}
