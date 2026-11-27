<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentGatewayManager implements PaymentGateway
{
    public function initiate(string $provider, Booking $booking, float $amount, string $idempotencyKey, array $context = []): array
    {
        $configuration = config("payments.providers.$provider");
        if (! is_array($configuration)) {
            throw new RuntimeException('Unsupported payment provider.');
        }
        if ($configuration['demo'] ?? false) {
            return ['provider_reference' => 'DEMO-'.Str::upper(Str::random(12)), 'status' => 'paid', 'instructions' => 'Demo payment completed successfully.'];
        }
        if ($configuration['whatsapp'] ?? false) {
            return $this->whatsappOrder($booking, $amount);
        }
        if ($provider === 'bank_transfer') {
            return $this->bankTransferOrder($booking, $amount, $configuration);
        }
        if (blank($configuration['initiate_url'] ?? null)) {
            return ['provider_reference' => 'OFFLINE-'.Str::upper(Str::random(12)), 'status' => 'pending', 'instructions' => $configuration['instructions'] ?? 'Complete payment with the selected provider.'];
        }

        return $this->request($configuration['initiate_url'], $configuration, ['booking_reference' => $booking->reference, 'amount' => $amount, 'currency' => $booking->currency, 'customer' => ['name' => $booking->contact_name, 'email' => $booking->contact_email, 'phone' => $booking->contact_phone], 'callback_url' => route('payments.webhook', ['provider' => $provider]), 'context' => $context], $idempotencyKey);
    }

    public function initiateWalletTopUp(string $provider, User $user, float $amount, string $idempotencyKey, array $context = []): array
    {
        $configuration = config("payments.providers.$provider");
        if (! is_array($configuration)) {
            throw new RuntimeException('Unsupported payment provider.');
        }
        if ($configuration['demo'] ?? false) {
            return ['provider_reference' => 'DEMO-'.Str::upper(Str::random(12)), 'status' => 'paid', 'instructions' => 'Demo payment completed successfully.'];
        }
        if (blank($configuration['initiate_url'] ?? null)) {
            return ['provider_reference' => 'OFFLINE-'.Str::upper(Str::random(12)), 'status' => 'pending', 'instructions' => $configuration['instructions'] ?? 'Complete payment with the selected provider.'];
        }

        return $this->request($configuration['initiate_url'], $configuration, ['reference' => $idempotencyKey, 'amount' => $amount, 'currency' => $user->currency ?? 'USD', 'customer' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], 'callback_url' => route('wallet.topups.webhook', ['provider' => $provider]), 'context' => $context], $idempotencyKey);
    }

    public function refund(string $provider, string $providerReference, float $amount, string $idempotencyKey): array
    {
        $configuration = config("payments.providers.$provider");
        if (! is_array($configuration) || blank($configuration['refund_url'] ?? null)) {
            return ['provider_reference' => $providerReference, 'status' => 'pending'];
        }

        $result = $this->request($configuration['refund_url'], $configuration, ['provider_reference' => $providerReference, 'amount' => $amount], $idempotencyKey);

        return ['provider_reference' => $result['provider_reference'], 'status' => $result['status']];
    }

    /**
     * Builds a wa.me link to the operator's WhatsApp line with the order prefilled. Money is paid to
     * the operator directly, so the payment stays pending until operator staff confirm it.
     *
     * @return array{provider_reference:string, status:string, instructions:string, redirect_url:string}
     */
    private function whatsappOrder(Booking $booking, float $amount): array
    {
        $booking->loadMissing(['company', 'trip.route']);
        $number = preg_replace('/\D+/', '', (string) (data_get($booking->company?->support_information, 'whatsapp_number') ?: config('payments.whatsapp.default_number')));
        if ($number === '') {
            throw ValidationException::withMessages(['provider' => 'This operator does not take WhatsApp orders yet. Please choose another payment method.']);
        }

        $trip = $booking->trip;
        $message = implode("\n", array_filter([
            'Hello, I would like to pay for my Mufambi booking.',
            "Booking reference: {$booking->reference}",
            $trip?->route ? "Route: {$trip->route->name}" : null,
            $trip?->departs_at ? 'Departure: '.$trip->departs_at->timezone('Africa/Harare')->format('D j M Y, H:i') : null,
            'Passenger: '.$booking->contact_name,
            'Amount due: '.$booking->currency.' '.number_format($amount, 2),
        ]));

        return [
            'provider_reference' => 'WA-'.$booking->reference.'-'.Str::upper(Str::random(6)),
            'status' => 'pending',
            'instructions' => "Send the prefilled WhatsApp message to {$booking->company?->name} and pay using the method they confirm. Your ticket is issued as soon as they record your payment.",
            'redirect_url' => 'https://wa.me/'.$number.'?text='.rawurlencode($message),
        ];
    }

    /**
     * Tells the passenger exactly where to send the money: the operator's own account (from its
     * encrypted company bank details), falling back to platform-wide instructions.
     *
     * @param  array<string, mixed>  $configuration
     * @return array{provider_reference:string, status:string, instructions:string}
     */
    private function bankTransferOrder(Booking $booking, float $amount, array $configuration): array
    {
        $booking->loadMissing('company');
        $bank = $booking->company?->bank_details;
        $due = $booking->currency.' '.number_format($amount, 2);

        if (is_array($bank) && filled($bank['account_number'] ?? null) && filled($bank['bank_name'] ?? null)) {
            $instructions = "Transfer {$due} to {$bank['account_name']}, {$bank['bank_name']}, account {$bank['account_number']}"
                .(filled($bank['branch'] ?? null) ? ", branch {$bank['branch']}" : '')
                .". Use reference {$booking->reference} so {$booking->company->name} can match your payment. Your ticket is issued once they confirm it.";
        } elseif (filled($configuration['instructions'] ?? null)) {
            $instructions = "Pay {$due} using reference {$booking->reference}. ".$configuration['instructions'];
        } else {
            throw ValidationException::withMessages(['provider' => 'This operator has not set up bank transfers yet. Please choose another payment method.']);
        }

        return ['provider_reference' => 'BANK-'.$booking->reference.'-'.Str::upper(Str::random(6)), 'status' => 'pending', 'instructions' => $instructions];
    }

    /** @return array<string, mixed> */
    private function request(string $url, array $configuration, array $payload, string $idempotencyKey): array
    {
        try {
            $response = Http::acceptJson()->withToken((string) ($configuration['api_key'] ?? ''))->withHeaders(['Idempotency-Key' => $idempotencyKey])->timeout(15)->retry(2, 300)->post($url, $payload)->throw();
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Payment provider is temporarily unavailable.', previous: $exception);
        }
        $providerReference = $response->json('reference') ?? $response->json('provider_reference');
        if (! is_string($providerReference)) {
            throw new RuntimeException('Payment provider returned an invalid response.');
        }

        $status = (string) $response->json('status', 'pending');
        if (! in_array($status, ['paid', 'pending', 'failed'], true)) {
            throw new RuntimeException('Payment provider returned an invalid status.');
        }

        return ['provider_reference' => $providerReference, 'status' => $status, 'redirect_url' => $response->json('redirect_url'), 'instructions' => $response->json('instructions')];
    }
}
