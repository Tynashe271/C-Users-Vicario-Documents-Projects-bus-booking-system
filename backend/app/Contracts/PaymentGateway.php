<?php

namespace App\Contracts;

use App\Models\Booking;
use App\Models\User;

interface PaymentGateway
{
    /** @return array{provider_reference:string, status:string, instructions?:mixed, redirect_url?:string} */
    public function initiate(string $provider, Booking $booking, float $amount, string $idempotencyKey, array $context = []): array;

    /**
     * Same provider integration as initiate(), for a top-up that funds a passenger's wallet
     * rather than paying for a booking — so there's no Booking to build the request payload from.
     *
     * @return array{provider_reference:string, status:string, instructions?:mixed, redirect_url?:string}
     */
    public function initiateWalletTopUp(string $provider, User $user, float $amount, string $idempotencyKey, array $context = []): array;

    /** @return array{provider_reference:string, status:string} */
    public function refund(string $provider, string $providerReference, float $amount, string $idempotencyKey): array;
}
