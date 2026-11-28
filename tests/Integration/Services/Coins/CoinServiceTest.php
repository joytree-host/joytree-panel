<?php

namespace Pterodactyl\Tests\Integration\Services\Coins;

use Pterodactyl\Models\User;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;

class CoinServiceTest extends IntegrationTestCase
{
    use CleansUpCoinData;

    private CoinService $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(CoinService::class);
    }

    public function testNewUsersStartWithZeroCoins(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0, $user->fresh()->coins);
    }

    public function testCreditAddsCoinsAndWritesALedgerRow(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $transaction = $this->service->credit($user, 25, CoinTransaction::TYPE_ADMIN, 'Giveaway', $admin);

        $this->assertSame(25, $user->fresh()->coins);
        // The model the caller holds is kept in step too.
        $this->assertSame(25, $user->coins);
        $this->assertSame(25, $transaction->amount);
        $this->assertSame(25, $transaction->balance_after);
        $this->assertSame($admin->id, $transaction->actor_id);
        $this->assertSame('Giveaway', $transaction->description);
    }

    public function testDebitTakesCoins(): void
    {
        $user = User::factory()->create();
        $this->service->credit($user, 10, CoinTransaction::TYPE_ADMIN);

        $transaction = $this->service->debit($user, 4, CoinTransaction::TYPE_SERVER, 'Server');

        $this->assertSame(6, $user->fresh()->coins);
        $this->assertSame(-4, $transaction->amount);
        $this->assertSame(6, $transaction->balance_after);
    }

    public function testBalanceCanReachZeroButNeverGoBelow(): void
    {
        $user = User::factory()->create();
        $this->service->credit($user, 10, CoinTransaction::TYPE_ADMIN);

        $this->service->debit($user, 10, CoinTransaction::TYPE_SERVER);
        $this->assertSame(0, $user->fresh()->coins);

        try {
            $this->service->debit($user, 1, CoinTransaction::TYPE_SERVER);
            $this->fail('Overspending should have been refused.');
        } catch (InsufficientCoinsException $exception) {
            $this->assertSame(0, $exception->balance);
            $this->assertSame(1, $exception->needed);
        }

        $this->assertSame(0, $user->fresh()->coins);
    }

    public function testRefusedDebitLeavesNoLedgerRow(): void
    {
        $user = User::factory()->create();
        $this->service->credit($user, 3, CoinTransaction::TYPE_ADMIN);

        try {
            $this->service->debit($user, 50, CoinTransaction::TYPE_SERVER);
        } catch (InsufficientCoinsException) {
        }

        $this->assertSame(3, $user->fresh()->coins);
        $this->assertSame(1, CoinTransaction::query()->where('user_id', $user->id)->count());
    }

    public function testSameReferenceIsOnlyAppliedOnce(): void
    {
        $user = User::factory()->create();

        $first = $this->service->credit($user, 10, CoinTransaction::TYPE_PURCHASE, 'Payment', null, 'pay_123');
        $retry = $this->service->credit($user, 10, CoinTransaction::TYPE_PURCHASE, 'Payment', null, 'pay_123');

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(10, $user->fresh()->coins);
        $this->assertSame(1, CoinTransaction::query()->where('user_id', $user->id)->count());
    }

    public function testLedgerBalancesAddUp(): void
    {
        $user = User::factory()->create();

        $this->service->credit($user, 10, CoinTransaction::TYPE_SIGNUP_BONUS);
        $this->service->debit($user, 3, CoinTransaction::TYPE_SERVER);
        $this->service->credit($user, 5, CoinTransaction::TYPE_PURCHASE);

        $sum = (int) CoinTransaction::query()->where('user_id', $user->id)->sum('amount');
        $this->assertSame($sum, $user->fresh()->coins);
        $this->assertSame(12, $user->fresh()->coins);
        $this->assertSame(12, $user->coinTransactions()->first()->balance_after);
    }

    public function testAmountsMustBePositive(): void
    {
        $user = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->service->credit($user, 0, CoinTransaction::TYPE_ADMIN);
    }

    public function testNegativeDebitIsRefusedSoItCannotBeUsedToAddCoins(): void
    {
        $user = User::factory()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->service->debit($user, -5, CoinTransaction::TYPE_SERVER);
    }

    public function testCoinsCannotBeMassAssigned(): void
    {
        $user = User::factory()->create();

        $user->fill(['coins' => 999])->save();

        $this->assertSame(0, $user->fresh()->coins);
    }
}
