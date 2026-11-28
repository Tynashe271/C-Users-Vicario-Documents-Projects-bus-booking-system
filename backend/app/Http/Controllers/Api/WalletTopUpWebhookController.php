<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformResource;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a wallet top-up that PaymentGatewayManager::initiateWalletTopUp() left pending —
 * the async counterpart to PaymentWebhookController, which confirms booking payments. Kept
 * separate because a top-up has no Booking to key off of; it's addressed by the idempotency
 * key WalletService::initiatePendingCredit() stored on the WalletTransaction instead.
 */
class WalletTopUpWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, WalletService $walletService): JsonResponse
    {
        $secret = (string) (config("payments.providers.$provider.webhook_secret") ?: config('booking.webhook_secret'));
        abort_if($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Signature')), 401);
        $validated = $request->validate([
            'event_id' => ['required', 'string', 'max:191'],
            'reference' => ['required', 'string'],
            'status' => ['required', 'in:paid,failed,pending'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        DB::transaction(function () use ($validated, $provider, $request, $walletService): void {
            $eventKey = $provider.':wallet-topup:'.$validated['event_id'];
            $events = (new PlatformResource)->useModule('webhook_events');
            if ($events->newQuery()->whereNull('company_id')->where('code', $eventKey)->lockForUpdate()->exists()) {
                return;
            }
            $events->fill(['code' => $eventKey, 'name' => 'Wallet top-up webhook', 'status' => 'processed', 'data' => ['provider' => $provider, 'payload' => $request->all()]])->save();

            $transaction = WalletTransaction::where('idempotency_key', $validated['reference'])->lockForUpdate()->first();
            abort_if($transaction === null, 404, 'Unknown wallet top-up reference.');
            if ($transaction->status !== 'pending') {
                return;
            }

            $matches = $validated['status'] === 'paid'
                && (float) $validated['amount'] === (float) $transaction->amount
                && strtoupper($validated['currency']) === $transaction->currency;

            if ($matches) {
                $walletService->completePendingCredit($transaction);
            } elseif ($validated['status'] !== 'pending') {
                $walletService->failPendingCredit($transaction);
            }
        });

        return response()->json(['received' => true]);
    }
}
