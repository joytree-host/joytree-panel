<?php

namespace Pterodactyl\Tests\Traits\Integration;

use Pterodactyl\Models\User;
use Pterodactyl\Models\CoinTransaction;

/**
 * Pterodactyl's exception handler rolls back every open database transaction when a request ends in an error, which
 * also undoes a test's own wrapping transaction. So these tests do not use DatabaseTransactions: they remember where
 * the ids stood before the test and delete everything created after that (the ledger rows go with their users).
 */
trait CleansUpCoinData
{
    private int $baselineUserId = 0;
    private int $baselineTransactionId = 0;

    public function setUpCleansUpCoinData(): void
    {
        $this->baselineUserId = (int) User::query()->max('id');
        $this->baselineTransactionId = (int) CoinTransaction::query()->max('id');
    }

    public function tearDownCleansUpCoinData(): void
    {
        User::query()->where('id', '>', $this->baselineUserId)->delete();
    }

    /** Users created during this test. */
    protected function newUsers(): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()->where('id', '>', $this->baselineUserId);
    }

    /** Ledger rows written during this test. */
    protected function newTransactions(): \Illuminate\Database\Eloquent\Builder
    {
        return CoinTransaction::query()->where('id', '>', $this->baselineTransactionId);
    }
}
