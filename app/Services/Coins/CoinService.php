<?php

namespace Pterodactyl\Services\Coins;

use Pterodactyl\Models\User;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;

/**
 * Joytree: the only place a user's coin balance is changed. Every change locks the user row, checks the result
 * cannot go below zero, updates the balance and writes the ledger row in one database transaction, so concurrent
 * requests (two purchases, two server creations) can never overspend or lose an update.
 */
class CoinService
{
    /**
     * Add coins to a user's balance. Returns the ledger row. When $reference was already used the earlier row is
     * returned and nothing is changed (safe to retry).
     */
    public function credit(
        User $user,
        int $amount,
        string $type,
        ?string $description = null,
        ?User $actor = null,
        ?string $reference = null,
    ): CoinTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('A credit must be a positive number of coins.');
        }

        return $this->apply($user, $amount, $type, $description, $actor, $reference);
    }

    /**
     * Take coins from a user's balance.
     *
     * @throws \Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException
     */
    public function debit(
        User $user,
        int $amount,
        string $type,
        ?string $description = null,
        ?User $actor = null,
        ?string $reference = null,
    ): CoinTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('A debit must be a positive number of coins.');
        }

        return $this->apply($user, -$amount, $type, $description, $actor, $reference);
    }

    /**
     * @throws \Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException
     */
    private function apply(
        User $user,
        int $signedAmount,
        string $type,
        ?string $description,
        ?User $actor,
        ?string $reference,
    ): CoinTransaction {
        $transaction = DB::transaction(function () use ($user, $signedAmount, $type, $description, $actor, $reference) {
            // Lock the row so nobody else can change this balance until we are done.
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($reference !== null) {
                $existing = CoinTransaction::query()->where('reference', $reference)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $balance = (int) $locked->coins;
            $new = $balance + $signedAmount;
            if ($new < 0) {
                throw new InsufficientCoinsException($balance, -$signedAmount);
            }

            // A direct query on purpose: "coins" is not mass-assignable, so nothing but this class can move it.
            User::query()->whereKey($locked->id)->update(['coins' => $new]);

            return CoinTransaction::query()->create([
                'user_id' => $locked->id,
                'actor_id' => $actor?->id,
                'amount' => $signedAmount,
                'balance_after' => $new,
                'type' => $type,
                'description' => $description !== null ? mb_substr($description, 0, 191) : null,
                'reference' => $reference,
            ]);
        });

        // Keep the model the caller holds in step with the database.
        $user->setAttribute('coins', $transaction->balance_after);
        $user->syncOriginalAttribute('coins');

        return $transaction;
    }
}
