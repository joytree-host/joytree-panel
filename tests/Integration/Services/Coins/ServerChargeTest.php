<?php

namespace Pterodactyl\Tests\Integration\Services\Coins;

use Pterodactyl\Models\User;
use Pterodactyl\Models\CoinTransaction;
use Pterodactyl\Services\Coins\CoinService;
use Pterodactyl\Services\Coins\ServerCharge;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Tests\Traits\Integration\CleansUpCoinData;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;

class ServerChargeTest extends IntegrationTestCase
{
    use CleansUpCoinData;

    private ServerCharge $charge;
    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        $this->charge = $this->app->make(ServerCharge::class);
        $this->user = User::factory()->create();
        $this->app->make(CoinService::class)->credit($this->user, 30, CoinTransaction::TYPE_ADMIN);
    }

    public function testChargesThenCreates(): void
    {
        $result = $this->charge->run($this->user, 10, 'Server: a', fn () => 'made');

        $this->assertSame('made', $result);
        $this->assertSame(20, $this->user->fresh()->coins);
        $this->assertSame([30, -10], $this->user->coinTransactions()->reorder('id')->pluck('amount')->all());
    }

    public function testFreeCreationNeverTouchesTheBalance(): void
    {
        $this->charge->run($this->user, 0, 'Server: a', fn () => 'made');

        $this->assertSame(30, $this->user->fresh()->coins);
        $this->assertSame(1, $this->user->coinTransactions()->count());
    }

    public function testRefundsWhenCreationFailsAndRethrowsTheOriginalError(): void
    {
        try {
            $this->charge->run($this->user, 10, 'Server: a', function () {
                throw new \RuntimeException('node exploded');
            });
            $this->fail('The error should have been rethrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('node exploded', $e->getMessage());
        }

        $this->assertSame(30, $this->user->fresh()->coins);
        $this->assertSame([30, -10, 10], $this->user->coinTransactions()->reorder('id')->pluck('amount')->all());
    }

    public function testDoesNotCreateAnythingWhenTheBalanceIsTooLow(): void
    {
        $called = false;

        try {
            $this->charge->run($this->user, 31, 'Server: a', function () use (&$called) {
                $called = true;
            });
            $this->fail('Should have been refused.');
        } catch (InsufficientCoinsException $e) {
            $this->assertSame(30, $e->balance);
            $this->assertSame(31, $e->needed);
        }

        $this->assertFalse($called);
        $this->assertSame(30, $this->user->fresh()->coins);
    }

    public function testEachAttemptIsChargedAndRefundedIndependently(): void
    {
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->charge->run($this->user, 10, 'Server: a', fn () => throw new \RuntimeException('fail'));
            } catch (\RuntimeException) {
            }
        }

        $this->assertSame(30, $this->user->fresh()->coins);
        $this->assertSame(5, $this->user->coinTransactions()->count());
    }
}
