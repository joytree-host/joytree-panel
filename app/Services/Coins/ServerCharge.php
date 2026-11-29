<?php

namespace Pterodactyl\Services\Coins;

use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Pterodactyl\Models\CoinTransaction;

/**
 * Joytree: takes the coins for a server, creates the server, and gives the coins back if creating it fails.
 *
 * Every path that makes a server for a user without an admin (self-service, the Bot Hub) goes through this, so
 * there is no way to get a server without paying. The charge is committed first and is never held open while the
 * node is contacted, so a slow node cannot hold a database lock.
 */
class ServerCharge
{
    public function __construct(private CoinService $coins)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $create makes the server and returns it
     *
     * @return T
     *
     * @throws \Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException when the balance is too low; nothing happens
     */
    public function run(User $user, int $price, string $description, callable $create): mixed
    {
        // A free plan needs no ledger rows.
        if ($price <= 0) {
            return $create();
        }

        // One token per attempt ties the charge to its refund, and makes each of them safe to repeat.
        $token = (string) Str::uuid();
        $this->coins->debit($user, $price, CoinTransaction::TYPE_SERVER, $description, null, 'server:' . $token);

        try {
            return $create();
        } catch (\Throwable $exception) {
            try {
                $this->coins->credit($user, $price, CoinTransaction::TYPE_REFUND, 'Refund: ' . $description, null, 'refund:' . $token);
            } catch (\Throwable $refundFailure) {
                // Never lose the original error, but make sure someone can see that a refund is owed.
                report($refundFailure);
                logger()->critical('Joytree: a server could not be created AND the refund failed. Refund by hand.', [
                    'user_id' => $user->id,
                    'coins' => $price,
                    'reference' => 'server:' . $token,
                ]);
            }

            throw $exception;
        }
    }
}
