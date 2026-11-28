<?php

return [
    'sms' => ['url' => env('SMS_GATEWAY_URL'), 'token' => env('SMS_GATEWAY_TOKEN')],
    'whatsapp' => [
        // Generic gateway: any endpoint accepting {recipient, subject, message, data}. Ignored when
        // the WhatsApp Cloud API below is configured.
        'url' => env('WHATSAPP_GATEWAY_URL'),
        'token' => env('WHATSAPP_GATEWAY_TOKEN'),

        // Meta WhatsApp Cloud API. Messages to passengers go out as an approved utility template
        // whose body holds one variable, e.g. "Mufambi: {{1}}" (see GO-LIVE.md).
        'cloud' => [
            'phone_number_id' => env('WHATSAPP_CLOUD_PHONE_NUMBER_ID'),
            'access_token' => env('WHATSAPP_CLOUD_ACCESS_TOKEN'),
            'template' => env('WHATSAPP_CLOUD_TEMPLATE', 'mufambi_update'),
            'language' => env('WHATSAPP_CLOUD_TEMPLATE_LANGUAGE', 'en'),
            'api_version' => env('WHATSAPP_CLOUD_API_VERSION', 'v23.0'),
        ],
    ],
    'push' => ['url' => env('PUSH_GATEWAY_URL'), 'token' => env('PUSH_GATEWAY_TOKEN')],
];
