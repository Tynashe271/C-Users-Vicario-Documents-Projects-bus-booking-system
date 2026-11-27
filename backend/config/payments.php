<?php

$remote = static fn (string $prefix): array => ['initiate_url' => env("{$prefix}_INITIATE_URL"), 'refund_url' => env("{$prefix}_REFUND_URL"), 'api_key' => env("{$prefix}_API_KEY"), 'webhook_secret' => env("{$prefix}_WEBHOOK_SECRET")];

/*
 * The demo provider marks payments as paid instantly without charging anyone. It only exists when
 * PAYMENTS_DEMO_ENABLED=true, so a production deployment can never hand out free tickets or wallet credit.
 */
$demoProvider = (bool) env('PAYMENTS_DEMO_ENABLED', false) ? ['demo' => ['demo' => true]] : [];

return [
    /*
     * WhatsApp ordering: the passenger is sent to the operator's WhatsApp line with a prefilled
     * order message, pays the operator directly, and the operator confirms the payment in Mufambi.
     * Operators set their own number in support_information.whatsapp_number; this is the fallback.
     */
    'whatsapp' => [
        'default_number' => env('WHATSAPP_ORDER_NUMBER'),
        'hold_minutes' => (int) env('WHATSAPP_ORDER_HOLD_MINUTES', 60),
    ],

    /*
     * What passengers can choose, in display order. `confirmation` says how a payment completes:
     * instant (demo), gateway (provider calls our webhook; offered only once its INITIATE_URL is
     * configured), operator (staff confirm it under Finance), wallet (account balance).
     * PaymentMethodCatalog filters this down to what actually works right now.
     */
    'methods' => [
        'demo' => ['label' => 'Test payment', 'description' => 'Instant test payment. No money is taken.', 'confirmation' => 'instant'],
        'whatsapp' => ['label' => 'Order on WhatsApp', 'description' => 'Chat with the operator and pay by EcoCash, OneMoney, InnBucks or bank.', 'confirmation' => 'operator'],
        'ecocash' => ['label' => 'EcoCash', 'description' => 'Approve the payment on your phone.', 'confirmation' => 'gateway'],
        'onemoney' => ['label' => 'OneMoney', 'description' => 'Approve the payment on your phone.', 'confirmation' => 'gateway'],
        'innbucks' => ['label' => 'InnBucks', 'description' => 'Pay with your InnBucks wallet.', 'confirmation' => 'gateway'],
        'paynow' => ['label' => 'Paynow', 'description' => 'Secure online checkout.', 'confirmation' => 'gateway'],
        'visa' => ['label' => 'Visa', 'description' => 'Visa debit or credit card.', 'confirmation' => 'gateway'],
        'mastercard' => ['label' => 'Mastercard', 'description' => 'Mastercard debit or credit card.', 'confirmation' => 'gateway'],
        'bank_transfer' => ['label' => 'Bank transfer', 'description' => "Transfer to the operator's account using your booking reference.", 'confirmation' => 'operator'],
        'cash_branch' => ['label' => "Cash at the operator's office", 'description' => 'Pay at the ticket office before the deadline.', 'confirmation' => 'operator'],
        'cash_agent' => ['label' => 'Pay a Mufambi agent', 'description' => 'Pay cash to an authorised booking agent.', 'confirmation' => 'operator'],
        'passenger_wallet' => ['label' => 'Passenger wallet', 'description' => 'Use your available wallet balance.', 'confirmation' => 'wallet'],
    ],

    /** Providers whose money is collected outside Mufambi and must be confirmed by operator staff. */
    'staff_confirmed_providers' => ['whatsapp', 'bank_transfer', 'pos', 'cash_branch', 'cash_agent'],

    'providers' => $demoProvider + [
        'whatsapp' => ['whatsapp' => true],
        'ecocash' => $remote('ECOCASH'), 'onemoney' => $remote('ONEMONEY'), 'innbucks' => $remote('INNBUCKS'), 'paynow' => $remote('PAYNOW'),
        'visa' => $remote('CARD'), 'mastercard' => $remote('CARD'), 'bank_transfer' => ['instructions' => env('BANK_TRANSFER_INSTRUCTIONS')],
        'pos' => ['instructions' => 'Pay at the selected point of sale.'], 'cash_branch' => ['instructions' => 'Pay at an operator branch.'],
        'cash_agent' => ['instructions' => 'Pay an authorised booking agent.'], 'company_wallet' => [], 'passenger_wallet' => [],
        'corporate_account' => [], 'voucher' => [], 'gift_card' => [],
    ]];
