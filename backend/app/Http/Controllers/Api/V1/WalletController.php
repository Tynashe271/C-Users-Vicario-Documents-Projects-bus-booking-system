<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Services\PaymentMethodCatalog;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class WalletController extends Controller
{
    public function show(Request $request, WalletService $walletService): JsonResponse
    {
        $wallet = $walletService->account($request->user());

        return response()->json(['wallet' => $wallet, 'transactions' => $wallet->transactions()->latest('occurred_at')->paginate(50)]);
    }

    /**
     * Tops up the passenger's wallet through the same PaymentGateway abstraction booking payments
     * use. A provider that confirms synchronously (demo mode, or any remote gateway that responds
     * "paid" to its initiate call) credits the wallet immediately; a provider that confirms
     * asynchronously (e.g. a mobile-money push requiring the customer to approve on their phone)
     * records a pending transaction that WalletTopUpWebhookController completes once the provider
     * calls back.
     */
    public function deposit(Request $request, WalletService $walletService, PaymentGateway $gateway, PaymentMethodCatalog $catalog): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'between:1,10000'],
            'reference' => ['required', 'string', 'max:100'],
            'provider' => ['required', Rule::in($catalog->walletFundingCodes())],
            'context' => ['sometimes', 'array'],
        ]);
        $user = $request->user();
        $provider = $validated['provider'];
        $idempotencyKey = 'deposit:'.$user->id.':'.$validated['reference'];
        $amount = (float) $validated['amount'];

        $result = $gateway->initiateWalletTopUp($provider, $user, $amount, $idempotencyKey, $validated['context'] ?? []);

        abort_if($result['status'] === 'failed', 422, 'The payment provider declined this deposit.');

        if ($result['status'] === 'paid') {
            $transaction = $walletService->credit($user, $amount, 'deposit', $idempotencyKey, 'Wallet deposit via '.$provider, [
                'provider' => $provider, 'provider_reference' => $result['provider_reference'],
            ]);

            return response()->json(['status' => 'paid', 'transaction' => $transaction, 'wallet' => $transaction->wallet()->first()], 201);
        }

        $transaction = $walletService->initiatePendingCredit($user, $amount, 'deposit', $idempotencyKey, 'Wallet deposit via '.$provider, [
            'provider' => $provider, 'provider_reference' => $result['provider_reference'],
            'instructions' => $result['instructions'] ?? null, 'redirect_url' => $result['redirect_url'] ?? null,
        ]);

        return response()->json([
            'status' => 'pending', 'transaction' => $transaction, 'wallet' => $walletService->account($user),
            'instructions' => $result['instructions'] ?? null, 'redirect_url' => $result['redirect_url'] ?? null,
        ], 202);
    }

    public function statement(Request $request, WalletService $walletService): JsonResponse
    {
        $validated = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $wallet = $walletService->account($request->user());
        $query = $wallet->transactions()->orderByDesc('occurred_at');
        if (isset($validated['from'])) {
            $query->whereDate('occurred_at', '>=', $validated['from']);
        }
        if (isset($validated['to'])) {
            $query->whereDate('occurred_at', '<=', $validated['to']);
        }
        $transactions = $query->get();

        return response()->json(['wallet' => $wallet, 'period' => $validated, 'credits' => (float) $transactions->where('direction', 'credit')->sum('amount'), 'debits' => (float) $transactions->where('direction', 'debit')->sum('amount'), 'transactions' => $transactions]);
    }

    public function updateSecurity(Request $request, WalletService $walletService): JsonResponse
    {
        $validated = $request->validate(['pin' => ['nullable', 'digits:4'], 'is_frozen' => ['sometimes', 'boolean'], 'daily_spend_limit' => ['nullable', 'numeric', 'between:1,100000']]);
        $wallet = $walletService->account($request->user());
        if (array_key_exists('pin', $validated)) {
            $validated['security_pin'] = $validated['pin'] === null ? null : Hash::make($validated['pin']);
            unset($validated['pin']);
        }
        $wallet->update($validated);

        return response()->json(['wallet' => $wallet->refresh()]);
    }
}
