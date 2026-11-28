<?php

namespace App\Services;

/**
 * The single source of truth for which payment methods passengers may use right now. The web
 * and mobile apps render this list and the payment endpoints validate against it, so nobody is
 * offered a method that would leave their booking stuck in "pending" forever.
 */
class PaymentMethodCatalog
{
    /** @return list<array{code: string, label: string, description: string, confirmation: string, wallet_funding: bool}> */
    public function available(): array
    {
        $methods = [];
        foreach (config('payments.methods', []) as $code => $method) {
            if (! $this->isAvailable($code)) {
                continue;
            }
            $methods[] = [
                'code' => $code,
                'label' => $method['label'],
                'description' => $method['description'],
                'confirmation' => $method['confirmation'],
                // Wallet top-ups have no booking for staff to confirm against, so only methods
                // that confirm themselves (instantly or by provider webhook) can fund a wallet.
                'wallet_funding' => in_array($method['confirmation'], ['instant', 'gateway'], true),
            ];
        }

        return $methods;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_column($this->available(), 'code');
    }

    /** @return list<string> */
    public function walletFundingCodes(): array
    {
        return array_column(array_filter($this->available(), fn (array $method): bool => $method['wallet_funding']), 'code');
    }

    public function isAvailable(string $code): bool
    {
        $method = config("payments.methods.$code");
        $provider = config("payments.providers.$code");
        if (! is_array($method) || ! is_array($provider)) {
            return false;
        }

        return match ($method['confirmation']) {
            'instant' => (bool) ($provider['demo'] ?? false),
            'gateway' => filled($provider['initiate_url'] ?? null),
            default => true,
        };
    }
}
