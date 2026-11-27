<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function account(User $user): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $user->id, 'wallet_type' => 'passenger'],
            ['code' => 'WALLET-'.$user->id, 'name' => $user->name, 'status' => 'active', 'currency' => $user->currency ?? 'USD'],
        );
    }

    /** @param  array<string, mixed>  $data */
    public function credit(User $user, float $amount, string $type, string $reference, string $description, array $data = []): WalletTransaction
    {
        return $this->transact($user, $amount, $type, $reference, $description, 'credit', $data);
    }

    /** @param  array<string, mixed>  $data */
    public function debit(User $user, float $amount, string $type, string $reference, string $description, array $data = []): WalletTransaction
    {
        return $this->transact($user, $amount, $type, $reference, $description, 'debit', $data);
    }

    /**
     * Records a credit that a payment provider hasn't confirmed yet (an async top-up awaiting its
     * webhook) without touching the wallet balance — completePendingCredit()/failPendingCredit()
     * resolve it once the provider calls back.
     *
     * @param  array<string, mixed>  $data
     */
    public function initiatePendingCredit(User $user, float $amount, string $type, string $reference, string $description, array $data = []): WalletTransaction
    {
        return DB::transaction(function () use ($user, $amount, $type, $reference, $description, $data): WalletTransaction {
            $wallet = $this->account($user);
            $existing = WalletTransaction::where('idempotency_key', $reference)->first();
            if ($existing) {
                return $existing;
            }

            return WalletTransaction::create([
                'wallet_id' => $wallet->id, 'user_id' => $user->id, 'code' => $reference, 'name' => $description,
                'status' => 'pending', 'currency' => $wallet->currency, 'amount' => $amount, 'transaction_type' => $type,
                'direction' => 'credit', 'idempotency_key' => $reference, 'data' => $data,
            ]);
        });
    }

    public function completePendingCredit(WalletTransaction $transaction): WalletTransaction
    {
        return DB::transaction(function () use ($transaction): WalletTransaction {
            $transaction = WalletTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if ($transaction->status !== 'pending') {
                return $transaction;
            }
            $wallet = Wallet::whereKey($transaction->wallet_id)->lockForUpdate()->firstOrFail();
            if ($wallet->is_frozen) {
                throw ValidationException::withMessages(['wallet' => 'This wallet is frozen.']);
            }
            $balance = round((float) $wallet->balance + (float) $transaction->amount, 2);
            $wallet->update(['balance' => $balance, 'available_balance' => $balance - (float) $wallet->held_balance, 'last_transaction_at' => now()]);
            $transaction->update(['status' => 'completed', 'balance_after' => $balance, 'occurred_at' => now()]);

            return $transaction;
        });
    }

    public function failPendingCredit(WalletTransaction $transaction): WalletTransaction
    {
        $transaction->update(['status' => 'failed']);

        return $transaction;
    }

    /** @param  array<string, mixed>  $data */
    private function transact(User $user, float $amount, string $type, string $reference, string $description, string $direction, array $data = []): WalletTransaction
    {
        return DB::transaction(function () use ($user, $amount, $type, $reference, $description, $direction, $data): WalletTransaction {
            $wallet = Wallet::query()->where('user_id', $user->id)->where('wallet_type', 'passenger')->lockForUpdate()->first()
                ?? $this->account($user);
            if ($wallet->is_frozen) {
                throw ValidationException::withMessages(['wallet' => 'This wallet is frozen.']);
            }
            $existing = WalletTransaction::where('idempotency_key', $reference)->first();
            if ($existing) {
                return $existing;
            }
            if ($direction === 'debit' && (float) $wallet->available_balance < $amount) {
                throw ValidationException::withMessages(['amount' => 'Insufficient wallet balance.']);
            }
            $signedAmount = $direction === 'credit' ? $amount : -$amount;
            $balance = round((float) $wallet->balance + $signedAmount, 2);
            $wallet->update(['balance' => $balance, 'available_balance' => $balance - (float) $wallet->held_balance, 'last_transaction_at' => now()]);

            return WalletTransaction::create([
                'wallet_id' => $wallet->id, 'user_id' => $user->id, 'code' => $reference, 'name' => $description,
                'status' => 'completed', 'currency' => $wallet->currency, 'amount' => $amount, 'transaction_type' => $type,
                'direction' => $direction, 'balance_after' => $balance, 'idempotency_key' => $reference, 'data' => $data, 'occurred_at' => now(),
            ]);
        });
    }
}
